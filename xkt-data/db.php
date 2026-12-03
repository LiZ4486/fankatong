<?php

declare(strict_types=1);

class CardError extends RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

final class CardDb
{
    private const STATES = ['pending', 'approved', 'rejected', 'scheduled', 'completed', 'withdrawn', 'closed'];
    private const SCHEMA_VERSION = 3;
    private const RESCHEDULE_PENDING_SQL = "EXISTS (SELECT 1 FROM reschedule_requests
        WHERE application_id = applications.id AND status = 'pending')";
    private const FEEDBACK_PENDING_SQL = 'EXISTS (SELECT 1 FROM application_feedback
        WHERE application_id = applications.id AND reply IS NULL)';
    private const USER_FIELDS = 'id, username, name, role, college, class_name, phone';
    private const APPLICATION_FIELDS = 'id, number, student_name, student_no, college, class_name,
        reason, phone, description, status, review_note, pickup_at, pickup_location,
        pickup_note, created_at, updated_at';
    private const SESSION_SECONDS = 12 * 60 * 60;
    private const PASSWORD_ROUNDS = 600_000;
    private const BUSY_TIMEOUT = 8;

    private PDO $pdo;
    private bool $mysql;

    public function __construct(string|array $storage)
    {
        $this->mysql = is_array($storage);
        if ($this->mysql) {
            $this->pdo = self::connectMysql($storage);
            return;
        }
        $this->pdo = new PDO('sqlite:' . $storage, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => self::BUSY_TIMEOUT,
        ]);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
    }

    public static function connectMysql(array $config): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'], $config['port'], $config['database']);
        $pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_FOUND_ROWS => true,
            PDO::ATTR_TIMEOUT => self::BUSY_TIMEOUT,
        ]);
        $pdo->exec('SET SESSION innodb_lock_wait_timeout = ' . self::BUSY_TIMEOUT);
        return $pdo;
    }

    public function initialize(bool $demo = true, ?string $adminPassword = null): bool
    {
        if ($this->mysql) {
            return $this->initializeMysql($demo, $adminPassword);
        }
        $version = $this->schemaVersion();
        $bootstrap = $adminPassword !== null && $adminPassword !== '';
        // A normal request takes neither a write lock nor a schema lock for DDL.
        if ($version === self::SCHEMA_VERSION && (!$bootstrap || $this->hasAdmin())) {
            return $this->initializedMode() === 'demo';
        }
        if ($version === 0 && $this->databaseIsEmpty()) {
            $this->enableWal();
        }

        // Rebuilding the parent table requires turning FKs off on this connection
        // before BEGIN. They are checked explicitly before commit and restored below.
        $mayRebuild = $version < self::SCHEMA_VERSION;
        if ($mayRebuild) {
            $this->pdo->exec('PRAGMA foreign_keys = OFF');
        }
        try {
            return $this->transaction(true, function () use ($demo, $bootstrap, $adminPassword, $mayRebuild): bool {
                // Another worker may have finished before we acquired the write lock.
                $version = $this->schemaVersion();
                $upgrade = $version < self::SCHEMA_VERSION;
                if ($upgrade) {
                    if (!$mayRebuild || (int) $this->pdo->query('PRAGMA foreign_keys')->fetchColumn() !== 0) {
                        throw new RuntimeException('数据库外键检查模式不允许重建数据表。');
                    }
                    if ($version === 0 && $this->databaseIsEmpty()) {
                        $this->runSchema('schema.sql');
                    } elseif ((int) $this->execute("SELECT COUNT(*) FROM sqlite_schema WHERE type = 'table'
                        AND name IN ('settings', 'users', 'sessions', 'applications', 'application_events', 'notifications')"
                    )->fetchColumn() !== 6) {
                        throw new RuntimeException('现有数据库缺少 v1 数据表，已停止升级。');
                    }
                    if ($version < 2) {
                        $this->runSchema('upgrade-v2.sql');
                    }
                    $this->runSchema('upgrade-v3.sql');
                    $mode = $this->initialMode();
                    if ($mode === null) {
                        // An unmarked database with existing accounts must not be demo-seeded.
                        $hasUsers = $this->execute('SELECT 1 FROM users LIMIT 1')->fetchColumn() !== false;
                        $mode = $demo && !$hasUsers ? 'demo' : 'production';
                        $this->execute("INSERT INTO settings (`key`, value) VALUES ('initial_mode', ?)", [$mode]);
                        if ($mode === 'demo') {
                            $this->seedDemo();
                        }
                    }
                } else {
                    $mode = $this->initializedMode();
                }
                if ($bootstrap && !$this->hasAdmin()) {
                    if (strlen($adminPassword) > 1024) {
                        throw new InvalidArgumentException('CARD_ADMIN_PASSWORD 不能超过 1024 字节');
                    }
                    $this->addUser('admin', '系统管理员', 'admin', $adminPassword);
                }
                if ($upgrade) {
                    if ($this->pdo->query('PRAGMA foreign_key_check')->fetch() !== false
                        || $this->pdo->query('PRAGMA quick_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
                        throw new RuntimeException('升级后 SQLite 完整性或外键校验未通过。');
                    }
                    $this->pdo->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
                }
                return $mode === 'demo';
            });
        } finally {
            if ($mayRebuild) {
                $this->pdo->exec('PRAGMA foreign_keys = ON');
            }
        }
    }

    private function initializeMysql(bool $demo, ?string $adminPassword): bool
    {
        $mode = $this->initialMode();
        $bootstrap = $adminPassword !== null && $adminPassword !== '';
        if ($mode !== null && (!$bootstrap || $this->hasAdmin())) {
            return $mode === 'demo';
        }

        $lockName = "SHA2(CONCAT(DATABASE(), ':campus-card-init'), 256)";
        if ((int) $this->pdo->query("SELECT GET_LOCK($lockName, " . self::BUSY_TIMEOUT . ')')->fetchColumn() !== 1) {
            throw new CardError(503, '数据库正在初始化，请稍后重试。');
        }
        try {
            return $this->transaction(true, function () use ($demo, $bootstrap, $adminPassword): bool {
                $mode = $this->initialMode();
                if ($mode === null) {
                    $hasUsers = $this->execute('SELECT 1 FROM users LIMIT 1')->fetchColumn() !== false;
                    $mode = $demo && !$hasUsers ? 'demo' : 'production';
                    $this->execute("INSERT INTO settings (`key`, value) VALUES ('initial_mode', ?)", [$mode]);
                    if ($mode === 'demo') {
                        $this->seedDemo();
                    }
                }
                if ($bootstrap && !$this->hasAdmin()) {
                    if (strlen($adminPassword) > 1024) {
                        throw new InvalidArgumentException('CARD_ADMIN_PASSWORD 不能超过 1024 字节');
                    }
                    $this->addUser('admin', '系统管理员', 'admin', $adminPassword);
                }
                return $mode === 'demo';
            });
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK($lockName)")->closeCursor();
        }
    }

    public function provisionSampleStudent(string $password): void
    {
        $this->transaction(true, function () use ($password): void {
            $username = '2026000001';
            if ($this->execute('SELECT 1 FROM users WHERE username = ?', [$username])->fetchColumn() !== false) {
                return;
            }
            $this->addUser($username, '演示学生', 'student', $password, '演示学院', '演示班级');
        });
    }

    public function getUser(?string $token): ?array
    {
        if ($token === null) {
            return null;
        }
        return $this->one(
            'SELECT ' . self::USER_FIELDS . ' FROM users
            WHERE id = (SELECT user_id FROM sessions WHERE token_hash = ? AND expires_at > ?)',
            [self::tokenHash($token), time()],
            [0]
        );
    }

    public function login(string $username, string $password, string $role, ?string $oldToken): array
    {
        $user = $this->one(
            'SELECT ' . self::USER_FIELDS . ', password_salt, password_hash FROM users WHERE username = ? AND role = ?',
            [$username, $role]
        );
        // Do the same amount of password work even when the account/role doesn't exist.
        $actual = self::passwordHash($password, $user['password_salt'] ?? str_repeat("\0", 16));
        $matched = hash_equals($user['password_hash'] ?? str_repeat("\0", 32), $actual);
        if ($user === null || !$matched) {
            throw new CardError(401, '账号、密码或登录身份不正确。');
        }
        unset($user['password_salt'], $user['password_hash']);
        $token = self::randomToken(32);
        $now = time();
        $this->transaction(true, function () use ($user, $oldToken, $token, $now): void {
            $this->execute('DELETE FROM sessions WHERE expires_at <= ?', [$now]);
            if ($oldToken !== null) {
                $this->deleteToken($oldToken);
            }
            $this->execute(
                'INSERT INTO sessions (token_hash, user_id, expires_at) VALUES (?, ?, ?)',
                [self::tokenHash($token), $user['id'], $now + self::SESSION_SECONDS],
                [0]
            );
        });
        return [$user, $token];
    }

    public function logout(?string $token): void
    {
        if ($token !== null) {
            $this->transaction(true, fn () => $this->deleteToken($token));
        }
    }

    public function dashboard(int $studentId): array
    {
        return $this->transaction(false, function () use ($studentId): array {
            $applications = $this->loadApplications('WHERE student_id = ?', [$studentId]);
            $notifications = $this->execute(
                'SELECT id, application_id, title, body, created_at, read_at FROM notifications
                WHERE student_id = ? ORDER BY id DESC',
                [$studentId]
            )->fetchAll();
            $unread = 0;
            foreach ($notifications as $notification) {
                if ($notification['read_at'] === null) {
                    ++$unread;
                }
            }
            return ['applications' => $applications, 'notifications' => $notifications, 'unread' => $unread];
        });
    }

    public function applications(string $status, string $query): array
    {
        return $this->transaction(false, function () use ($status, $query): array {
            $cutoff = self::overdueCutoff();
            $conditions = [];
            $params = [];
            switch ($status) {
                case '':
                    break;
                case 'overdue':
                    $conditions[] = $this->overdueSql();
                    $params[] = $cutoff;
                    break;
                case 'reschedule_pending':
                    $conditions[] = self::RESCHEDULE_PENDING_SQL;
                    break;
                case 'feedback_pending':
                    $conditions[] = self::FEEDBACK_PENDING_SQL;
                    break;
                default:
                    $conditions[] = 'status = ?';
                    $params[] = $status;
                    break;
            }
            if ($query !== '') {
                $conditions[] = '(instr(lower(student_name), lower(?)) > 0
                    OR instr(lower(student_no), lower(?)) > 0 OR instr(lower(number), lower(?)) > 0)';
                array_push($params, $query, $query, $query);
            }
            $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
            $counts = array_fill_keys(self::STATES, 0);
            foreach ($this->execute('SELECT status, COUNT(*) AS total FROM applications GROUP BY status') as $row) {
                $counts[$row['status']] = (int) $row['total'];
            }
            $counts = ['all' => array_sum($counts)] + $counts;
            $counts['overdue'] = (int) $this->execute(
                'SELECT COUNT(*) FROM applications WHERE ' . $this->overdueSql(), [$cutoff]
            )->fetchColumn();
            $counts['reschedule_pending'] = (int) $this->execute(
                "SELECT COUNT(*) FROM reschedule_requests WHERE status = 'pending'"
            )->fetchColumn();
            $counts['feedback_pending'] = (int) $this->execute(
                'SELECT COUNT(*) FROM application_feedback WHERE reply IS NULL'
            )->fetchColumn();
            return ['applications' => $this->loadApplications($where, $params, $cutoff), 'counts' => $counts];
        });
    }

    public function application(int $id, ?int $studentId = null): array
    {
        return $this->transaction(false, fn (): array => $this->loadApplication($id, $studentId));
    }

    public function latestStatus(string $studentNo): ?string
    {
        $row = $this->one("SELECT CASE WHEN " . $this->overdueSql() . " THEN 'overdue' ELSE status END AS status
            FROM applications WHERE LOWER(student_no) = LOWER(?) ORDER BY id DESC LIMIT 1",
            [self::overdueCutoff(), $studentNo]);
        return $row['status'] ?? null;
    }

    public static function receiptUsername(string $code): string
    {
        return 'guest-' . substr(hash('sha256', $code), 0, 56);
    }

    // A receipt owns exactly one application, independently of the student number entered.
    public function submitForm(array $fields, ?array $signedIn): array
    {
        $number = $fields['student_no'];
        return $this->submitTransaction($number, function () use ($fields, $number, $signedIn): array {
            $receipt = null;
            if ($signedIn && $signedIn['role'] === 'student' && !str_starts_with($signedIn['username'], 'guest-')
                && $signedIn['username'] === $number) {
                $id = (int) $signedIn['id'];
            } else {
                $receipt = bin2hex(random_bytes(16));
                $id = $this->addUser(self::receiptUsername($receipt), $fields['name'], 'student', $receipt, '', $fields['class_name']);
            }
            $snapshot = ['id' => $id, 'name' => $fields['name'], 'username' => $number,
                'college' => '', 'class_name' => $fields['class_name']];
            $appId = $this->insertApplication($snapshot, 'other', '', $fields['description'], self::stamp());
            return ['number' => $this->one('SELECT number FROM applications WHERE id = ?', [$appId])['number'],
                'receipt' => $receipt];
        });
    }

    public function submit(array $user, string $reason, string $phone, string $description): array
    {
        return $this->submitTransaction($user['username'], function () use ($user, $reason, $phone, $description): array {
            $id = $this->insertApplication($user, $reason, $phone, $description, self::stamp());
            return $this->loadApplication($id, $user['id']);
        });
    }

    private function submitTransaction(string $number, callable $insert): array
    {
        // Guest and signed-in submissions for the same number share the lock.
        $lock = hash('sha256', 'campus-card-apply:' . mb_strtolower($number, 'UTF-8'));
        if ($this->mysql && (int) $this->execute('SELECT GET_LOCK(?, ?)', [$lock, self::BUSY_TIMEOUT])->fetchColumn() !== 1) {
            throw new CardError(503, '服务繁忙，请稍后重试。');
        }
        try {
            return $this->transaction(true, function () use ($number, $insert): array {
                if ($this->one("SELECT id FROM applications WHERE LOWER(student_no) = LOWER(?)
                    AND status IN ('pending', 'approved', 'scheduled') LIMIT 1", [$number])) {
                    throw new CardError(409, '该学号已有在办申请。如需核对，请联系补办窗口。');
                }
                return $insert();
            });
        } finally {
            if ($this->mysql) {
                $this->execute('SELECT RELEASE_LOCK(?)', [$lock])->closeCursor();
            }
        }
    }

    public function readNotifications(int $studentId, ?int $id): void
    {
        $this->transaction(true, function () use ($studentId, $id): void {
            $stamp = self::stamp();
            $greatest = $this->mysql ? 'GREATEST' : 'max';
            if ($id === null) {
                $this->execute(
                    "UPDATE notifications SET read_at = $greatest(?, created_at) WHERE student_id = ? AND read_at IS NULL",
                    [$stamp, $studentId]
                );
            } else {
                $updated = $this->execute(
                    "UPDATE notifications SET read_at = COALESCE(read_at, $greatest(?, created_at))
                    WHERE id = ? AND student_id = ?",
                    [$stamp, $id, $studentId]
                );
                if ($updated->rowCount() === 0) {
                    throw new CardError(404, '未找到这条通知。');
                }
            }
        });
    }

    public function change(int $appId, int $actorId, string $operation, array $details): array
    {
        return $this->transaction(true, function () use ($appId, $actorId, $operation, $details): array {
            if ($this->execute("SELECT 1 FROM users WHERE id = ? AND role = 'admin'", [$actorId])->fetchColumn() === false) {
                throw new CardError(403, '当前账号没有管理权限。');
            }
            $now = self::chinaNow();
            $this->applyChange($appId, $actorId, $operation, self::stamp($now), $details, true, self::overdueCutoff($now));
            return $this->loadApplication($appId, null, self::overdueCutoff($now));
        });
    }

    public function studentChange(int $appId, int $studentId, string $op, array $details): array
    {
        return $this->transaction(true, function () use ($appId, $studentId, $op, $details): array {
            $app = $this->applicationForChange($appId, $studentId);
            $now = self::chinaNow();
            $stamp = max(self::stamp($now), $app['updated_at']);
            $status = $app['status'];
            switch ($op) {
                case 'withdraw':
                    if ($status !== 'pending') {
                        throw new CardError(409, '仅待审核的申请可以撤回。');
                    }
                    $note = self::changeText($details, 'note', '撤回说明', false);
                    $status = 'withdrawn';
                    $title = '申请已撤回';
                    $this->updateApplication($appId, $stamp, ['status' => $status]);
                    $this->notifyStudent($appId, $app, $title, $note === '' ? '你已撤回这条申请。' : '撤回说明：' . $note, $stamp);
                    break;
                case 'request-reschedule':
                    if ($status !== 'scheduled') {
                        throw new CardError(409, '仅已安排取卡的申请可以请求改期。');
                    }
                    if ($this->pendingReschedule($appId) !== null) {
                        throw new CardError(409, '已有一条改期请求等待处理。');
                    }
                    $note = self::changeText($details, 'note', '改期说明');
                    $title = '已提交改期请求';
                    $this->execute('INSERT INTO reschedule_requests(application_id, note, created_at) VALUES (?, ?, ?)',
                        [$appId, $note, $stamp]);
                    $this->updateApplication($appId, $stamp);
                    break;
                case 'feedback':
                    if ($status !== 'completed') {
                        throw new CardError(409, '仅已完成的申请可以评价。');
                    }
                    if ($this->execute('SELECT 1 FROM application_feedback WHERE application_id = ?', [$appId])->fetchColumn() !== false) {
                        throw new CardError(409, '这条申请已评价。');
                    }
                    $rating = $details['rating'] ?? null;
                    if (!is_int($rating) || $rating < 1 || $rating > 5) {
                        throw new CardError(400, '评分必须是 1 至 5 的整数。');
                    }
                    $comment = self::changeText($details, 'comment', '评价内容', false);
                    $title = '已提交评价';
                    $note = '评分：' . $rating . ' / 5' . ($comment === '' ? '' : '；评价：' . $comment);
                    $this->execute('INSERT INTO application_feedback(application_id, rating, comment, created_at) VALUES (?, ?, ?, ?)',
                        [$appId, $rating, $comment, $stamp]);
                    $this->updateApplication($appId, $stamp);
                    break;
                default:
                    throw new RuntimeException('unknown student operation');
            }
            $this->recordEvent($appId, $studentId, $op, $status, $title, $note, $stamp);
            return $this->loadApplication($appId, $studentId, self::overdueCutoff($now));
        });
    }

    private function schemaVersion(): int
    {
        $version = (int) $this->pdo->query('PRAGMA user_version')->fetchColumn();
        if (!in_array($version, [0, 1, 2, self::SCHEMA_VERSION], true)) {
            throw new RuntimeException("不支持的数据库版本：$version。");
        }
        return $version;
    }

    private function databaseIsEmpty(): bool
    {
        return $this->execute("SELECT 1 FROM sqlite_schema WHERE name NOT GLOB 'sqlite_*' LIMIT 1")
            ->fetchColumn() === false;
    }

    private function runSchema(string $file): void
    {
        $path = __DIR__ . DIRECTORY_SEPARATOR . $file;
        $sql = is_readable($path) ? file_get_contents($path) : false;
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException("无法读取数据库结构 $file。");
        }
        $this->pdo->exec($sql);
    }

    private function initialMode(): ?string
    {
        $mode = $this->execute("SELECT value FROM settings WHERE `key` = 'initial_mode'")->fetchColumn();
        if ($mode === false) {
            return null;
        }
        if ($mode !== 'demo' && $mode !== 'production') {
            throw new RuntimeException('数据库初始化设置无效。');
        }
        return $mode;
    }

    private function initializedMode(): string
    {
        return $this->initialMode() ?? throw new RuntimeException('数据库缺少初始化设置。');
    }

    private function hasAdmin(): bool
    {
        return $this->execute("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() !== false;
    }

    private function enableWal(): void
    {
        // SQLite can return BUSY immediately during the initial journal-mode switch.
        $deadline = hrtime(true) + self::BUSY_TIMEOUT * 1_000_000_000;
        for (;;) {
            try {
                $this->pdo->query('PRAGMA journal_mode = WAL')->fetchColumn();
                return;
            } catch (PDOException $error) {
                if (((int) ($error->errorInfo[1] ?? 0) & 0xff) !== 5 || hrtime(true) >= $deadline) {
                    throw $error;
                }
                usleep(50_000);
            }
        }
    }

    private function transaction(bool $write, callable $action): mixed
    {
        if ($this->mysql) {
            if ($write) {
                // Reads after acquiring an application row lock must see the latest committed state.
                $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            } else {
                $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            $this->pdo->beginTransaction();
            try {
                $result = $action();
                $this->pdo->commit();
                return $result;
            } catch (Throwable $error) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw $error;
            }
        }

        // Use SQL for all three operations: PDO's transaction API doesn't track manual BEGIN IMMEDIATE.
        $this->pdo->exec($write ? 'BEGIN IMMEDIATE' : 'BEGIN');
        try {
            $result = $action();
            $this->pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $error) {
            try {
                $this->pdo->exec('ROLLBACK');
            } catch (PDOException) {
                // Preserve the original error if SQLite already rolled back.
            }
            throw $error;
        }
    }

    /** @param list<int> $blobs Zero-based parameter positions that bind as binary values. */
    private function execute(string $sql, array $params = [], array $blobs = []): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        foreach ($params as $index => $value) {
            $type = match (true) {
                in_array($index, $blobs, true) => PDO::PARAM_LOB,
                is_int($value) => PDO::PARAM_INT,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $statement->bindValue($index + 1, $value, $type);
        }
        $statement->execute();
        return $statement;
    }

    private function one(string $sql, array $params = [], array $blobs = []): ?array
    {
        $row = $this->execute($sql, $params, $blobs)->fetch();
        return $row === false ? null : $row;
    }

    private static function chinaNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('+08:00'));
    }

    private static function stamp(?DateTimeImmutable $moment = null): string
    {
        return ($moment ?? self::chinaNow())->format('Y-m-d\TH:i:s');
    }

    private function overdueSql(): string
    {
        $pickupTime = $this->mysql ? "CONCAT(pickup_at, ':00')" : "(pickup_at || ':00')";
        return "status = 'scheduled' AND $pickupTime < ?";
    }

    private static function overdueCutoff(?DateTimeImmutable $now = null): string
    {
        return self::stamp(($now ?? self::chinaNow())->modify('-24 hours'));
    }

    private static function changeText(array $details, string $key, string $label, bool $required = true): string
    {
        $value = array_key_exists($key, $details) ? $details[$key] : '';
        if (!is_string($value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
            throw new CardError(400, $label . '必须为有效文本。');
        }
        $trimmed = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value);
        if ($trimmed === null) {
            throw new CardError(400, $label . '必须为有效文本。');
        }
        if ($required && $trimmed === '') {
            throw new CardError(400, '请填写' . $label . '。');
        }
        if (mb_strlen($trimmed, 'UTF-8') > 500) {
            throw new CardError(400, $label . '不能超过 500 个字符。');
        }
        return $trimmed;
    }

    private static function passwordHash(string $password, string $salt): string
    {
        return hash_pbkdf2('sha256', $password, $salt, self::PASSWORD_ROUNDS, 32, true);
    }

    private static function tokenHash(string $token): string
    {
        return hash('sha256', $token, true);
    }

    private static function randomToken(int $bytes): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }

    private function deleteToken(string $token): void
    {
        $this->execute('DELETE FROM sessions WHERE token_hash = ?', [self::tokenHash($token)], [0]);
    }

    private function addUser(
        string $username,
        string $name,
        string $role,
        string $password,
        string $college = '',
        string $className = '',
        string $phone = ''
    ): int {
        $salt = random_bytes(16);
        $this->execute(
            'INSERT INTO users(username, name, role, college, class_name, phone, password_salt, password_hash)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$username, $name, $role, $college, $className, $phone, $salt, self::passwordHash($password, $salt)],
            [6, 7]
        );
        return (int) $this->pdo->lastInsertId();
    }

    private function seedDemo(): void
    {
        $admin = $this->addUser('admin', '系统管理员', 'admin', 'Admin123!');
        $students = [
            ['2024010101', '林晓雨', '信息工程学院', '软件工程 2401 班', '13800138001'],
            ['2024010102', '陈子涵', '管理学院', '工商管理 2402 班', '13900139002'],
            ['2024030303', '周文博', '外国语学院', '英语 2403 班', '13600136003'],
            ['2024040404', '许佳宁', '设计学院', '视觉传达 2401 班', '13700137004'],
        ];
        $rows = [];
        foreach ($students as $i => [$username, $name, $college, $className, $phone]) {
            $id = $this->addUser($username, $name, 'student', $i < 2 ? 'Student123!' : self::randomToken(24),
                $college, $className, $phone);
            $rows[] = $this->one('SELECT ' . self::USER_FIELDS . ' FROM users WHERE id = ?', [$id]);
        }
        $base = self::chinaNow()->setTime(10, 0);
        $location = '学生活动中心一楼 · 一卡通服务窗口';
        $pickupNote = '请携带学生证。';
        $main = $this->insertApplication($rows[0], 'damaged', $rows[0]['phone'], '卡片磨损，食堂刷卡时无法识别。',
            self::stamp($base->modify('-12 days')));
        $this->applyChange($main, $admin, 'review', self::stamp($base->modify('-11 days')),
            ['decision' => 'approve', 'note' => '已核对饭卡信息。'], false);
        $this->applyChange($main, $admin, 'schedule', self::stamp($base->modify('-10 days')), [
            'pickup_at' => $base->modify('-9 days')->format('Y-m-d\TH:i'),
            'pickup_location' => $location, 'pickup_note' => $pickupNote,
        ], false);
        $completedAt = self::stamp($base->modify('-9 days')->modify('+15 minutes'));
        $this->applyChange($main, $admin, 'complete', $completedAt, []);
        $this->execute('UPDATE notifications SET read_at = ? WHERE application_id = ?', [$completedAt, $main]);

        $second = $this->insertApplication($rows[1], 'lost', $rows[1]['phone'], '在体育馆附近遗失。',
            self::stamp($base->modify('-5 days')));
        $this->applyChange($second, $admin, 'review', self::stamp($base->modify('-4 days')),
            ['decision' => 'reject', 'note' => '请确认旧卡已挂失后重新提交。']);

        $third = $this->insertApplication($rows[2], 'damaged', $rows[2]['phone'], '芯片读取异常。',
            self::stamp($base->modify('-3 days')));
        $this->applyChange($third, $admin, 'review', self::stamp($base->modify('-2 days')),
            ['decision' => 'approve', 'note' => '']);
        $this->applyChange($third, $admin, 'schedule', self::stamp($base->modify('-1 day')), [
            'pickup_at' => $base->modify('+2 days')->format('Y-m-d\TH:i'),
            'pickup_location' => $location, 'pickup_note' => $pickupNote,
        ]);
        $this->insertApplication($rows[3], 'lost', $rows[3]['phone'], '', self::stamp());
    }

    private function loadApplications(string $condition = '', array $params = [], ?string $cutoff = null): array
    {
        $applications = [];
        $rows = $this->execute('SELECT ' . self::APPLICATION_FIELDS . ', (' . $this->overdueSql() . ") AS overdue
            FROM applications $condition ORDER BY id DESC", [$cutoff ?? self::overdueCutoff(), ...$params]);
        foreach ($rows as $row) {
            $row['overdue'] = (bool) $row['overdue'];
            $row['events'] = [];
            $row['reschedule'] = $row['feedback'] = $row['receipt'] = null;
            $applications[$row['id']] = $row;
        }
        foreach (array_chunk(array_keys($applications), 500) as $ids) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $events = $this->execute("SELECT application_id, kind, status, title, note, created_at
                FROM application_events WHERE application_id IN ($marks) ORDER BY id", $ids);
            foreach ($events as $event) {
                $id = $event['application_id'];
                if ($event['kind'] === 'complete' && $applications[$id]['status'] === 'completed') {
                    // The original completion event is also the source for legacy receipts.
                    $applications[$id]['receipt'] = [
                        'number' => $applications[$id]['number'],
                        'collected_at' => $event['created_at'],
                        'location' => $applications[$id]['pickup_location'],
                    ];
                }
                unset($event['application_id'], $event['kind']);
                $applications[$id]['events'][] = $event;
            }
            $requests = $this->execute("SELECT application_id, status, note, response, created_at, resolved_at
                FROM reschedule_requests WHERE id IN (SELECT MAX(id) FROM reschedule_requests
                    WHERE application_id IN ($marks) GROUP BY application_id)", $ids);
            foreach ($requests as $request) {
                $id = $request['application_id'];
                unset($request['application_id']);
                $applications[$id]['reschedule'] = $request;
            }
            $feedbackRows = $this->execute("SELECT application_id, rating, comment, reply, created_at, replied_at
                FROM application_feedback WHERE application_id IN ($marks)", $ids);
            foreach ($feedbackRows as $feedback) {
                $id = $feedback['application_id'];
                unset($feedback['application_id']);
                $feedback['rating'] = (int) $feedback['rating'];
                $applications[$id]['feedback'] = $feedback;
            }
        }
        return array_values($applications);
    }

    private function loadApplication(int $id, ?int $studentId = null, ?string $cutoff = null): array
    {
        $rows = $studentId === null
            ? $this->loadApplications('WHERE id = ?', [$id], $cutoff)
            : $this->loadApplications('WHERE id = ? AND student_id = ?', [$id, $studentId], $cutoff);
        if ($rows === []) {
            throw new CardError(404, '未找到这条申请。');
        }
        return $rows[0];
    }

    private function recordEvent(
        int $appId, int $actorId, string $kind, string $status, string $title, string $note, string $stamp
    ): void {
        $this->execute('INSERT INTO application_events(application_id, actor_id, kind, status, title, note, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)', [$appId, $actorId, $kind, $status, $title, $note, $stamp]);
    }

    private function insertApplication(array $user, string $reason, string $phone, string $description, string $stamp): int
    {
        if ($this->mysql) {
            // Allocate the ID in the database. The temporary number is replaced before commit.
            $this->execute(
                'INSERT INTO applications(number, student_id, student_name, student_no, college,
                    class_name, reason, phone, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                ['TMP' . bin2hex(random_bytes(16)), $user['id'], $user['name'], $user['username'], $user['college'],
                    $user['class_name'], $reason, $phone, $description, $stamp, $stamp]
            );
            $id = (int) $this->pdo->lastInsertId();
            $this->execute('UPDATE applications SET number = ? WHERE id = ?', [self::applicationNumber($id, $stamp), $id]);
        } else {
            $id = (int) $this->execute('SELECT COALESCE(MAX(id), 0) + 1 FROM applications')->fetchColumn();
            $this->execute(
                'INSERT INTO applications(id, number, student_id, student_name, student_no, college,
                    class_name, reason, phone, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, self::applicationNumber($id, $stamp), $user['id'], $user['name'], $user['username'], $user['college'],
                    $user['class_name'], $reason, $phone, $description, $stamp, $stamp]
            );
        }
        $this->recordEvent($id, $user['id'], 'submit', 'pending', '已提交申请', '', $stamp);
        return $id;
    }

    private static function applicationNumber(int $id, string $stamp): string
    {
        return sprintf('BK%s%04d', str_replace('-', '', substr($stamp, 0, 10)), $id);
    }

    private function applicationForChange(int $appId, ?int $studentId = null): array
    {
        $sql = 'SELECT student_id, number, status, updated_at, pickup_at FROM applications WHERE id = ?';
        $params = [$appId];
        if ($studentId !== null) {
            $sql .= ' AND student_id = ?';
            $params[] = $studentId;
        }
        if ($this->mysql) {
            $sql .= ' FOR UPDATE';
        }
        return $this->one($sql, $params) ?? throw new CardError(404, '未找到这条申请。');
    }

    private function updateApplication(int $appId, string $stamp, array $fields = []): void
    {
        $fields['updated_at'] = $stamp;
        $assignments = implode(', ', array_map(static fn (string $field): string => "$field = ?", array_keys($fields)));
        $this->execute("UPDATE applications SET $assignments WHERE id = ?", [...array_values($fields), $appId]);
    }

    private function notifyStudent(int $appId, array $app, string $title, string $body, string $stamp): void
    {
        $this->execute('INSERT INTO notifications(application_id, student_id, title, body, created_at)
            VALUES (?, ?, ?, ?, ?)', [$appId, $app['student_id'], $title, "申请 {$app['number']}：$body", $stamp]);
    }

    private function pendingReschedule(int $appId): ?array
    {
        return $this->one("SELECT id FROM reschedule_requests WHERE application_id = ? AND status = 'pending'", [$appId]);
    }

    private function resolveReschedule(int $appId, string $status, string $response, string $stamp): bool
    {
        return $this->execute("UPDATE reschedule_requests SET status = ?, response = ?, resolved_at = ?
            WHERE application_id = ? AND status = 'pending'", [$status, $response, $stamp, $appId])->rowCount() === 1;
    }

    private function applyChange(
        int $appId, int $actorId, string $operation, string $stamp, array $details,
        bool $notify = true, ?string $cutoff = null
    ): void {
        $app = $this->applicationForChange($appId);
        $current = $app['status'];
        $stamp = max($stamp, $app['updated_at']);
        $status = $current;
        $fields = [];
        switch ($operation) {
            case 'review':
                if ($current !== 'pending') {
                    throw new CardError(409, '仅待审核的申请可以审核。');
                }
                $approved = $details['decision'] === 'approve';
                $status = $approved ? 'approved' : 'rejected';
                $note = $details['note'];
                $title = $approved ? '审核通过' : '审核未通过';
                $body = $note !== '' ? '审核说明：' . $note : '请等待管理员安排取卡。';
                $fields['review_note'] = $note;
                break;
            case 'schedule':
                if ($current !== 'approved' && $current !== 'scheduled') {
                    throw new CardError(409, '仅审核通过或已安排取卡的申请可以安排取卡。');
                }
                $pickupAt = $details['pickup_at'];
                if (strcmp($pickupAt, $stamp) <= 0) {
                    throw new CardError(400, '取卡时间必须晚于当前中国时间。');
                }
                if ($current === 'scheduled') {
                    $operation = 'reschedule';
                }
                $status = 'scheduled';
                $title = $operation === 'reschedule' ? '取卡安排已更新' : '已安排取卡';
                $location = $details['pickup_location'];
                $pickupNote = $details['pickup_note'];
                $note = '取卡时间：' . str_replace('T', ' ', $pickupAt) . '；地点：' . $location;
                if ($pickupNote !== '') {
                    $note .= '；备注：' . $pickupNote;
                }
                $body = $this->resolveReschedule($appId, 'accepted', $note, $stamp) ? '改期请求已接受。' . $note : $note;
                $fields = ['pickup_at' => $pickupAt, 'pickup_location' => $location, 'pickup_note' => $pickupNote];
                break;
            case 'complete':
                if ($current !== 'scheduled') {
                    throw new CardError(409, '仅已安排取卡的申请可以标记为完成。');
                }
                if ($this->pendingReschedule($appId) !== null) {
                    throw new CardError(409, '请先处理待办的改期请求，再确认领取。');
                }
                $status = 'completed';
                $title = '补办已完成';
                $note = '';
                $body = '饭卡补办申请已办结。';
                break;
            case 'decline-reschedule':
                if ($current !== 'scheduled' || $this->pendingReschedule($appId) === null) {
                    throw new CardError(409, '当前没有等待处理的改期请求。');
                }
                $note = self::changeText($details, 'note', '拒绝改期说明');
                $this->resolveReschedule($appId, 'declined', $note, $stamp);
                $title = '改期请求未通过';
                $body = '改期说明：' . $note;
                break;
            case 'close':
                if ($current !== 'scheduled' || strcmp($app['pickup_at'] . ':00', $cutoff ?? self::overdueCutoff()) >= 0) {
                    throw new CardError(409, '仅预约开始已超过 24 小时的申请可以关闭。');
                }
                $note = self::changeText($details, 'note', '关闭说明');
                $this->resolveReschedule($appId, 'cancelled', $note, $stamp);
                $status = 'closed';
                $title = '逾期申请已关闭';
                $body = '关闭说明：' . $note . '。如仍需补办，可重新提交申请。';
                break;
            case 'respond-feedback':
                if ($current !== 'completed') {
                    throw new CardError(409, '仅已完成的申请可以回复评价。');
                }
                $feedback = $this->one('SELECT reply FROM application_feedback WHERE application_id = ?', [$appId]);
                if ($feedback === null) {
                    throw new CardError(409, '这条申请尚未收到评价。');
                }
                if ($feedback['reply'] !== null) {
                    throw new CardError(409, '这条评价已回复。');
                }
                $note = self::changeText($details, 'note', '评价回复');
                $this->execute('UPDATE application_feedback SET reply = ?, replied_at = ? WHERE application_id = ?', [$note, $stamp, $appId]);
                $title = '评价收到回复';
                $body = '管理员回复：' . $note;
                break;
            default:
                throw new RuntimeException('unknown operation');
        }
        if ($status !== $current || $operation === 'reschedule') {
            $fields['status'] = $status;
        }
        $this->updateApplication($appId, $stamp, $fields);
        $this->recordEvent($appId, $actorId, $operation, $status, $title, $note, $stamp);
        if ($notify) {
            $this->notifyStudent($appId, $app, $title, $body, $stamp);
        }
    }
}
