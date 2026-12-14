<?php

declare(strict_types=1);

class CardError extends RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

require_once __DIR__ . '/DeepSeek.php';

final class CardDb
{
    private const STATES = ['pending', 'approved', 'rejected', 'scheduled', 'completed', 'withdrawn', 'closed'];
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
    // Each policy lists a scope, number of attempts and window length in seconds.
    private const RATE_LIMITS = [
        'reset' => [['source', 32, 600], ['pair', 8, 600], ['subject', 16, 600]],
        'change_password' => [['source', 30, 600], ['subject', 6, 600]],
        'issue_code' => [['source', 24, 600], ['subject', 12, 600]],
        'login' => [['source', 60, 600], ['pair', 8, 600], ['subject', 16, 600]],
        'register' => [['source', 20, 3600]],
        'apply' => [['source', 35, 3600], ['subject', 5, 3600]],
        'claim' => [['source', 30, 600], ['subject', 8, 600]],
        'support' => [['source', 100, 600], ['subject', 35, 600]],
        'transfer' => [['source', 20, 600], ['subject', 4, 600]],
        'model_config' => [['source', 12, 600], ['subject', 5, 600]],
        'model_call' => [['source', 40, 3600], ['subject', 12, 3600], ['site', 200, 86400]],
        'roster' => [['source', 20, 600], ['subject', 10, 600]],
        'delete_account' => [['source', 30, 600], ['subject', 15, 600]],
        'clear' => [['source', 12, 600], ['subject', 5, 600]],
    ];

    private PDO $pdo;

