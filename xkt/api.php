<?php
declare(strict_types=1);

// phpStudy FastCGI entry point. Database and application logic are not in the public root.
ini_set('display_errors', '0');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Shanghai');

const CARD_TTL = 43200;
const CARD_BODY_LIMIT = 16384;
const CARD_FILTERS = [
    'pending', 'approved', 'rejected', 'scheduled', 'completed', 'withdrawn', 'closed',
    'overdue', 'reschedule_pending', 'feedback_pending',
];

function jsonResult(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    exit;
}

// A public deployment must configure its exact HTTPS origin at the web server.
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$isTestServer = PHP_SAPI === 'cli-server';
$demoSite = ($_SERVER['CARD_DEMO_SITE'] ?? '') === '1';
define('CARD_COOKIE', $demoSite ? 'card_demo_session' : 'card_session');
define('CARD_SUPPORT_COOKIE', $demoSite ? 'card_demo_support' : 'card_support');
define('CARD_COOKIE_PATH', $demoSite ? '/demo/' : '/');
$publicOrigin = $_SERVER['CARD_PUBLIC_ORIGIN'] ?? getenv('CARD_PUBLIC_ORIGIN', true);
$isPublic = is_string($publicOrigin) && $publicOrigin !== '';
if ($isPublic) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    if (!preg_match('/\Ahttps:\/\/[a-z0-9.-]+(?::[0-9]{1,5})?\z/D', $publicOrigin)
        || $publicOrigin !== $scheme . '://' . $host) {
        jsonResult(403, ['error' => '请通过已配置的 HTTPS 地址访问。']);
    }
} elseif (!in_array($remote, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)
    || (!$isTestServer && $host !== 'zzzxkt' && $host !== 'zzzxkt:80')
    || ($isTestServer && !preg_match('/\A(?:127\.0\.0\.1|localhost|zzzxkt)(?::[0-9]{1,5})?\z/D', $host))) {
    jsonResult(403, ['error' => '仅允许从本机站点访问。']);
}

function sameOrigin(string $host): void
{
    $fetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'none'], true)) {
        throw new CardError(403, '不允许跨源提交。');
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $expected = $scheme . '://' . ($scheme === 'http' && str_ends_with($host, ':80') ? substr($host, 0, -3) : $host);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        if ($origin !== $expected) {
            throw new CardError(403, '不允许跨源提交。');
        }
        return;
    }
    $referer = $_SERVER['HTTP_REFERER'] ?? '';
    if ($referer !== '' && $referer !== $expected && !str_starts_with($referer, $expected . '/')) {
        throw new CardError(403, '不允许跨源提交。');
    }
}

