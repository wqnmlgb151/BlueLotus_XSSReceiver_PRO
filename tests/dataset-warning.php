<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('IN_XSS_PLATFORM', true);
$sandbox = sys_get_temp_dir() . '/bluelotus-dataset-' . bin2hex(random_bytes(8));
mkdir($sandbox, 0777, true);
define('DATA_PATH', $sandbox);
define('IPDATA_PATH', $sandbox . '/missing.dat');
define('ENCRYPT_ENABLE', false);
define('UNIQUE_RECORD_ID_ENABLE', true);
define('LARGE_DATASET_WARN', 2);
require dirname(__DIR__) . '/app/autoload.php';

$failed = false;
function verify($ok, $label) {
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
try {
    verify(\App\Config\AppConfig::largeDatasetWarn() === 2, 'configured dataset warning threshold');
    $service = new \App\Service\XssRecordService();
    verify($service->saveRecord(['request_time' => '1700000500', 'user_IP' => '127.0.0.1', 'get_data' => ['a' => '1']]), 'save first record');
    $stats = $service->getStats();
    verify($stats['total'] === 1 && $stats['large_dataset'] === false && $stats['dataset_warning'] === '', 'below threshold has no warning');
    verify($service->saveRecord(['request_time' => '1700000501', 'user_IP' => '127.0.0.1', 'get_data' => ['a' => '2']]), 'save second record');
    $stats = $service->getStats();
    verify($stats['total'] === 2 && $stats['large_dataset'] === true && strpos($stats['dataset_warning'], '2') !== false, 'at threshold returns warning');
} catch (Throwable $e) {
    verify(false, get_class($e) . ': ' . $e->getMessage());
} finally {
    foreach (glob($sandbox . '/*') as $file) { if (is_file($file)) { unlink($file); } }
    rmdir($sandbox);
}
exit($failed ? 1 : 0);
