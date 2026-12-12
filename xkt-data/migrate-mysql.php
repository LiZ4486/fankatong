<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/db.php';

$activeConfig = __DIR__ . '/mysql.local.php';
$stagedConfig = __DIR__ . '/mysql.next.php';
$tables = ['settings', 'users', 'sessions', 'applications', 'application_events',
    'notifications', 'reschedule_requests', 'application_feedback', 'support_conversations', 'support_messages'];
$mysqlTables = [...$tables, 'security_rate_limits', 'student_roster', 'password_resets', 'admin_operation_logs', 'announcements'];
$binaryColumns = ['password_salt', 'password_hash', 'token_hash'];

function quoteIdentifier(string $name): string
{
    if (!preg_match('/\A[a-z_]+\z/iD', $name)) {
        throw new RuntimeException('数据库列名不符合预期。');
    }
    return '`' . $name . '`';
}

function rowValues(array $row): array
{
    return array_map(static fn (mixed $value): ?string => $value === null ? null : (string) $value, $row);
}

$stage = '检查切换配置';
$exit = 0;
$mysql = null;
$lock = null;
try {
    $lock = fopen(__DIR__ . '/mysql-cutover.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('无法获取切换锁。');
    }
    clearstatcache(true, $activeConfig);
    if (is_file($activeConfig) || !is_file($stagedConfig)) {
        throw new RuntimeException('需要私有目录中的 mysql.next.php，并且目标配置尚未启用。');
    }
    $config = require $stagedConfig;
    $stage = '检查 MySQL 目标库';
    $mysql = CardDb::connectMysql($config);
    if (array_diff($mysql->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), $mysqlTables)) {
        throw new RuntimeException('目标库含有其他数据表，已停止切换。');
    }

    $stage = '备份 SQLite';
    $source = $argv[1] ?? __DIR__ . '/campus_card.sqlite3';
    if (!is_file($source)) {
        throw new RuntimeException('找不到 SQLite 数据文件。');
    }
    $backupDir = __DIR__ . '/backups';
    if (!is_dir($backupDir) && !mkdir($backupDir)) {
        throw new RuntimeException('无法建立备份目录。');
    }
    $snapshot = $backupDir . '/pre-mysql-' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.sqlite3';
    $from = new SQLite3($source, SQLITE3_OPEN_READONLY);
    $from->enableExceptions(true);
    $from->busyTimeout(8000);
    $to = new SQLite3($snapshot, SQLITE3_OPEN_CREATE | SQLITE3_OPEN_READWRITE);
    try {
        if (!$from->backup($to)) {
            throw new RuntimeException('SQLite 备份失败。');
        }
    } finally {
        $to->close();
        $from->close();
    }
    $sqlite = new PDO('sqlite:' . $snapshot, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $version = (int) $sqlite->query('PRAGMA user_version')->fetchColumn();
    if (!in_array($version, [2, 3, 4, 5], true)
        || $sqlite->query('PRAGMA integrity_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']
        || $sqlite->query('PRAGMA foreign_key_check')->fetch() !== false) {
        throw new RuntimeException('SQLite 快照不是完整的 v2 至 v5 结构。');
    }

    if ($version < 5) {
        $stage = '升级 SQLite 迁移快照';
        $sqlite->exec('PRAGMA foreign_keys = OFF');
        $sqlite->beginTransaction();
        try {
            for ($upgrade = $version + 1; $upgrade <= 5; ++$upgrade) {
                $sql = file_get_contents(__DIR__ . "/upgrade-v$upgrade.sql");
                if ($sql === false || trim($sql) === '') {
                    throw new RuntimeException('无法读取旧数据库的升级脚本。');
                }
                $sqlite->exec($sql);
            }
            if ($sqlite->query('PRAGMA foreign_key_check')->fetch() !== false
                || $sqlite->query('PRAGMA quick_check')->fetchAll(PDO::FETCH_COLUMN) !== ['ok']) {
                throw new RuntimeException('升级后的 SQLite 快照校验未通过。');
            }
            $sqlite->exec('PRAGMA user_version = 5');
            $sqlite->commit();
        } catch (Throwable $error) {
            $sqlite->rollBack();
            throw $error;
        } finally {
            $sqlite->exec('PRAGMA foreign_keys = ON');
        }
    }

    $stage = '创建 MySQL 数据表';
    $schema = file_get_contents(__DIR__ . '/schema.mysql.sql');
    if ($schema === false || trim($schema) === '') {
        throw new RuntimeException('缺少 MySQL 建库脚本。');
    }
    foreach (array_filter(array_map('trim', explode(';', $schema))) as $ddl) {
        $mysql->exec($ddl);
    }
    $engines = $mysql->query('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
    if (count($engines) !== count($mysqlTables) || array_unique($engines) !== ['InnoDB']) {
        throw new RuntimeException('目标库表结构或存储引擎不符合预期。');
    }

    $mysql->beginTransaction();
    $alreadyImported = false;
    foreach ($tables as $table) {
        $alreadyImported = $alreadyImported || (int) $mysql->query('SELECT COUNT(*) FROM ' . quoteIdentifier($table))->fetchColumn() > 0;
    }
    $counts = [];
    foreach ($tables as $table) {
        $stage = '迁移与校验 ' . $table;
        $quotedTable = quoteIdentifier($table);
        $columns = $sqlite->query('PRAGMA table_info(' . $quotedTable . ')')->fetchAll(PDO::FETCH_COLUMN, 1);
        $mysqlColumns = [];
        foreach ($mysql->query('SHOW COLUMNS FROM ' . $quotedTable) as $column) {
            if (!str_contains($column['Extra'], 'GENERATED')) {
                $mysqlColumns[] = $column['Field'];
            }
        }
        if ($columns === [] || $columns !== $mysqlColumns) {
            throw new RuntimeException('源表和目标表字段不一致。');
        }
        $fields = implode(', ', array_map('quoteIdentifier', $columns));
        $select = 'SELECT ' . $fields . ' FROM ' . $quotedTable . ' ORDER BY ' . quoteIdentifier($columns[0]);
        if (!$alreadyImported) {
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $insert = $mysql->prepare('INSERT INTO ' . $quotedTable . ' (' . $fields . ') VALUES (' . $placeholders . ')');
            foreach ($sqlite->query($select, PDO::FETCH_NUM) as $row) {
                foreach ($row as $index => $value) {
                    $type = match (true) {
                        $value === null => PDO::PARAM_NULL,
                        in_array($columns[$index], $binaryColumns, true) => PDO::PARAM_LOB,
                        is_int($value) => PDO::PARAM_INT,
                        default => PDO::PARAM_STR,
                    };
                    $insert->bindValue($index + 1, $value, $type);
                }
                $insert->execute();
            }
        }
        $sourceRows = $sqlite->query($select, PDO::FETCH_NUM);
        $targetRows = $mysql->query($select, PDO::FETCH_NUM);
        $count = 0;
        foreach ($sourceRows as $row) {
            $targetRow = $targetRows->fetch();
            if ($targetRow === false || rowValues($row) !== rowValues($targetRow)) {
                throw new RuntimeException('目标库数据与 SQLite 快照不一致。');
            }
            ++$count;
        }
        if ($targetRows->fetch() !== false) {
            throw new RuntimeException('目标库存在额外数据。');
        }
        $counts[$table] = $count;
    }
    $mysql->commit();
    $stage = '验证 MySQL 应用查询';
    $app = new CardDb($config);
    $app->initialize();
    $app->applications('', '');
    $stage = '启用 MySQL 配置';
    if (!rename($stagedConfig, $activeConfig)) {
        throw new RuntimeException('数据已校验，配置文件切换失败。');
    }
    echo 'MySQL ', $mysql->getAttribute(PDO::ATTR_SERVER_VERSION), PHP_EOL;
    foreach ($counts as $table => $count) {
        echo $table, ': ', $count, PHP_EOL;
    }
    echo 'SQLite backup: ', $snapshot, PHP_EOL;
} catch (Throwable $error) {
    if ($mysql !== null && $mysql->inTransaction()) {
        $mysql->rollBack();
    }
    $detail = $error instanceof PDOException
        ? 'SQLSTATE ' . $error->getCode() . ' / ' . ($error->errorInfo[1] ?? '')
        : $error->getMessage();
    fwrite(STDERR, $stage . '失败。' . $detail . PHP_EOL);
    $exit = 1;
} finally {
    if (is_resource($lock)) {
        fclose($lock);
    }
}
exit($exit);
