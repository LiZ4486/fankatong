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
            'SELECT ' . self::USER_FIELDS . " FROM users
            WHERE id = (SELECT user_id FROM sessions WHERE token_hash = ? AND expires_at > ?)
                AND LEFT(username, 6) <> 'guest-'",
            [self::tokenHash($token), time()],
            [0]
        );
    }

    public function login(string $username, string $password, string $role, ?string $oldToken): array
    {
        $account = $role === 'student' ? 'LOWER(username)' : 'username';
        $user = $this->one(
            'SELECT ' . self::USER_FIELDS . ", password_salt, password_hash FROM users
            WHERE $account = ? AND role = ? AND LEFT(username, 6) <> 'guest-'",
            [$role === 'student' ? strtolower($username) : $username, $role]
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

    public function registerStudent(string $studentNo, string $name, string $className, string $password): void
    {
        if ($this->one('SELECT id FROM users WHERE LOWER(username) = ?', [$studentNo])) {
            throw new CardError(409, '该联院学号已注册，请直接登录。');
        }
        try {
            $this->addUser($studentNo, $name, 'student', $password, '', $className);
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                throw new CardError(409, '该联院学号已注册，请直接登录。');
            }
            throw $error;
        }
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
        return $this->submitTransaction($user['username'], function () use ($user, $reason, $phone, $description): array {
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
            '先用联院学号注册并登录。进入「提交申请」，核对账号资料，填写补办理由即可。提交后在「我的申请」查看结果。',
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

    public function supportForVisitor(string $visitor): array
    {
        return $this->transaction(false, function () use ($visitor): array {
            $chat = $this->one('SELECT id, human_requested, awaiting_reply FROM support_conversations WHERE visitor_hash = ?',
                [hash('sha256', $visitor)]);
            $history = $chat ? $this->supportHistory((int) $chat['id']) : ['messages' => [], 'has_older' => false];
            if ($chat && (int) $chat['human_requested'] === 1) {
                return $history + ['mode' => (int) $chat['awaiting_reply'] === 1 ? 'waiting' : 'human', 'questions' => []];
            }
            return $history + ['mode' => 'bot', 'questions' => array_column(array_slice(self::SUPPORT_FAQ, 0, 4), 0)];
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

    public function sendSupportMessage(string $visitor, string $source, ?string $body): void
    {
        $visitorHash = hash('sha256', $visitor);
        $secret = $this->one("SELECT value FROM settings WHERE `key` = 'support_source_secret'")['value'] ?? null;
        if ($secret === null) {
            $this->execute("INSERT IGNORE INTO settings (`key`, value) VALUES ('support_source_secret', ?)", [bin2hex(random_bytes(32))]);
            $secret = $this->one("SELECT value FROM settings WHERE `key` = 'support_source_secret'")['value'];
        }
        $sourceKey = hash_hmac('sha256', $source, $secret);
        if ((int) $this->execute('SELECT GET_LOCK(?, ?)', [$sourceKey, self::BUSY_TIMEOUT])->fetchColumn() !== 1) {
            throw new CardError(503, '客服暂时繁忙，请稍后重试。');
        }
        try {
            $this->transaction(true, function () use ($visitorHash, $sourceKey, $body): void {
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
                    $answer = $body === null ? null : self::supportAutoReply($body);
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
            if (!$this->one('SELECT id FROM support_conversations WHERE id = ? AND human_requested = 1 FOR UPDATE', [$id])) {
                throw new CardError(404, '该人工会话不存在。');
            }
            $this->storeSupportMessage($id, $adminId, $body, self::stamp());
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
        return $this->execute("SELECT 1 FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn() !== false;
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
