<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
require $root . '/xkt-data/db.php';
try {
    $config = require $root . '/xkt-data/mysql.demo.php';
    if ($config['host'] !== '127.0.0.1' || $config['database'] !== 'fankatong_local') {
        throw new RuntimeException('Local demo only');
    }
    $password = bin2hex(random_bytes(12));
    (new CardDb($config))->provisionDemoOwner($password);
    echo "Local account: DemoOwner\nInitial password: $password\n";
    echo "Save this password now. It will only be shown once.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Cannot create DemoOwner. Start the local demo first. Existing accounts cannot be overwritten.\n");
    exit(1);
}
