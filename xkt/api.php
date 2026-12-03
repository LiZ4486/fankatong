<?php
declare(strict_types=1);

// phpStudy FastCGI entry point. Database and application logic are not in the public root.
ini_set('display_errors', '0');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Shanghai');

const CARD_COOKIE = 'card_session';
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
    if (mb_strlen($value, 'UTF-8') > $max) {
        throw new CardError(400, "$label 不能超过 $max 个字符。");
    }
    return $value;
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
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? '; Secure' : '';
    header('Set-Cookie: ' . CARD_COOKIE . '=' . ($token ?? '') . '; Path=/; HttpOnly; SameSite=Strict; Max-Age=' . ($token === null ? 0 : CARD_TTL) . $secure);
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
    $mysqlConfig = $privateDir . '/mysql.local.php';
    $sqliteOverride = $isTestServer && !$isPublic ? getenv('CARD_DB_PATH', true) : false;
    if ($isPublic && !is_file($mysqlConfig)) {
        throw new CardError(503, '数据库正在配置，请稍后重试。');
    }
    if ($sqliteOverride || !is_file($mysqlConfig)) {
        // Keep SQLite requests from writing while the CLI importer takes its cutover snapshot.
        $migrationLock = fopen($privateDir . '/mysql-cutover.lock', 'c');
        if ($migrationLock === false || !flock($migrationLock, LOCK_SH | LOCK_NB)) {
            throw new CardError(503, '数据库正在切换，请稍后重试。');
        }
        clearstatcache(true, $mysqlConfig);
    }
    $storage = !$sqliteOverride && is_file($mysqlConfig)
        ? require $mysqlConfig
        : ($sqliteOverride ?: $privateDir . '/campus_card.sqlite3');
    $db = new CardDb($storage);
    $demo = $db->initialize(
        !$isPublic && getenv('CARD_NO_DEMO', true) !== '1',
        $isPublic ? null : (getenv('CARD_ADMIN_PASSWORD', true) ?: null)
    );
    if ($isPublic && $demo) {
        throw new CardError(503, '请为云端部署配置独立的生产模式数据库。');
    }
    $token = tokenFromCookie();

    if ($method === 'GET') {
        if ($route === '/api/session') {
            jsonResult(200, ['user' => $db->getUser($token), 'demo' => $demo]);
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
            jsonResult(200, $db->applications($status, $query));
        }
        if (preg_match('#\A/api/(student|admin)/applications/([0-9]{1,19})\z#D', $route, $match)) {
            $user = requireRole($db, $match[1], $token);
            $id = pathId($match[2]);
            jsonResult(200, ['application' => $db->application($id, $user['role'] === 'student' ? (int) $user['id'] : null)]);
        }
    } else {
        if ($route === '/api/apply') {
            onlyKeys($input, 'class_name', 'name', 'student_no', 'description');
            $fields = [
                'class_name' => cardText($input, 'class_name', '班级', 100),
                'name' => cardText($input, 'name', '姓名', 120),
                'student_no' => cardText($input, 'student_no', '联院学号', 64),
                'description' => cardText($input, 'description', '补办理由', 500, false, true),
            ];
            jsonResult(201, $db->submitForm($fields, $db->getUser($token)));
        }
        if ($route === '/api/progress') {
            onlyKeys($input, 'student_no');
            $studentNo = cardText($input, 'student_no', '联院学号', 64);
            jsonResult(200, ['status' => $db->latestStatus($studentNo)]);
        }
        if ($route === '/api/receipt') {
            onlyKeys($input, 'code');
            $code = strtolower(cardText($input, 'code', '查询码', 32));
            if (!preg_match('/\A[0-9a-f]{32}\z/D', $code)) {
                throw new CardError(400, '请输入提交成功后获得的 32 位查询码。');
            }
            if (($db->getUser($token)['role'] ?? null) === 'admin') {
                throw new CardError(409, '请在独立的浏览器窗口查询，或先退出管理后台。');
            }
            try {
                [$user, $freshToken] = $db->login(CardDb::receiptUsername($code), $code, 'student', $token);
            } catch (CardError $error) {
                if ($error->status !== 401) throw $error;
                throw new CardError(401, '查询码无效，请核对后再试。');
            }
            sendSessionCookie($freshToken);
            jsonResult(200, ['user' => $user]);
        }
        if ($route === '/api/login') {
            onlyKeys($input, 'username', 'password', 'role');
            $username = cardText($input, 'username', '账号', 64);
            $role = cardEnum($input, 'role', ['student', 'admin'], '请选择有效的登录身份。');
            $password = $input['password'] ?? null;
            if (!is_string($password) || $password === '' || strlen($password) > 1024) {
                throw new CardError(400, '请输入有效的密码。');
            }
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
            if (str_starts_with($user['username'], 'guest-')) {
                throw new CardError(403, '请通过免注册补办表单提交。');
            }
            onlyKeys($input, 'reason', 'phone', 'description');
            $reason = cardEnum($input, 'reason', ['lost', 'damaged', 'other'], '请选择有效的补办原因。');
            $phone = cardText($input, 'phone', '联系手机号码', 11);
            if (!preg_match('/\A1[3-9][0-9]{9}\z/D', $phone)) {
                throw new CardError(400, '请输入有效的 11 位手机号码。');
            }
            $description = cardText($input, 'description', '补办说明', 500, true, true);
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
        if (preg_match('#\A/api/admin/applications/([0-9]{1,19})/(review|schedule|complete|decline-reschedule|close|respond-feedback)\z#D', $route, $match)) {
            $user = requireRole($db, 'admin', $token);
            $id = pathId($match[1]);
            jsonResult(200, ['application' => $db->change($id, (int) $user['id'], $match[2], operationData($match[2], $input))]);
        }
    }
    throw new CardError(404, '接口不存在。');
} catch (CardError $e) {
    jsonResult($e->status, ['error' => $e->getMessage()]);
} catch (PDOException $e) {
    // Do not return paths, SQL statements or transport diagnostics to the browser.
    if (in_array($e->errorInfo[1] ?? null, [5, 6, 1205, 1213], true)) {
        jsonResult(503, ['error' => '服务繁忙，请稍后重试。']);
    }
    error_log('Campus card: database request failed (' . $e->getCode() . ')');
    jsonResult(500, ['error' => '数据处理失败，请检查数据库服务与连接配置。']);
} catch (Throwable $e) {
    error_log('Campus card: request failed (' . get_class($e) . ')');
    jsonResult(500, ['error' => '服务器处理失败，请稍后重试。']);
}