    public function __construct(array $config)
    {
        $this->pdo = self::connectMysql($config);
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

    public function initialize(bool $demo = false, ?string $adminPassword = null): bool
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

    // Private presenter account. Never promote the first (public) demo admin.
    public function provisionDemoOwner(string $password): void
    {
        if (PHP_SAPI !== 'cli' || $this->initialMode() !== 'demo' || strlen($password) < 16 || strlen($password) > 128) {
            throw new LogicException('仅可在演示库中通过命令行初始化演示超级管理员。');
        }
        $this->transaction(true, function () use ($password): void {
            if ($this->one("SELECT 1 FROM settings WHERE `key`='demo_super_admin_id' FOR UPDATE")
                || $this->one("SELECT 1 FROM users WHERE LOWER(username)='demoowner' FOR UPDATE")) {
                throw new LogicException('演示超级管理员已配置或账号已被占用。');
            }
            $id = $this->addUser('DemoOwner', '演示负责人', 'admin', $password);
            $this->execute("INSERT INTO settings (`key`,value) VALUES ('demo_super_admin_id',?)", [(string) $id]);
        });
    }

    private function sharedDemoAccount(string $username): bool
    {
        return in_array(strtolower($username), ['demoadmin', '2024010101'], true)
            && $this->initialMode() === 'demo';
    }

    private function protectSharedAccount(string $username): void
    {
        if ($this->sharedDemoAccount($username)) {
            throw new CardError(403, '公共体验账号不能改密、重置或删除，请使用自建账号体验。');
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
        $user = $this->one(
            'SELECT ' . self::USER_FIELDS . " FROM users
            WHERE id = (SELECT user_id FROM sessions WHERE token_hash = ? AND expires_at > ?)
                AND deleted_at IS NULL AND LEFT(username, 6) <> 'guest-'",
            [self::tokenHash($token), time()],
            [0]
        );
        return $user && self::invalidStudent($user) ? null : $this->withAdminRole($user);
    }

    // Quarantine only unambiguous placeholder profiles. Preserve their applications for review.
    private static function invalidStudent(array $user): bool
    {
        return $user['role'] === 'student'
            && strcasecmp($user['username'], $user['name']) === 0
            && strcasecmp($user['username'], $user['class_name']) === 0;
    }

    // Check on every request so existing sessions immediately follow permission changes.
    private function withAdminRole(?array $user): ?array
    {
        if (($user['role'] ?? null) === 'admin') {
            $owner = $this->initialMode() === 'demo'
                ? ($this->one("SELECT value FROM settings WHERE `key`='demo_super_admin_id'")['value'] ?? null)
                : $this->one("SELECT COALESCE(
                (SELECT value FROM settings WHERE `key`='super_admin_id'),
                (SELECT MIN(id) FROM users WHERE role='admin' AND deleted_at IS NULL)) AS owner")['owner'];
            $user['admin_role'] = (int) $owner === (int) $user['id']
                ? 'super' : 'reviewer';
        }
        if ($user && isset($user['username']) && $this->sharedDemoAccount($user['username'])) {
            $user['shared_demo'] = true;
        }
        return $user;
    }

    public function login(string $username, string $password, string $role, ?string $oldToken): array
    {
        $account = $role === 'student' ? 'LOWER(username)' : 'username';
        $user = $this->one(
            'SELECT ' . self::USER_FIELDS . ", password_salt, password_hash FROM users
            WHERE $account = ? AND role = ? AND deleted_at IS NULL AND LEFT(username, 6) <> 'guest-'",
            [$role === 'student' ? strtolower($username) : $username, $role]
        );
        // Do the same amount of password work even when the account/role doesn't exist.
        $actual = self::passwordHash($password, $user['password_salt'] ?? str_repeat("\0", 16));
        $matched = hash_equals($user['password_hash'] ?? str_repeat("\0", 32), $actual);
        if ($user === null || !$matched || self::invalidStudent($user)) {
            throw new CardError(401, '账号、密码或登录身份不正确。');
        }
        unset($user['password_salt'], $user['password_hash']);
        $token = self::randomToken(32);
        $now = time();
        $this->transaction(true, function () use ($user, $oldToken, $token, $now, $actual): void {
            // Do not create a session if this password was just replaced by another request.
            $current = $this->one('SELECT password_hash FROM users WHERE id = ? AND deleted_at IS NULL FOR UPDATE', [$user['id']]);
            if (!$current || !hash_equals($current['password_hash'], $actual)) {
                throw new CardError(401, '密码已变更，请重新登录。');
            }
            if ($user['role'] === 'admin') {
                $this->audit((int) $user['id'], '登录', '管理后台');
            }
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
        return [$this->withAdminRole($user), $token];
    }

    public function confirmAdminPassword(int $adminId, string $password): void
    {
        $user = $this->one("SELECT password_salt, password_hash FROM users WHERE id = ? AND role = 'admin' AND deleted_at IS NULL", [$adminId]);
        if ($user === null || !hash_equals($user['password_hash'], self::passwordHash($password, $user['password_salt']))) {
            throw new CardError(403, '管理员密码不正确。');
        }
    }

    public function limitAction(string $action, string $remote, string $subject = ''): void
    {
        $source = self::sourceBucket($remote);
        $scopes = ['site' => 'all', 'source' => $source, 'pair' => $source . "\0" . $subject, 'subject' => $subject];
        $secret = $this->secret('rate_limit_secret');
        $buckets = [];
        foreach (self::RATE_LIMITS[$action] as [$scope, $limit, $duration]) {
            $key = hash_hmac('sha256', "$action:$scope:" . $scopes[$scope], $secret);
            $buckets[$key] = [$limit, $duration];
        }
        ksort($buckets);
        $now = time();
        if (random_int(1, 64) === 1) {
            $this->execute('DELETE FROM security_rate_limits WHERE window_ends <= ? ORDER BY window_ends LIMIT 500', [$now]);
        }
        $this->transaction(true, function () use ($buckets, $now): void {
            foreach ($buckets as $key => [$limit, $duration]) {
                $this->execute('INSERT INTO security_rate_limits (bucket_key, window_ends, attempt_count) VALUES (UNHEX(?), 0, 0)
                    ON DUPLICATE KEY UPDATE bucket_key = bucket_key', [$key]);
                $current = $this->one('SELECT window_ends, attempt_count FROM security_rate_limits
                    WHERE bucket_key = UNHEX(?) FOR UPDATE', [$key]);
                $ends = (int) $current['window_ends'];
                $active = $ends > $now;
                $attempts = $active ? (int) $current['attempt_count'] : 0;
                if ($attempts >= $limit) {
                    throw new CardError(429, '操作次数过多，请稍后再试。', $ends - $now);
                }
                $this->execute('UPDATE security_rate_limits SET window_ends = ?, attempt_count = ?
                    WHERE bucket_key = UNHEX(?)', [$active ? $ends : $now + $duration, $attempts + 1, $key]);
            }
        });
    }

    private static function sourceBucket(string $remote): string
    {
        $ip = inet_pton($remote);
        if ($ip === false) {
            return 'unknown';
        }
        if (str_starts_with($ip, str_repeat(chr(0), 10) . chr(255) . chr(255))) {
            $ip = substr($ip, 12);
        }
        return bin2hex(strlen($ip) === 16 ? substr($ip, 0, 8) : $ip);
    }

    private function secret(string $key): string
    {
        $secret = $this->one('SELECT value FROM settings WHERE `key` = ?', [$key])['value'] ?? null;
        if ($secret === null) {
            $this->execute('INSERT IGNORE INTO settings (`key`, value) VALUES (?, ?)', [$key, bin2hex(random_bytes(32))]);
            $secret = $this->one('SELECT value FROM settings WHERE `key` = ?', [$key])['value'];
        }
        return $secret;
    }

    public function logout(?string $token): void
    {
        if ($token !== null) {
            $this->transaction(true, function () use ($token): void {
                $user = $this->getUser($token);
                $this->deleteToken($token);
                if (($user['role'] ?? '') === 'admin') {
                    $this->audit((int) $user['id'], '退出登录', '管理后台');
                }
            });
        }
    }

    // Always called inside the transaction of the business operation.
    private function audit(int $adminId, string $action, string $target): void
    {
        $this->execute('INSERT INTO admin_operation_logs (admin_id, action, target, created_at) VALUES (?, ?, ?, ?)',
            [$adminId, $action, $target, self::stamp()]);
    }

    public function auditPage(int $page, string $actor, string $action): array
    {
        return $this->transaction(false, function () use ($page, $actor, $action): array {
            $from = ' FROM admin_operation_logs l JOIN users u ON u.id=l.admin_id WHERE 1=1';
            $args = [];
            if ($actor !== '') {
                $from .= ' AND u.username=?';
                $args[] = $actor;
            }
            if ($action !== '') {
                $from .= ' AND l.action=?';
                $args[] = $action;
            }
            $total = (int) $this->one('SELECT COUNT(*) AS n' . $from, $args)['n'];
            $page = min($page, max(1, (int) ceil($total / 20)));
            $items = $this->execute('SELECT u.username, l.action, l.target, l.created_at' . $from .
                ' ORDER BY l.id DESC LIMIT 20 OFFSET ?', [...$args, ($page - 1) * 20])->fetchAll();
            $actors = $this->execute("SELECT username FROM users WHERE role='admin' ORDER BY username")->fetchAll(PDO::FETCH_COLUMN);
            $actions = $this->execute('SELECT DISTINCT action FROM admin_operation_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
            return compact('items', 'total', 'page', 'actors', 'actions');
        });
    }

    public function accountPage(int $adminId, int $page, string $filter, string $q): array
    {
        return $this->transaction(false, function () use ($adminId, $page, $filter, $q): array {
            $where = " FROM users u WHERE u.deleted_at IS NULL AND LEFT(u.username,6)<>'guest-'";
            $params = [];
            if ($filter === 'blocked') {
                $where .= " AND u.role='student' AND LOWER(u.username)=LOWER(u.name)
                    AND LOWER(u.username)=LOWER(u.class_name)";
            } elseif ($filter !== 'all') {
                $where .= ' AND u.role=?';
                $params[] = $filter;
            }
            if ($q !== '') {
                $where .= ' AND (INSTR(LOWER(u.username),LOWER(?)) OR INSTR(LOWER(u.name),LOWER(?))
                    OR INSTR(LOWER(u.class_name),LOWER(?)))';
                array_push($params, $q, $q, $q);
            }
            $total = (int) $this->one('SELECT COUNT(*) AS n' . $where, $params)['n'];
            $page = min($page, max(1, (int) ceil($total / 10)));
            $items = $this->execute("SELECT u.id,u.username,u.name,u.class_name,u.role,
                (SELECT COUNT(*) FROM applications a WHERE a.student_id=u.id) AS application_count,
                (SELECT MAX(a.id) FROM applications a WHERE a.student_id=u.id) AS latest_id"
                . $where . ' ORDER BY u.id DESC LIMIT 10 OFFSET ?', [...$params, ($page - 1) * 10])->fetchAll();
            foreach ($items as &$item) {
                $item['self'] = (int) $item['id'] === $adminId;
                $item['shared_demo'] = $this->sharedDemoAccount($item['username']);
                $item['blocked'] = self::invalidStudent($item);
                $item['active'] = $item['role'] === 'student' ? $this->activeForAccount((int) $item['id']) : null;
            }
            unset($item);
            return compact('items', 'total', 'page');
        });
    }

    private function activeForAccount(int $id, bool $lock = false): ?array
    {
        $row = $this->one('SELECT id, number, status FROM applications WHERE active_student_id=?'
            . ($lock ? ' FOR UPDATE' : ''), [$id]);
        if ($row) {
            $event = $this->one('SELECT MAX(id) AS last_id FROM application_events WHERE application_id=?', [$row['id']]);
            $row['version'] = $row['id'] . ':' . $row['status'] . ':' . $event['last_id'];
        }
        return $row;
    }

    public function deleteAccount(int $adminId, int $id, string $username, string $password, string $closeVersion): void
    {
        if ($id === $adminId) {
            throw new CardError(403, '不能删除当前超级管理员。');
        }
        $this->transaction(true, function () use ($adminId, $id, $username, $password, $closeVersion): void {
            $actor = $this->one("SELECT id,role FROM users WHERE id=? AND deleted_at IS NULL FOR UPDATE", [$adminId]);
            if (($this->withAdminRole($actor)['admin_role'] ?? '') !== 'super') {
                throw new CardError(403, '仅超级管理员可以删除账号。');
            }
            $this->confirmAdminPassword($adminId, $password);
            $target = $this->one("SELECT id,username,role FROM users WHERE id=? AND deleted_at IS NULL
                AND LEFT(username,6)<>'guest-' FOR UPDATE", [$id]);
            if (!$target) {
                throw new CardError(404, '账号不存在或已删除，请刷新列表。');
            }
            $this->protectSharedAccount($target['username']);
            if ($username !== $target['username']) {
                throw new CardError(400, '确认账号不匹配，请输入要删除的完整账号。');
            }
            $student = $target['role'] === 'student';
            $active = $student ? $this->activeForAccount($id, true) : null;
            if (($active['version'] ?? '') !== $closeVersion) {
                throw new CardError(409, '在办申请未确认或已变化，请刷新列表后重新核对。');
            }
            $stamp = self::stamp();
            if ($active) {
                $appId = (int) $active['id'];
                $note = '超级管理员删除学生账号时确认关闭未完成的申请。';
                $this->resolveReschedule($appId, 'cancelled', $note, $stamp);
                $this->updateApplication($appId, $stamp, ['status' => 'closed']);
                $this->recordEvent($appId, $adminId, 'account_deleted', 'closed', '账号删除，申请已关闭', $note, $stamp);
                $this->audit($adminId, '关闭申请', $active['number']);
            }
            $this->execute('DELETE FROM sessions WHERE user_id=?', [$id]);
            $this->execute('DELETE FROM password_resets WHERE student_id=?', [$id]);
            // Retain the FK identity, not login credentials. Preserve staff usernames for historical audit attribution.
            $retired = $student ? 'deleted-' . $id : $username;
            $this->execute("UPDATE users SET deleted_at=?, username=?, name='已删除账号', college='', class_name='',
                phone='', password_salt=?, password_hash=? WHERE id=?", [$stamp, $retired, random_bytes(16), random_bytes(32), $id], [2,3]);
            $this->audit($adminId, '删除账号', ($student ? '学生' : '审核管理员') . " #$id");
        });
    }

    private function lockActiveUser(int $id, string $role): void
    {
        if (!$this->one('SELECT id FROM users WHERE id=? AND role=? AND deleted_at IS NULL LOCK IN SHARE MODE', [$id, $role])) {
            throw new CardError(401, '账号已失效，请重新登录。');
        }
    }


    private function lockStudentAccount(string $number): ?array
    {
        // Match pre-existing mixed-case student numbers just as the login form does.
        $row = $this->one("SELECT id FROM users WHERE role='student' AND deleted_at IS NULL AND LOWER(username)=?", [$number]);
        return $row ? $this->one("SELECT id, name, class_name FROM users
            WHERE id=? AND role='student' AND deleted_at IS NULL AND LOWER(username)=? FOR UPDATE", [$row['id'], $number]) : null;
    }

    public function issueCode(int $adminId, string $number, string $name, string $class, string $password): array
    {
        return $this->transaction(true, function () use ($adminId, $number, $name, $class, $password): array {
            $this->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$adminId]);
            $this->confirmAdminPassword($adminId, $password);
            $this->protectSharedAccount($number);
            $user = $this->lockStudentAccount($number);
            if (!$user || $user['name'] !== $name || $user['class_name'] !== $class) {
                throw new CardError(400, '学生资料不匹配，请核对注册时的学号、姓名和班级。');
            }
            $code = strtoupper(bin2hex(random_bytes(8)));
            $this->execute('DELETE FROM password_resets WHERE student_id=?', [$user['id']]);
            $this->execute('INSERT INTO password_resets (student_id, code_hash, expires_at) VALUES (?, ?, ?)',
                [$user['id'], hash('sha256', $code, true), time() + 600], [1]);
            $this->audit($adminId, '签发重置码', '学生账号 #' . $user['id']);
            return ['code' => $code];
        });
    }

    // Lock the account first in every password flow. Revoke all sessions and codes together.
    private function replacePassword(int $id, string $password): void
    {
        $salt = random_bytes(16);
        $this->execute('UPDATE users SET password_salt=?, password_hash=? WHERE id=?',
            [$salt, self::passwordHash($password, $salt), $id], [0, 1]);
        $this->execute('DELETE FROM sessions WHERE user_id=?', [$id]);
        $this->execute('DELETE FROM password_resets WHERE student_id=?', [$id]);
    }

    public function resetStudentPassword(string $number, string $code, string $password): void
    {
        $this->protectSharedAccount($number);
        $this->transaction(true, function () use ($number, $code, $password): void {
            $user = $this->lockStudentAccount($number);
            $reset = $this->one('SELECT code_hash, expires_at FROM password_resets WHERE student_id=? FOR UPDATE',
                [$user['id'] ?? 0]);
            if (!$reset || $reset['expires_at'] <= time() || !hash_equals($reset['code_hash'], hash('sha256', $code, true))) {
                throw new CardError(400, '学号或重置码不正确，或重置码已过期。');
            }
            $this->replacePassword((int) $user['id'], $password);
        });
    }

    public function changePassword(int $id, string $current, string $password): void
    {
        $this->transaction(true, function () use ($id, $current, $password): void {
            $row = $this->one('SELECT role, username, password_salt, password_hash FROM users WHERE id=? AND deleted_at IS NULL FOR UPDATE', [$id]);
            if (!$row || !hash_equals($row['password_hash'], self::passwordHash($current, $row['password_salt']))) {
                throw new CardError(403, '当前密码不正确。');
            }
            $this->protectSharedAccount($row['username']);
            if ($current === $password) {
                throw new CardError(400, '新密码不能与当前密码相同。');
            }
            $this->replacePassword($id, $password);
            if ($row['role'] === 'admin') {
                $this->audit($id, '修改密码', '本人账号');
            }
        });
    }

    public function announcementPage(bool $manage, int $page): array
    {
        return $this->transaction(false, function () use ($manage, $page): array {
            $from = ' FROM announcements' . ($manage ? '' : " WHERE status='published'");
            $fields = 'id, title, body, pinned, published_at' . ($manage ? ', status, version, updated_at' : '');
            $order = $manage ? 'updated_at DESC, id DESC' : 'pinned DESC, published_at DESC, id DESC';
            $total = (int) $this->one('SELECT COUNT(*) AS n' . $from)['n'];
            $page = min($page, max(1, (int) ceil($total / 10)));
            $items = $this->execute("SELECT $fields $from ORDER BY $order LIMIT 10 OFFSET ?", [($page - 1) * 10])->fetchAll();
            return compact('items', 'total', 'page');
        });
    }

    public function saveAnnouncement(int $adminId, int $id, int $version, string $status, string $title, string $body, bool $pinned): array
    {
        return $this->transaction(true, function () use ($adminId, $id, $version, $status, $title, $body, $pinned): array {
            $now = self::stamp();
            $published = $status === 'published' ? $now : null;
            $values = [$title, $body, $status, (int) $pinned, $adminId, $now, $published];
            if ($id === 0 && $version === 0 && $status !== 'withdrawn') {
                $this->execute('INSERT INTO announcements (title, body, status, pinned, updated_by, updated_at, published_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?)', $values);
                $id = (int) $this->pdo->lastInsertId();
            } else {
                $old = $this->one('SELECT status, version FROM announcements WHERE id=? FOR UPDATE', [$id]);
                if (!$old || (int) $old['version'] !== $version) {
                    throw new CardError(409, '公告已变更，请刷新后重新编辑。');
                }
                if (($old['status'] === 'published' && $status === 'draft') ||
                    ($old['status'] !== 'published' && $status === 'withdrawn')) {
                    throw new CardError(400, '请先检查公告的发布状态。');
                }
                if ($status === 'withdrawn') {
                    $this->execute("UPDATE announcements SET status='withdrawn', updated_by=?, updated_at=?, version=version+1 WHERE id=?",
                        [$adminId, $now, $id]);
                } else {
                    $this->execute('UPDATE announcements SET title=?, body=?, status=?, pinned=?, updated_by=?, updated_at=?,
                        published_at=?, version=version+1 WHERE id=?', [...$values, $id]);
                }
            }
            $action = match ($status) {
                'draft' => '保存草稿', 'withdrawn' => '撤下公告',
                'published' => ($old['status'] ?? '') === 'published' ? '更新公告' : '发布公告',
            };
            $this->audit($adminId, $action, "公告 #$id · 第" . ($version + 1) . '版');
            return ['id' => $id];
        });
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

    public function applications(string $status, string $query, int $page = 1, int $size = 20): array
    {
        return $this->transaction(false, function () use ($status, $query, $page, $size): array {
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
            $lastId = 0;
            foreach ($this->execute('SELECT status, COUNT(*) AS total, MAX(id) AS last_id FROM applications GROUP BY status') as $row) {
                $counts[$row['status']] = (int) $row['total'];
                $lastId = max($lastId, (int) $row['last_id']);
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
            $total = $where === '' ? $counts['all']
                : (int) $this->execute("SELECT COUNT(*) FROM applications $where", $params)->fetchColumn();
            $pages = max(1, (int) ceil($total / $size));
            $page = min($pages, $page);
            $offset = ($page - 1) * $size;
            // Only fetch the list fields. Events, comments and receipts belong in the detail endpoint.
            $rows = $this->execute("SELECT id, number, student_name, student_no, class_name, reason, (phone <> '') AS phone,
                description, status, created_at, (" . $this->overdueSql() . ") AS overdue,
                " . self::RESCHEDULE_PENDING_SQL . " AS pending_change,
                " . self::FEEDBACK_PENDING_SQL . " AS pending_reply
                FROM applications $where ORDER BY id DESC LIMIT ? OFFSET ?",
                [$cutoff, ...$params, $size, $offset])->fetchAll();
            foreach ($rows as &$row) {
                $row['overdue'] = (bool) $row['overdue'];
                $row['reschedule'] = $row['pending_change'] ? ['status' => 'pending'] : null;
                $row['feedback'] = $row['pending_reply'] ? ['replied_at' => null] : null;
                unset($row['pending_change'], $row['pending_reply']);
            }
            unset($row);
            return [
                'applications' => $rows,
                'pagination' => compact('page', 'size', 'total', 'pages'),
                'counts' => $counts,
                'clear_through' => (string) $lastId,
            ];
        });
    }

    public function statistics(): array
    {
        return $this->transaction(false, function (): array {
            $now = self::chinaNow();
            $today = $now->format('Y-m-d');
            $start = $now->modify('-29 days');
            $daily = [];
            for ($day = $start; $day <= $now; $day = $day->modify('+1 day')) {
                $date = $day->format('Y-m-d');
                $daily[$date] = ['date' => $date, 'received' => 0, 'completed' => 0];
            }
            $states = array_fill_keys(self::STATES, 0);
            foreach ($this->execute('SELECT status, COUNT(*) AS n FROM applications GROUP BY status') as $row) {
                $states[$row['status']] = (int) $row['n'];
            }
            $total = array_sum($states);
            $dates = $this->execute("SELECT LEFT(created_at,10) AS day, COUNT(*) AS n FROM applications
                WHERE created_at >= ? GROUP BY LEFT(created_at,10)", [$start->format('Y-m-d')]);
            foreach ($dates as $row) {
                if (isset($daily[$row['day']])) $daily[$row['day']]['received'] = (int) $row['n'];
            }
            $dates = $this->execute("SELECT LEFT(created_at,10) AS day, COUNT(*) AS n FROM application_events
                WHERE kind = 'complete' AND created_at >= ? GROUP BY LEFT(created_at,10)", [$start->format('Y-m-d')]);
            foreach ($dates as $row) {
                if (isset($daily[$row['day']])) $daily[$row['day']]['completed'] = (int) $row['n'];
            }
            $duration = $this->one("SELECT AVG(TIMESTAMPDIFF(SECOND, REPLACE(a.created_at,'T',' '),
                REPLACE(e.created_at,'T',' '))) AS seconds FROM applications a
                JOIN application_events e ON a.id=e.application_id AND e.kind='complete'
                WHERE a.status='completed' AND e.created_at >= a.created_at")['seconds'];
            $ratings = $this->one('SELECT COUNT(*) AS n, AVG(rating) AS score, AVG(rating >= 4) AS satisfied FROM application_feedback');
            return [
                'today' => $daily[$today]['received'],
                'month' => (int) $this->execute('SELECT COUNT(*) FROM applications WHERE created_at >= ? AND created_at < ?',
                    [$now->format('Y-m-01'), $now->modify('first day of next month')->format('Y-m-01')])->fetchColumn(),
                'daily' => array_values($daily), 'states' => $states, 'total' => $total,
                'completion' => $total ? round(100 * $states['completed'] / $total, 1) : null,
                'hours' => $duration === null ? null : round((float) $duration / 3600, 1),
                'ratings' => (int) $ratings['n'],
                'score' => $ratings['n'] ? round((float) $ratings['score'], 2) : null,
                'satisfaction' => $ratings['n'] ? round(100 * $ratings['satisfied'], 1) : null,
                'updated' => self::stamp($now),
            ];
        });
    }

    public function clearApplications(int $adminId, int $through, int $expectedCount): int
    {
        return $this->transaction(true, function () use ($adminId, $through, $expectedCount): int {
            // Lock the confirmed requests before removing their dependent rows.
            $rows = $this->execute('SELECT id FROM applications WHERE id <= ? ORDER BY id FOR UPDATE', [$through]);
            $count = count($rows->fetchAll(PDO::FETCH_COLUMN));
            $rows->closeCursor();
            if ($count === 0) {
                return 0;
            }
            if ($count !== $expectedCount) {
                throw new CardError(409, '申请数量已变化，请刷新列表后重新确认。');
            }
            foreach (['notifications', 'reschedule_requests', 'application_feedback', 'application_events'] as $table) {
                $this->execute("DELETE FROM $table WHERE application_id <= ?", [$through]);
            }
            $cleared = $this->execute('DELETE FROM applications WHERE id <= ?', [$through])->rowCount();
            if ($cleared !== $count) {
                throw new CardError(409, '申请数量已变化，请刷新列表后重新确认。');
            }
            $this->audit($adminId, '清空工作台', "共 $cleared 份 · 截至 #$through");
            return $cleared;
        });
    }

    public function application(int $id, ?int $studentId = null): array
    {
        return $this->transaction(false, fn (): array => $this->loadApplication($id, $studentId));
    }

    // The active list and the upload in progress share a single versioned control row.
    private function rosterState(string $lock = ''): array
    {
        $row = $this->one("SELECT value FROM settings WHERE `key` = 'registration_roster' " . $lock);
        return $row ? json_decode($row['value'], true, 16, JSON_THROW_ON_ERROR)
            : ['enabled' => false, 'count' => 0, 'version' => 0];
    }

    private function saveRosterState(array $state): void
    {
        $this->execute("UPDATE settings SET value = ? WHERE `key` = 'registration_roster'",
            [json_encode($state, JSON_THROW_ON_ERROR)]);
    }

    public function rosterStatus(): array
    {
        $state = $this->rosterState();
        unset($state['upload']);
        return $state;
    }

    public function configureRoster(int $adminId, int $version, string $action, int $total): array
    {
        return $this->transaction(true, function () use ($adminId, $version, $action, $total): array {
            $this->execute("INSERT IGNORE INTO settings (`key`, value) VALUES ('registration_roster', ?)",
                [json_encode(['enabled' => false, 'count' => 0, 'version' => 0], JSON_THROW_ON_ERROR)]);
            $state = $this->rosterState('FOR UPDATE');
            if ($version !== $state['version']) {
                throw new CardError(409, '名单已变更，请重新打开学籍名单。');
            }
            $this->execute('DELETE FROM student_roster WHERE staged = 1');
            unset($state['upload']);
            if ($action === 'import') {
                $token = bin2hex(random_bytes(24));
                $state['upload'] = ['token' => $token, 'admin' => $adminId, 'expires' => time() + 900,
                    'total' => $total, 'offset' => 0];
                $this->saveRosterState($state);
                return ['token' => $token];
            }
            if ($action === 'enable' && !$state['count']) {
                throw new CardError(409, '请先导入学校授权的完整名单。');
            }
            $state['enabled'] = $action === 'enable';
            $this->audit($adminId, $state['enabled'] ? '启用学籍核验' : '停用学籍核验', '学生注册');
            $state['version']++;
            $this->saveRosterState($state);
            return $state;
        });
    }

    private static function rosterKeys(string $secret, string $number, string $name, string $class): array
    {
        return [hash_hmac('sha256', "id\0$number", $secret, true),
            hash_hmac('sha256', "profile\0$number\0$name\0$class", $secret, true)];
    }

    public function importRosterRows(int $adminId, string $token, int $offset, array $rows): array
    {
        return $this->transaction(true, function () use ($adminId, $token, $offset, $rows): array {
            $state = $this->rosterState('FOR UPDATE');
            $upload = $state['upload'] ?? null;
            if (!$upload || $upload['admin'] !== $adminId || !hash_equals($upload['token'], $token)
                || $upload['expires'] < time() || $upload['offset'] !== $offset
                || $offset + count($rows) > $upload['total']) {
                throw new CardError(409, '导入进度已变化或超时，请重新导入完整文件。');
            }
            $secret = $this->secret('roster_secret');
            foreach ($rows as $row) {
                try {
                    $this->execute('INSERT INTO student_roster (staged, student_key, profile_key) VALUES (1, ?, ?)',
                        self::rosterKeys($secret, ...$row), [0, 1]);
                } catch (PDOException $e) {
                    if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                        throw new CardError(400, '第 ' . ($offset + 2) . ' 行学号重复，请修改后重新导入。');
                    }
                    throw $e;
                }
                $offset++;
            }
            if ($offset < $upload['total']) {
                $state['upload']['offset'] = $offset;
                $this->saveRosterState($state);
                return ['received' => $offset];
            }
            // Switch only on a complete, validated upload. Existing accounts are independent.
            $this->execute('DELETE FROM student_roster WHERE staged = 0');
            $this->execute('UPDATE student_roster SET staged = 0 WHERE staged = 1');
            unset($state['upload']);
            $state['count'] = $offset;
            $this->audit($adminId, '更新学籍名单', "$offset 条记录");
            $state['version']++;
            $this->saveRosterState($state);
            return $state;
        });
    }

    private function checkRoster(string $number, string $name, string $class): void
    {
        if ($this->rosterState('LOCK IN SHARE MODE')['enabled']) {
            $keys = self::rosterKeys($this->secret('roster_secret'), $number, $name, $class);
            if (!$this->one('SELECT 1 FROM student_roster WHERE staged = 0 AND student_key = ? AND profile_key = ?',
                $keys, [0, 1])) {
                throw new CardError(409, '资料与学籍名单不符，请联系学校核对。');
            }
        }
    }

    // The same number has one active code. Neither the code nor the profile is stored in clear text.
    private function registrationKeys(string $number, string $name, string $class, string $code): array
    {
        $secret = $this->secret('registration_secret');
        return [hash_hmac('sha256', $number, $secret, true),
            hash_hmac('sha256', "$number\0$name\0$class\0$code", $secret, true)];
    }

    public function issueRegistrationCode(int $adminId, string $number, string $name, string $class, string $password): array
    {
        return $this->transaction(true, function () use ($adminId, $number, $name, $class, $password): array {
            $this->one('SELECT id FROM users WHERE id=? FOR UPDATE', [$adminId]);
            $this->confirmAdminPassword($adminId, $password);
            $this->checkRoster($number, $name, $class);
            $code = strtoupper(bin2hex(random_bytes(8)));
            [$key, $digest] = $this->registrationKeys($number, $name, $class, $code);
            $expires = time() + 86400;
            $this->execute('DELETE FROM registration_codes WHERE expires_at <= ? LIMIT 100', [time()]);
            $this->execute('INSERT INTO registration_codes (student_key, code_hash, expires_at) VALUES (?,?,?)
                ON DUPLICATE KEY UPDATE code_hash=?, expires_at=?', [$key, $digest, $expires, $digest, $expires], [0,1,3]);
            // Check after locking the ticket so concurrent registration cannot leave a fresh unused code.
            if ($this->one('SELECT id FROM users WHERE LOWER(username)=?', [$number])) {
                throw new CardError(409, '该学号已注册。忘记密码请使用学生密码重置。');
            }
            $this->audit($adminId, '签发注册码', '学生资料 #' . substr(bin2hex($key), 0, 12));
            return ['code' => $code, 'expires_at' => date('Y-m-d H:i', $expires)];
        });
    }

    public function registerStudent(string $studentNo, string $name, string $className, string $password, string $code = ''): void
    {
        $this->transaction(true, function () use ($studentNo, $name, $className, $password, $code): void {
            $error = '该联院学号已注册，请直接登录。';
            $demo = $this->initialMode() === 'demo';
            if ($demo && $studentNo === 'demoowner') {
                throw new CardError(400, '请使用其他演示学号。');
            }
            // A demo number is reserved once the presenter has issued its code.
            if ($demo && $code === '') {
                [$key] = $this->registrationKeys($studentNo, $name, $className, '');
                if ($this->one('SELECT 1 FROM registration_codes WHERE student_key=? AND expires_at>? FOR UPDATE',
                    [$key, time()], [0])) {
                    throw new CardError(400, '该演示学号已签发注册码，请输入注册码或换一个虚构学号。');
                }
            } else {
                if (!preg_match('/\A[A-F0-9]{16}\z/D', $code)) {
                    throw new CardError(400, '请向学校管理员领取并输入 16 位一次性注册码。');
                }
                [$key, $digest] = $this->registrationKeys($studentNo, $name, $className, $code);
                $ticket = $this->one('SELECT code_hash, expires_at FROM registration_codes WHERE student_key=? FOR UPDATE',
                    [$key], [0]);
                if (!$ticket || $ticket['expires_at'] <= time() || !hash_equals($ticket['code_hash'], $digest)) {
                    throw new CardError(400, '注册码已失效或与学生资料不符，请核对后重试。');
                }
                // A failed roster check or account insert rolls back consumption of this code.
                $this->execute('DELETE FROM registration_codes WHERE student_key=?', [$key], [0]);
            }
            $this->checkRoster($studentNo, $name, $className);
            if ($this->one('SELECT id FROM users WHERE LOWER(username) = ?', [$studentNo])) {
                throw new CardError(409, $error);
            }
            try {
                $this->addUser($studentNo, $name, 'student', $password, '', $className);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    throw new CardError(409, $error);
                }
                throw $e;
            }
        });
    }

    public function latestStatus(int $studentId): ?string
    {
        $row = $this->one("SELECT CASE WHEN " . $this->overdueSql() . " THEN 'overdue' ELSE status END AS status
            FROM applications WHERE student_id = ? ORDER BY id DESC LIMIT 1",
            [self::overdueCutoff(), $studentId]);
        return $row['status'] ?? null;
    }

    public function claimLegacyApplication(array $student, string $code): array
    {
        $guest = 'guest-' . substr(hash('sha256', $code), 0, 56);
        return $this->transaction(true, function () use ($student, $guest): array {
            $this->lockActiveUser((int) $student['id'], 'student');
            // The original submit event keeps the guest owner available after a successful claim.
            $app = $this->one("SELECT a.id, a.student_id, a.student_no, u.id AS guest_id
                FROM users u JOIN application_events e ON e.actor_id = u.id AND e.kind = 'submit'
                JOIN applications a ON a.id = e.application_id
                WHERE u.username = ? LIMIT 1 FOR UPDATE", [$guest]);
            if ($app === null || strcasecmp($app['student_no'], $student['username']) !== 0) {
                throw new CardError(404, '查询码无效，或原申请的联院学号与本账号不一致。');
            }
            $studentId = (int) $student['id'];
            $owner = (int) $app['student_id'];
            if ($owner === (int) $app['guest_id']) {
                $this->execute('UPDATE applications SET student_id = ? WHERE id = ?', [$studentId, (int) $app['id']]);
            } elseif ($owner !== $studentId) {
                throw new CardError(404, '该申请无法关联到本账号。');
            }
            return $this->loadApplication((int) $app['id'], $studentId);
        });
    }

    public function submit(array $user, string $reason, string $phone, string $description): array
    {
        // Shared by current and legacy application routes. Ignore separators when detecting repeated text.
        $plain = preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($description, 'UTF-8'));
        if ($description !== '' && (!$plain || preg_match('/(.)\1{7,}|(.{2,64})\2{4,}/u', $plain) !== 0)) {
            throw new CardError(400, '请用文字说明补办原因，避免重复刷屏。');
        }
        return $this->submitTransaction($user['username'], function () use ($user, $reason, $phone, $description): array {
            $this->lockActiveUser((int) $user['id'], 'student');
            $id = $this->insertApplication($user, $reason, $phone, $description, self::stamp());
            return $this->loadApplication($id, $user['id']);
        });
    }

    private function submitTransaction(string $number, callable $insert): array
    {
        // Guest and signed-in submissions for the same number share the lock.
        $lock = hash('sha256', 'campus-card-apply:' . mb_strtolower($number, 'UTF-8'));
        if ((int) $this->execute('SELECT GET_LOCK(?, ?)', [$lock, self::BUSY_TIMEOUT])->fetchColumn() !== 1) {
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
            $this->execute('SELECT RELEASE_LOCK(?)', [$lock])->closeCursor();
        }
    }

    private const SUPPORT_FAQ = [
        [
            '怎么补办饭卡',
            '/\A(?:(?:饭卡|校园卡)(?:丢了|坏了)(?:怎么办|怎么补办)|(?:怎么|怎样|如何|哪里|在哪儿?)?(?:补办|办理补办|申请补办)(?:饭卡|校园卡)?(?:怎么申请|怎么补办|流程)?|补办(?:饭卡|校园卡)?需要填什么)\z/u',
            '正式站请先向学校管理员领取一次性注册码，演示站可直接注册。用联院学号登录后，进入「提交申请」，核对账号资料，填写补办理由即可。提交后在「我的申请」查看结果。',
        ],
        [
            '怎么查进度',
            '/\A(?:(?:怎么|怎样|如何|哪里|在哪儿?)?(?:查|查询|查看)(?:饭卡)?(?:补办|办理|审核)?(?:申请)?(?:进度|结果|状态)|(?:补办|办理|审核|申请)(?:进度|结果|状态)(?:怎么|怎样|如何)查)\z/u',
            '用联院学号登录后，打开「我的申请」查看本账号的办理进度、取卡时间和窗口。若手里有旧查询码，可以在那里关联以前的申请。',
        ],
        [
            '怎么改期',
            '/\A(?:(?:怎么|怎样|如何|哪里|在哪儿?)?(?:申请)?(?:改期|改取卡时间|更改取卡时间)|(?:取卡时间不合适|取卡时间冲突|取卡时间和上课冲突|取卡时间撞课)(?:怎么办)?)\z/u',
            '取卡时间安排好后，登录并在「我的申请」打开详情，选择「申请改期」并填写原因。提交后在原申请里查看处理结果。',
        ],
        [
            '领卡要带什么',
            '/\A(?:(?:领卡|取卡)(?:时)?(?:要|需要)(?:带|出示)(?:什么|哪些证件)|(?:领卡|取卡)(?:地点|时间)(?:怎么查|在哪儿?)?|(?:怎么|怎样|如何|哪里|在哪儿?)(?:领卡|取卡))\z/u',
            '请登录并打开申请详情，查看安排的取卡时间和窗口。领取时请按通知出示学生证等有效证件。',
        ],
        [
            '怎么撤回申请',
            '/\A(?:怎么|怎样|如何)?(?:撤回|取消)(?:补办|饭卡补办)?申请\z/u',
            '登录后可在申请详情里撤回待审核的申请。申请已进入后续办理时，可以转人工咨询。',
        ],
    ];

    private static function supportAutoReply(string $body): ?string
    {
        if (mb_strlen($body, 'UTF-8') > 40) {
            return null;
        }
        $question = preg_replace('/[\p{Z}\p{P}\s]+/u', '', $body) ?? '';
        $question = preg_replace('/\A(?:你好|您好)?(?:请问)?/u', '', $question) ?? '';
        foreach (self::SUPPORT_FAQ as [, $pattern, $reply]) {
            if (preg_match($pattern, $question)) {
                return $reply;
            }
        }
        return null;
    }

    public function modelStatus(): array
    {
        $ready = DeepSeek::ready();
        $configured = $this->one("SELECT 1 FROM settings WHERE `key`='deepseek_token'") !== null;
        return ['ready' => $ready, 'enabled' => $ready && $configured, 'configured' => $configured];
    }

    public function configureModel(int $adminId, ?string $key): array
    {
        $encrypted = $key === null ? null : DeepSeek::verifyAndSeal($key);
        return $this->transaction(true, function () use ($adminId, $encrypted): array {
            if ($encrypted === null) {
                $this->execute("DELETE FROM settings WHERE `key`='deepseek_token'");
            } else {
                $this->execute("INSERT INTO settings (`key`, value) VALUES ('deepseek_token', ?)
                    ON DUPLICATE KEY UPDATE value = ?", [$encrypted, $encrypted]);
            }
            $this->audit($adminId, $encrypted === null ? '关闭智能客服' : '配置智能客服', 'DeepSeek');
            return $this->modelStatus();
        });
    }

    // Run inference before acquiring any database locks. Recheck human hand-off inside the transaction.
    private function modelAnswer(string $visitorHash, string $source, string $body): ?string
    {
        if (!DeepSeek::eligible($body) || !DeepSeek::ready()) {
            return null;
        }
        $token = $this->one("SELECT value FROM settings WHERE `key`='deepseek_token'")['value'] ?? null;
        if (!$token || $this->one('SELECT 1 FROM support_conversations WHERE visitor_hash=? AND human_requested=1', [$visitorHash])) {
            return null;
        }
        try {
            $this->limitAction('model_call', $source, $visitorHash);
            $index = DeepSeek::classify($token, $body, array_column(self::SUPPORT_FAQ, 0));
            return $index === null ? null : '【DeepSeek 辅助】' . self::SUPPORT_FAQ[$index][2];
        } catch (Throwable $e) {
            error_log('Campus card: model unavailable, handing off to staff (' . get_class($e) . ')');
            return null;
        }
    }

    public function supportForVisitor(string $visitor): array
    {
        return $this->transaction(false, function () use ($visitor): array {
            $chat = $this->one('SELECT id, human_requested, awaiting_reply FROM support_conversations WHERE visitor_hash = ?',
                [hash('sha256', $visitor)]);
            $history = $chat ? $this->supportHistory((int) $chat['id']) : ['messages' => [], 'has_older' => false];
            if ($chat && (int) $chat['human_requested'] === 1) {
                return $history + ['mode' => (int) $chat['awaiting_reply'] === 1 ? 'waiting' : 'human', 'questions' => []];
            }
            return $history + ['mode' => 'bot', 'ai_available' => $this->modelStatus()['enabled'], 'questions' => array_column(array_slice(self::SUPPORT_FAQ, 0, 4), 0)];
        });
    }

    public function supportInbox(int $page): array
    {
        $offset = ($page - 1) * 25;
        $chats = $this->execute("SELECT c.id, c.awaiting_reply, c.updated_at,
            (SELECT SUBSTR(m.body, 1, 80) FROM support_messages m
                WHERE m.conversation_id = c.id AND m.is_bot = 0 ORDER BY m.id DESC LIMIT 1) AS preview
            FROM support_conversations c WHERE c.human_requested = 1
            ORDER BY c.awaiting_reply DESC, c.updated_at DESC, c.id DESC LIMIT 26 OFFSET $offset")->fetchAll();
        return ['conversations' => array_slice($chats, 0, 25), 'has_next' => count($chats) > 25];
    }

    public function supportForAdmin(int $id): array
    {
        if (!$this->one('SELECT id FROM support_conversations WHERE id = ? AND human_requested = 1', [$id])) {
            throw new CardError(404, '该人工会话不存在。');
        }
        return $this->supportHistory($id);
    }

    public function sendSupportMessage(string $visitor, string $source, ?string $body, bool $allowModel = false): void
    {
        $visitorHash = hash('sha256', $visitor);
        $suggestion = $body === null ? null : self::supportAutoReply($body);
        if ($body !== null && $suggestion === null && $allowModel) {
            $suggestion = $this->modelAnswer($visitorHash, $source, $body);
        }
        $sourceKey = hash_hmac('sha256', $source, $this->secret('support_source_secret'));
        if ((int) $this->execute('SELECT GET_LOCK(?, ?)', [$sourceKey, self::BUSY_TIMEOUT])->fetchColumn() !== 1) {
            throw new CardError(503, '客服暂时繁忙，请稍后重试。');
        }
        try {
            $this->transaction(true, function () use ($visitorHash, $sourceKey, $body, $suggestion): void {
                $now = self::chinaNow();
                $stamp = self::stamp($now);
                $chat = $this->one('SELECT id, human_requested FROM support_conversations WHERE visitor_hash = ? FOR UPDATE',
                    [$visitorHash]);
                $human = $chat && (int) $chat['human_requested'] === 1;
                if ($human && $body === null) {
                    return;
                }
                if ($chat === null) {
                    $opened = (int) $this->execute('SELECT COUNT(*) FROM support_conversations WHERE source_key = ? AND created_at >= ?',
                        [$sourceKey, self::stamp($now->modify('-1 hour'))])->fetchColumn();
                    if ($opened >= 30) {
                        throw new CardError(429, '新会话过多，请稍后再试。');
                    }
                    $this->execute('INSERT INTO support_conversations (visitor_hash, source_key, created_at, updated_at, human_requested)
                        VALUES (?, ?, ?, ?, 0)', [$visitorHash, $sourceKey, $stamp, $stamp]);
                    $id = (int) $this->pdo->lastInsertId();
                } else {
                    $id = (int) $chat['id'];
                    if ($body !== null) {
                        $recent = $this->one('SELECT created_at FROM support_messages
                            WHERE conversation_id = ? AND admin_id IS NULL AND is_bot = 0 ORDER BY id DESC LIMIT 1', [$id]);
                        if ($recent && $recent['created_at'] > self::stamp($now->modify('-3 seconds'))) {
                            throw new CardError(429, '发送太快了，请稍等几秒。');
                        }
                    }
                }
                $answer = null;
                if (!$human) {
                    $answer = $suggestion;
                    if ($answer === null) {
                        $this->execute('UPDATE support_conversations SET human_requested = 1 WHERE id = ?', [$id]);
                        $answer = '已转人工客服。客服可以看到前面的对话，你也可以继续补充问题。请稍后回到这里查看回复。';
                    }
                }
                $this->storeSupportMessage($id, null, $body ?? '请求转人工客服', $stamp);
                if ($answer !== null) {
                    $this->storeSupportMessage($id, null, $answer, $stamp, true);
                }
            });
        } finally {
            $this->execute('SELECT RELEASE_LOCK(?)', [$sourceKey])->closeCursor();
        }
    }

    public function replyToSupport(int $id, int $adminId, string $body): void
    {
        $this->transaction(true, function () use ($id, $adminId, $body): void {
            $this->lockActiveUser($adminId, 'admin');
            if (!$this->one('SELECT id FROM support_conversations WHERE id = ? AND human_requested = 1 FOR UPDATE', [$id])) {
                throw new CardError(404, '该人工会话不存在。');
            }
            $this->storeSupportMessage($id, $adminId, $body, self::stamp());
            $this->audit($adminId, '回复咨询', "会话 #$id");
        });
    }

    private function supportHistory(int $id): array
    {
        $rows = $this->execute("SELECT id, CASE WHEN is_bot = 1 THEN 'bot' WHEN admin_id IS NULL THEN 'visitor' ELSE 'staff' END AS sender,
            body, created_at FROM support_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 101", [$id])->fetchAll();
        return ['messages' => array_reverse(array_slice($rows, 0, 100)), 'has_older' => count($rows) > 100];
    }

    private function storeSupportMessage(int $id, ?int $adminId, string $body, string $stamp, bool $bot = false): void
    {
        $this->execute('INSERT INTO support_messages (conversation_id, admin_id, body, created_at, is_bot) VALUES (?, ?, ?, ?, ?)',
            [$id, $adminId, $body, $stamp, (int) $bot]);
        if (!$bot) {
            $this->execute('UPDATE support_conversations SET awaiting_reply = CASE WHEN human_requested = 1 THEN ? ELSE 0 END,
                updated_at = ? WHERE id = ?', [$adminId === null ? 1 : 0, $stamp, $id]);
        }
    }

    public function readNotifications(int $studentId, ?int $id): void
    {
        $this->transaction(true, function () use ($studentId, $id): void {
            $stamp = self::stamp();
            if ($id === null) {
                $this->execute(
                    "UPDATE notifications SET read_at = GREATEST(?, created_at) WHERE student_id = ? AND read_at IS NULL",
                    [$stamp, $studentId]
                );
            } else {
                $updated = $this->execute(
                    "UPDATE notifications SET read_at = COALESCE(read_at, GREATEST(?, created_at))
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
            $this->lockActiveUser($actorId, 'admin');
            $now = self::chinaNow();
            $this->applyChange($appId, $actorId, $operation, self::stamp($now), $details, true, self::overdueCutoff($now));
            $action = match ($operation) {
                'review' => $details['decision'] === 'approve' ? '通过申请' : '驳回申请',
                'schedule' => '安排取卡', 'complete' => '确认领取', 'close' => '关闭申请',
                'decline-reschedule' => '拒绝改期', 'respond-feedback' => '回复评价',
            };
            $application = $this->loadApplication($appId, null, self::overdueCutoff($now));
            $this->audit($actorId, $action, $application['number']);
            return $application;
        });
    }

    public function studentChange(int $appId, int $studentId, string $op, array $details): array
    {
        return $this->transaction(true, function () use ($appId, $studentId, $op, $details): array {
            $this->lockActiveUser($studentId, 'student');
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

    private function hasAdmin(): bool
    {
        return $this->execute("SELECT 1 FROM users WHERE role = 'admin' AND deleted_at IS NULL LIMIT 1")->fetchColumn() !== false;
    }

    private function transaction(bool $write, callable $action): mixed
    {
        // Reads after acquiring an application row lock must see the latest committed state.
        $isolation = $write ? 'READ COMMITTED' : 'REPEATABLE READ';
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL ' . $isolation);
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
        return "status = 'scheduled' AND CONCAT(pickup_at, ':00') < ?";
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
        $admin = $this->addUser('DemoAdmin', '演示管理员', 'admin', 'FenDemoA1!');
        $students = [
            ['2024010101', '林晓雨', '信息工程学院', '软件工程 2401 班', '13800138001'],
            ['2024010102', '陈子涵', '管理学院', '工商管理 2402 班', '13900139002'],
            ['2024030303', '周文博', '外国语学院', '英语 2403 班', '13600136003'],
            ['2024040404', '许佳宁', '设计学院', '视觉传达 2401 班', '13700137004'],
        ];
        $rows = [];
        foreach ($students as $i => [$username, $name, $college, $className, $phone]) {
            $id = $this->addUser($username, $name, 'student', $i === 0 ? 'FenDemoS1!' : self::randomToken(24),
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
        // Allocate the ID in the database. The temporary number is replaced before commit.
        $this->execute(
            'INSERT INTO applications(number, student_id, student_name, student_no, college,
                class_name, reason, phone, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            ['TMP' . bin2hex(random_bytes(16)), $user['id'], $user['name'], $user['username'], $user['college'],
                $user['class_name'], $reason, $phone, $description, $stamp, $stamp]
        );
        $id = (int) $this->pdo->lastInsertId();
        $this->execute('UPDATE applications SET number = ? WHERE id = ?', [self::applicationNumber($id, $stamp), $id]);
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
        return $this->one($sql . ' FOR UPDATE', $params) ?? throw new CardError(404, '未找到这条申请。');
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