function readBody(): array
{
    $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
    if ($type !== 'application/json') {
        throw new CardError(415, '请使用 application/json 格式提交。');
    }
    $contentLength = (string) ($_SERVER['CONTENT_LENGTH'] ?? '');
    if ($contentLength !== '' && !ctype_digit($contentLength)) {
        throw new CardError(400, '请求内容长度不正确。');
    }
    if ($contentLength !== '' && (int) $contentLength > CARD_BODY_LIMIT) {
        throw new CardError(413, '请求内容过长。');
    }
    $raw = file_get_contents('php://input', false, null, 0, CARD_BODY_LIMIT + 1);
    if (!is_string($raw) || $raw === '') {
        throw new CardError(400, '请提交 JSON 对象。');
    }
    if (strlen($raw) > CARD_BODY_LIMIT) {
        throw new CardError(413, '请求内容过长。');
    }
    try {
        $body = json_decode($raw, false, 64, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        throw new CardError(400, '请求内容不是有效的 UTF-8 JSON。');
    }
    if (!$body instanceof stdClass) {
        throw new CardError(400, '请提交 JSON 对象。');
    }
    return get_object_vars($body);
}

function onlyKeys(array $data, string ...$keys): void
{
    if (array_diff(array_keys($data), $keys)) {
        throw new CardError(400, '请求包含不支持的字段。');
    }
}

function cardText(array $data, string $key, string $label, int $max, bool $optional = false, bool $multiline = false): string
{
    $value = array_key_exists($key, $data) ? $data[$key] : ($optional ? '' : null);
    if (!is_string($value)) {
        throw new CardError(400, $label . '必须填写为文本。');
    }
    if (preg_match($multiline ? '/[\x00-\x08\x0B\x0C\x0E-\x1F]/' : '/[\x00-\x1F]/', $value)) {
        throw new CardError(400, $label . '包含无效字符。');
    }
    $value = preg_replace('/\A[\p{Z}\s]+|[\p{Z}\s]+\z/u', '', $value);
    if ($value === null) {
        throw new CardError(400, $label . '包含无效字符。');
    }
    if ($value === '' && !$optional) {
        throw new CardError(400, '请填写' . $label . '。');
    }
    if ($value !== '' && preg_match('/\A[\p{Z}\p{C}\s]*\z/u', $value)) {
        throw new CardError(400, $label . '必须包含可见文字。');
    }
    if (mb_strlen($value, 'UTF-8') > $max) {
        throw new CardError(400, "$label 不能超过 $max 个字符。");
    }
    return $value;
}

function profileText(array $input, string $key, string $label, int $max): string
{
    $text = cardText($input, $key, $label, $max);
    if (preg_match('/[<>\p{Cf}]/u', $text) || !preg_match('/[\p{L}\p{N}]/u', $text)) {
        throw new CardError(400, $label . '格式不正确，请填写正常的姓名或班级。');
    }
    return $text;
}

function newPassword(array $input): string
{
    $password = $input['password'] ?? null;
    if (!is_string($password) || strlen($password) > 512 || mb_strlen($password, 'UTF-8') < 8
        || mb_strlen($password, 'UTF-8') > 128 || preg_match('/\A\s*\z/u', $password)) {
        throw new CardError(400, '请设置 8 至 128 个字符的密码。');
    }
    return $password;
}

function currentPassword(array $input): string
{
    $value = $input['current'] ?? null;
    if (!is_string($value) || $value === '' || strlen($value) > 1024) {
        throw new CardError(400, '请输入当前密码。');
    }
    return $value;
}

function listPage(): int
{
    $page = $_GET['page'] ?? '1';
    if (!is_string($page) || !preg_match('/^[1-9][0-9]{0,7}$/D', $page)) {
        throw new CardError(400, '页码无效。');
    }
    return (int) $page;
}

function studentNumber(array $input): string
{
    $studentNo = strtolower(cardText($input, 'student_no', '联院学号', 32));
    if (!preg_match('/\A[a-z0-9]{4,32}\z/D', $studentNo)) {
        throw new CardError(400, '联院学号需为 4 至 32 位英文字母或数字。');
    }
    return $studentNo;
}

function registrationProfile(array $input): array
{
    $number = studentNumber($input);
    $name = profileText($input, 'name', '姓名', 120);
    $class = profileText($input, 'class_name', '班级', 100);
    if (!preg_match("/\A\p{L}[\p{L}\p{M} .·'’\-]*\z/u", $name)
        || strcasecmp($name, $class) === 0 || strcasecmp($name, $number) === 0 || strcasecmp($class, $number) === 0) {
        throw new CardError(400, '请分别填写学号、学生姓名和班级，姓名不能含数字。');
    }
    return [$number, $name, $class];
}

function rosterRequest(CardDb $db, int $adminId, string $remote, array $input): array
{
    $action = cardEnum($input, 'action', ['import', 'rows', 'enable', 'disable'], '名单操作无效。');
    if ($action === 'rows') {
        onlyKeys($input, 'action', 'token', 'offset', 'rows');
        $offset = $input['offset'] ?? null;
        $rows = $input['rows'] ?? null;
        if (!is_int($offset) || $offset < 0 || $offset >= 20000 || !is_array($rows) || !$rows || count($rows) > 250) {
            throw new CardError(400, '名单分批数据无效。');
        }
        $token = cardText($input, 'token', '导入凭证', 48);
        $validated = [];
        foreach ($rows as $i => $row) {
            try {
                if (!is_array($row) || count($row) !== 3) {
                    throw new CardError(400, '每行需要联院学号、姓名和班级三列。');
                }
                $fields = array_combine(['student_no', 'name', 'class_name'], $row);
                $validated[] = [studentNumber($fields), profileText($fields, 'name', '姓名', 120),
                    profileText($fields, 'class_name', '班级', 100)];
            } catch (CardError $e) {
                throw new CardError(400, '第 ' . ($offset + $i + 2) . ' 行有误。' . $e->getMessage());
            }
        }
        return $db->importRosterRows($adminId, $token, $offset, $validated);
    }
    onlyKeys($input, 'action', 'version', 'password', 'total');
    $version = $input['version'] ?? null;
    $total = $input['total'] ?? 0;
    if (!is_int($version) || $version < 0 || !is_int($total)
        || ($action === 'import' && ($total < 1 || $total > 20000))) {
        throw new CardError(400, '请检查名单版本和人数，每份名单限 1 至 20000 人。');
    }
    $password = $input['password'] ?? null;
    if (!is_string($password) || $password === '' || strlen($password) > 1024) {
        throw new CardError(400, '请输入当前管理员密码。');
    }
    $db->limitAction('roster', $remote, (string) $adminId);
    $db->confirmAdminPassword($adminId, $password);
    return $db->configureRoster($adminId, $version, $action, $total);
}

function cardEnum(array $data, string $key, array $choices, string $error): string
{
    $value = $data[$key] ?? null;
    if (!is_string($value) || !in_array($value, $choices, true)) {
        throw new CardError(400, $error);
    }
    return $value;
}

function pathId(string $text): int
{
    $value = ltrim($text, '0');
    $max = (string) PHP_INT_MAX;
    if ($value === '' || strlen($value) > strlen($max) || (strlen($value) === strlen($max) && strcmp($value, $max) > 0)) {
        throw new CardError(400, '申请编号必须是有效的正整数。');
    }
    return (int) $value;
}

function tokenFromCookie(): ?string
{
    $token = $_COOKIE[CARD_COOKIE] ?? null;
    return is_string($token) && preg_match('/\A[A-Za-z0-9_-]{43}\z/D', $token) ? $token : null;
}

function sendSessionCookie(?string $token): void
{
    setcookie(CARD_COOKIE, $token ?? '', [
        'expires' => $token === null ? time() - 86400 : time() + CARD_TTL,
        'path' => CARD_COOKIE_PATH,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}

function supportVisitor(): ?string
{
    $cookie = $_COOKIE[CARD_SUPPORT_COOKIE] ?? null;
    return is_string($cookie) && preg_match('/\A[0-9a-f]{64}\z/D', $cookie) ? $cookie : null;
}

function requireRole(CardDb $db, string $role, ?string $token): array
{
    $user = $db->getUser($token);
    if ($user === null) {
        throw new CardError(401, '请先登录。');
    }
    if ($user['role'] !== $role) {
        throw new CardError(403, '当前账号没有访问权限。');
    }
    return $user;
}

function requireSuper(CardDb $db, ?string $token): array
{
    $admin = requireRole($db, 'admin', $token);
    if (($admin['admin_role'] ?? '') !== 'super') {
        throw new CardError(403, '仅超级管理员可进行该操作。');
    }
    return $admin;
}

function operationData(string $op, array $data): array
{
    if ($op === 'review') {
        onlyKeys($data, 'decision', 'note');
        $decision = cardEnum($data, 'decision', ['approve', 'reject'], '请选择通过或驳回。');
        $note = cardText($data, 'note', '审核说明', 500, true, true);
        if ($decision === 'reject' && $note === '') {
            throw new CardError(400, '驳回时必须填写审核说明。');
        }
        return ['decision' => $decision, 'note' => $note];
    }
    if ($op === 'schedule') {
        onlyKeys($data, 'pickup_at', 'pickup_location', 'pickup_note');
        $at = cardText($data, 'pickup_at', '取卡时间', 16);
        $date = preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/D', $at)
            ? DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $at) : false;
        if (!$date || $date->format('Y-m-d\TH:i') !== $at || substr($at, 0, 4) === '0000') {
            throw new CardError(400, '取卡时间无效，请按 YYYY-MM-DDTHH:MM 填写。');
        }
        return [
            'pickup_at' => $at,
            'pickup_location' => cardText($data, 'pickup_location', '取卡地点', 120),
            'pickup_note' => cardText($data, 'pickup_note', '取卡备注', 500, true, true),
        ];
    }
    if ($op === 'withdraw') {
        onlyKeys($data, 'note');
        return ['note' => cardText($data, 'note', '撤回说明', 500, true, true)];
    }
    if (in_array($op, ['request-reschedule', 'decline-reschedule', 'close', 'respond-feedback'], true)) {
        onlyKeys($data, 'note');
        $label = match ($op) {
            'request-reschedule' => '改期说明',
            'decline-reschedule' => '拒绝改期原因',
            'close' => '关闭原因',
            'respond-feedback' => '回复内容',
        };
        return ['note' => cardText($data, 'note', $label, 500, false, true)];
    }
    if ($op === 'feedback') {
        onlyKeys($data, 'rating', 'comment');
        $rating = $data['rating'] ?? null;
        if (!is_int($rating) || $rating < 1 || $rating > 5) {
            throw new CardError(400, '请选择 1 至 5 分。');
        }
        return ['rating' => $rating, 'comment' => cardText($data, 'comment', '评价建议', 500, true, true)];
    }
    onlyKeys($data);
    return [];
}

try {
    // CLI test overrides are not controlled by HTTP; FastCGI uses the adjacent private directory.
    $privateDir = ($isTestServer ? getenv('CARD_PRIVATE_DIR', true) : false) ?: dirname(__DIR__) . '/xkt-data';
    require $privateDir . '/db.php';
    $route = $_GET['route'] ?? '';
    if (!is_string($route) || strlen($route) > 160 || !str_starts_with($route, '/api/')) {
        throw new CardError(404, '接口不存在。');
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        throw new CardError(405, '不支持这种请求方法。');
    }
    if ($method === 'POST') {
        sameOrigin($host);
        $input = readBody();
    }
    $mysqlConfig = $privateDir . ($demoSite ? '/mysql.demo.php' : '/mysql.local.php');
    if (!is_file($mysqlConfig)) {
        throw new CardError(503, '请先配置饭卡通的 MySQL 数据库。');
    }
    $config = require $mysqlConfig;
    if (!is_array($config)) {
        throw new CardError(503, 'MySQL 数据库配置格式不正确。');
    }
    $db = new CardDb($config);
    $demo = $db->initialize($demoSite, !$isPublic && !$demoSite ? (getenv('CARD_ADMIN_PASSWORD', true) ?: null) : null);
    if (($isPublic || $demoSite) && $demo !== $demoSite) {
        throw new CardError(503, '站点数据库环境配置不正确。');
    }
    $token = tokenFromCookie();

    if ($method === 'GET' && $route === '/api/announcements') {
        jsonResult(200, $db->announcementPage(false, listPage()));
    }
    if ($method === 'GET' && $route === '/api/admin/accounts') {
        $actor = requireSuper($db, $token);
        $filter = isset($_GET['filter']) ? cardEnum($_GET, 'filter', ['all', 'student', 'admin', 'blocked'], '账号筛选无效。') : 'all';
        jsonResult(200, $db->accountPage((int) $actor['id'], listPage(), $filter, cardText($_GET, 'q', '搜索内容', 120, true)));
    }
    if ($method === 'POST' && $route === '/api/admin/accounts/delete') {
        $actor = requireSuper($db, $token);
        onlyKeys($input, 'id', 'confirmation', 'current', 'close_version');
        $id = $input['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new CardError(400, '账号编号无效。');
        }
        $db->limitAction('delete_account', $remote, (string) $actor['id']);
        $db->deleteAccount((int) $actor['id'], $id, cardText($input, 'confirmation', '确认账号', 64),
            currentPassword($input), cardText($input, 'close_version', '在办申请确认信息', 64, true));
        jsonResult(200, ['deleted' => true]);
    }
    if ($method === 'GET' && $route === '/api/admin/logs') {
        requireSuper($db, $token);
        jsonResult(200, $db->auditPage(listPage(), cardText($_GET, 'actor', '操作人', 64, true),
            cardText($_GET, 'action', '操作类型', 40, true)));
    }
    if ($route === '/api/admin/announcements') {
        $admin = requireSuper($db, $token);
        if ($method === 'GET') {
            jsonResult(200, $db->announcementPage(true, listPage()));
        }
        onlyKeys($input, 'id', 'version', 'title', 'body', 'status', 'pinned');
        $status = cardEnum($input, 'status', ['draft', 'published', 'withdrawn'], '请选择公告状态。');
        $id = $input['id'] ?? 0;
        $version = $input['version'] ?? 0;
        if (!is_int($id) || $id < 0 || !is_int($version) || $version < 0 || !is_bool($input['pinned'] ?? false)) {
            throw new CardError(400, '公告信息无效。');
        }
        jsonResult(200, $db->saveAnnouncement((int) $admin['id'], $id, $version, $status,
            cardText($input, 'title', '公告标题', 60, $status === 'withdrawn'),
            cardText($input, 'body', '公告正文', 1000, $status === 'withdrawn', true), $input['pinned'] ?? false));
    }
    if ($method === 'POST' && in_array($route, ['/api/admin/reset-code', '/api/admin/registration-code'], true)) {
        $admin = requireSuper($db, $token);
        onlyKeys($input, 'student_no', 'name', 'class_name', 'verified', 'current');
        if (($input['verified'] ?? null) !== true) {
            throw new CardError(400, '请先当面核验学生证件。');
        }
        $db->limitAction('issue_code', $remote, (string) $admin['id']);
        if ($route === '/api/admin/registration-code') {
            [$number, $name, $class] = registrationProfile($input);
            jsonResult(200, $db->issueRegistrationCode((int) $admin['id'], $number, $name, $class, currentPassword($input)));
        }
        jsonResult(200, $db->issueCode((int) $admin['id'], studentNumber($input),
            profileText($input, 'name', '姓名', 120), profileText($input, 'class_name', '班级', 100), currentPassword($input)));
    }
    if ($method === 'POST' && in_array($route, ['/api/password/change', '/api/password/reset'], true)) {
        $user = $db->getUser($token);
        if ($route === '/api/password/change') {
            onlyKeys($input, 'current', 'password');
            if (!$user) {
                throw new CardError(401, '请先登录。');
            }
            $db->limitAction('change_password', $remote, (string) $user['id']);
            $db->changePassword((int) $user['id'], currentPassword($input), newPassword($input));
            sendSessionCookie(null);
        } else {
            onlyKeys($input, 'student_no', 'code', 'password');
            if ($user) {
                throw new CardError(409, '请先退出当前账号。');
            }
            $number = studentNumber($input);
            $db->limitAction('reset', $remote, $number);
            $db->resetStudentPassword($number, strtoupper(cardText($input, 'code', '重置码', 16)), newPassword($input));
        }
        jsonResult(200, ['ok' => true]);
    }

    if ($route === '/api/admin/model') {
        $admin = requireSuper($db, $token);
        if ($method === 'GET') {
            jsonResult(200, $db->modelStatus());
        }
        onlyKeys($input, 'action', 'password', 'key');
        $action = cardEnum($input, 'action', ['enable', 'disable'], '请选择客服操作。');
        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '' || strlen($password) > 1024) {
            throw new CardError(400, '请输入当前管理员密码。');
        }
        $db->limitAction('model_config', $remote, (string) $admin['id']);
        $db->confirmAdminPassword((int) $admin['id'], $password);
        $result = $db->configureModel((int) $admin['id'], $action === 'enable' ? cardText($input, 'key', 'API Key', 200) : null);
        error_log(sprintf('Campus card: administrator %d changed model status: %s', $admin['id'], $action));
        jsonResult(200, $result);
    }
    if ($method === 'GET' && $route === '/api/admin/statistics') {
        requireRole($db, 'admin', $token);
        jsonResult(200, $db->statistics());
    }

    if ($route === '/api/admin/roster') {
        $admin = requireSuper($db, $token);
        $result = $method === 'GET' ? $db->rosterStatus()
            : rosterRequest($db, (int) $admin['id'], $remote, $input);
        if ($method === 'POST' && isset($result['version'])) {
            error_log(sprintf('Campus card: administrator %d roster %s, count %d, version %d',
                $admin['id'], $input['action'], $result['count'], $result['version']));
        }
        jsonResult(200, $result);
    }

    if ($method === 'GET') {
        if ($route === '/api/session') {
            jsonResult(200, ['user' => $db->getUser($token), 'demo' => $demo, 'demo_site' => $demoSite,
                'registration_code_required' => !$demo, 'roster_enabled' => $db->rosterStatus()['enabled']]);
        }
        if ($route === '/api/support') {
            sameOrigin($host);
            $visitor = supportVisitor();
            if ($visitor === null) {
                $visitor = bin2hex(random_bytes(32));
                setcookie(CARD_SUPPORT_COOKIE, $visitor, [
                    'expires' => time() + 30 * 86400, 'path' => CARD_COOKIE_PATH,
                    'secure' => $isPublic, 'httponly' => true, 'samesite' => 'Strict',
                ]);
            }
            jsonResult(200, $db->supportForVisitor($visitor));
        }
        if ($route === '/api/admin/support') {
            requireRole($db, 'admin', $token);
            $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
            if ($page === false) {
                throw new CardError(400, '会话列表页码无效。');
            }
            jsonResult(200, $db->supportInbox($page));
        }
        if (preg_match('#\A/api/admin/support/([0-9]{1,19})\z#D', $route, $match)) {
            requireRole($db, 'admin', $token);
            jsonResult(200, $db->supportForAdmin(pathId($match[1])));
        }
        if ($route === '/api/student/dashboard') {
            $student = requireRole($db, 'student', $token);
            jsonResult(200, $db->dashboard((int) $student['id']));
        }
        if ($route === '/api/admin/applications') {
            requireRole($db, 'admin', $token);
            $status = cardText($_GET, 'status', '状态', 32, true);
            if ($status !== '' && !in_array($status, CARD_FILTERS, true)) {
                throw new CardError(400, '无效的申请状态筛选。');
            }
            $query = cardText($_GET, 'q', '搜索关键字', 100, true);
            $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
            $size = filter_var($_GET['size'] ?? 20, FILTER_VALIDATE_INT);
            if ($page === false || !in_array($size, [10, 20, 50], true)) {
                throw new CardError(400, '申请列表页码或每页条数无效。');
            }
            jsonResult(200, $db->applications($status, $query, $page, $size));
        }
        if (preg_match('#\A/api/(student|admin)/applications/([0-9]{1,19})\z#D', $route, $match)) {
            $user = requireRole($db, $match[1], $token);
            $id = pathId($match[2]);
            jsonResult(200, ['application' => $db->application($id, $user['role'] === 'student' ? (int) $user['id'] : null)]);
        }
    } else {
        if (in_array($route, ['/api/support', '/api/support/transfer'], true)) {
            $visitor = supportVisitor();
            if ($visitor === null) {
                throw new CardError(400, '请启用浏览器 Cookie，再刷新客服页面。');
            }
            $transfer = $route === '/api/support/transfer';
            onlyKeys($input, ...($transfer ? [] : ['body', 'allow_ai']));
            $message = $transfer ? null : cardText($input, 'body', '消息', 1000, false, true);
            $db->limitAction($transfer ? 'transfer' : 'support', $remote, $visitor);
            $db->sendSupportMessage($visitor, $remote, $message, ($input['allow_ai'] ?? false) === true);
            jsonResult(201, $db->supportForVisitor($visitor));
        }
        if (preg_match('#\A/api/admin/support/([0-9]{1,19})\z#D', $route, $match)) {
            $admin = requireRole($db, 'admin', $token);
            $id = pathId($match[1]);
            onlyKeys($input, 'body');
            $db->replyToSupport($id, (int) $admin['id'], cardText($input, 'body', '回复内容', 1000, false, true));
            jsonResult(201, $db->supportForAdmin($id));
        }
        if ($route === '/api/register') {
            onlyKeys($input, 'class_name', 'name', 'student_no', 'password', 'registration_code');
            if ($db->getUser($token) !== null) {
                throw new CardError(409, '请先退出当前账号，再注册新账号。');
            }
            [$studentNo, $name, $className] = registrationProfile($input);
            $password = newPassword($input);
            $code = strtoupper(cardText($input, 'registration_code', '注册码', 16, true));
            $db->limitAction('register', $remote);
            $db->registerStudent($studentNo, $name, $className, $password, $code);
            [$user, $freshToken] = $db->login($studentNo, $password, 'student', $token);
            sendSessionCookie($freshToken);
            jsonResult(201, ['user' => $user]);
        }
        if ($route === '/api/apply') {
            $student = requireRole($db, 'student', $token);
            onlyKeys($input, 'class_name', 'name', 'student_no', 'description');
            $description = cardText($input, 'description', '补办理由', 500, false, true);
            $db->limitAction('apply', $remote, (string) $student['id']);
            $application = $db->submit($student, 'other', '', $description);
            jsonResult(201, ['application' => $application, 'number' => $application['number']]);
        }
        if ($route === '/api/progress') {
            $student = requireRole($db, 'student', $token);
            onlyKeys($input, 'student_no');
            $studentNo = cardText($input, 'student_no', '联院学号', 64, true);
            if ($studentNo !== '' && strcasecmp($studentNo, $student['username']) !== 0) {
                throw new CardError(403, '只能查看当前账号的补办进度。');
            }
            jsonResult(200, ['status' => $db->latestStatus((int) $student['id'])]);
        }
        if ($route === '/api/student/claim' || $route === '/api/receipt') {
            $student = requireRole($db, 'student', $token);
            onlyKeys($input, 'code');
            $code = strtolower(cardText($input, 'code', '旧查询码', 32));
            if (!preg_match('/\A[0-9a-f]{32}\z/D', $code)) {
                throw new CardError(400, '请输入旧申请的 32 位查询码。');
            }
            $db->limitAction('claim', $remote, (string) $student['id']);
            jsonResult(200, ['application' => $db->claimLegacyApplication($student, $code)]);
        }
        if ($route === '/api/login') {
            onlyKeys($input, 'username', 'password', 'role');
            $username = cardText($input, 'username', '账号', 64);
            $role = cardEnum($input, 'role', ['student', 'admin'], '请选择有效的登录身份。');
            $password = $input['password'] ?? null;
            if (!is_string($password) || $password === '' || strlen($password) > 1024) {
                throw new CardError(400, '请输入有效的密码。');
            }
            $db->limitAction('login', $remote, $role . ':' . strtolower($username));
            [$user, $freshToken] = $db->login($username, $password, $role, $token);
            sendSessionCookie($freshToken);
            jsonResult(200, ['user' => $user]);
        }
        if ($route === '/api/logout') {
            onlyKeys($input);
            $db->logout($token);
            sendSessionCookie(null);
            jsonResult(200, ['ok' => true]);
        }
        if ($route === '/api/student/applications') {
            $user = requireRole($db, 'student', $token);
            onlyKeys($input, 'reason', 'phone', 'description');
            $reason = cardEnum($input, 'reason', ['lost', 'damaged', 'other'], '请选择有效的补办原因。');
            $phone = cardText($input, 'phone', '联系手机号码', 11);
            if (!preg_match('/\A1[3-9][0-9]{9}\z/D', $phone)) {
                throw new CardError(400, '请输入有效的 11 位手机号码。');
            }
            $description = cardText($input, 'description', '补办说明', 500, true, true);
            $db->limitAction('apply', $remote, (string) $user['id']);
            jsonResult(201, ['application' => $db->submit($user, $reason, $phone, $description)]);
        }
        if ($route === '/api/student/notifications/read') {
            $user = requireRole($db, 'student', $token);
            onlyKeys($input, 'id');
            $id = $input['id'] ?? null;
            if (array_key_exists('id', $input) && (!is_int($id) || $id < 1)) {
                throw new CardError(400, '通知编号必须是有效的正整数。');
            }
            $db->readNotifications((int) $user['id'], $id);
            jsonResult(200, ['ok' => true]);
        }
        if (preg_match('#\A/api/student/applications/([0-9]{1,19})/(withdraw|request-reschedule|feedback)\z#D', $route, $match)) {
            $user = requireRole($db, 'student', $token);
            $id = pathId($match[1]);
            jsonResult(200, ['application' => $db->studentChange($id, (int) $user['id'], $match[2], operationData($match[2], $input))]);
        }
        if ($route === '/api/admin/applications/clear') {
            $admin = requireSuper($db, $token);
            onlyKeys($input, 'confirmation', 'through', 'count', 'password');
            if (($input['confirmation'] ?? null) !== '清空') {
                throw new CardError(400, '请输入「清空」确认操作。');
            }
            $through = $input['through'] ?? null;
            $count = $input['count'] ?? null;
            if (!is_string($through) || !preg_match('/\A[0-9]{1,19}\z/D', $through) || !is_int($count) || $count < 1) {
                throw new CardError(400, '缺少要清空的申请范围，请刷新工作台后重试。');
            }
            $password = $input['password'] ?? null;
            if (!is_string($password) || $password === '' || strlen($password) > 1024) {
                throw new CardError(400, '请输入当前管理员密码。');
            }
            $db->limitAction('clear', $remote, (string) $admin['id']);
            $db->confirmAdminPassword((int) $admin['id'], $password);
            $cleared = $db->clearApplications((int) $admin['id'], pathId($through), $count);
            if ($cleared > 0) {
                error_log(sprintf('Campus card: administrator %d cleared %d applications', $admin['id'], $cleared));
            }
            jsonResult(200, ['cleared' => $cleared]);
        }
        if (preg_match('#\A/api/admin/applications/([0-9]{1,19})/(review|schedule|complete|decline-reschedule|close|respond-feedback)\z#D', $route, $match)) {
            $user = requireRole($db, 'admin', $token);
            $id = pathId($match[1]);
            jsonResult(200, ['application' => $db->change($id, (int) $user['id'], $match[2], operationData($match[2], $input))]);
        }
    }
    throw new CardError(404, '接口不存在。');
} catch (CardError $e) {
    if ($e->retryAfter !== null) {
        header('Retry-After: ' . $e->retryAfter);
    }
    jsonResult($e->status, ['error' => $e->getMessage()]);
} catch (PDOException $e) {
    // Do not return paths, SQL statements or transport diagnostics to the browser.
    if (in_array($e->errorInfo[1] ?? null, [1205, 1213], true)) {
        jsonResult(503, ['error' => '服务繁忙，请稍后重试。']);
    }
    error_log('Campus card: database request failed (' . $e->getCode() . ')');
    jsonResult(500, ['error' => '数据处理失败，请检查数据库服务与连接配置。']);
} catch (Throwable $e) {
    error_log('Campus card: request failed (' . get_class($e) . ')');
    jsonResult(500, ['error' => '服务器处理失败，请稍后重试。']);
}
