<?php
/*
 * 只读安全自检（CLI only）：
 *   php self-check.php
 *   php self-check.php --json
 * 退出码：0 = 无告警；1 = 存在 WARN；2 = 无法读取配置/用法错误。
 * 不输出密钥、密码哈希或密文实值。
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not Found');
}
define('IN_XSS_PLATFORM', true);
if (!file_exists(__DIR__ . '/config.php')) {
    fwrite(STDERR, "config.php not found\n");
    exit(2);
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/autoload.php';

$json = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--json') {
        $json = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Usage: php self-check.php [--json]\n");
        exit(0);
    } else {
        fwrite(STDERR, "Unknown argument: {$arg}\n");
        exit(2);
    }
}

$items = \App\Helper\SecurityAudit::run();
$warnings = \App\Helper\SecurityAudit::warnings($items);
if ($json) {
    echo json_encode(['ok' => count($warnings) === 0, 'warnings' => count($warnings), 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
} else {
    foreach ($items as $item) {
        echo '[' . strtoupper($item['level']) . '] ' . $item['code'] . ': ' . $item['message'] . "\n";
    }
    echo 'Summary: warnings=' . count($warnings) . "\n";
}
exit(count($warnings) > 0 ? 1 : 0);
