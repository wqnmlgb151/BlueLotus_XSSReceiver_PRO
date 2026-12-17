<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('IN_XSS_PLATFORM', true);
require dirname(__DIR__) . '/app/autoload.php';

use App\Helper\SecurityAudit as A;
use App\Helper\PasswordHasher as P;

$failed = false;
function verify($ok, $label) {
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
function codes(array $items, string $level): array {
    $out = [];
    foreach ($items as $item) { if ($item['level'] === $level) { $out[] = $item['code']; } }
    return $out;
}
function rrmdir3(string $dir): void {
    if (!is_dir($dir)) { return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($dir);
}

$root = sys_get_temp_dir() . '/bluelotus-audit-' . bin2hex(random_bytes(8));
mkdir($root, 0777, true);
mkdir($root . '/docroot', 0777, true);
mkdir($root . '/docroot/inside-data', 0777, true);
mkdir($root . '/outside-data', 0777, true);
try {
    $secure = [
        'php_ok' => true,
        'unique_record_id_enable' => true,
        'encrypt_enable' => true,
        'encrypt_v2_enable' => true,
        'encrypt_pass' => 'super-strong-secret-123',
        'v2_available' => true,
        'pass_hash' => P::hash('synthetic-login-pass'),
        'template_version_enable' => true,
        'data_path' => $root . '/outside-data',
        'document_root' => $root . '/docroot',
        'auth_trust_x_forwarded_proto' => false,
        'xff_enable' => false,
        'keep_session' => false,
    ];
    $secureItems = A::run($secure);
    verify(count(A::warnings($secureItems)) === 0, 'secure config has no warnings');
    $passCodes = codes($secureItems, A::LEVEL_PASS);
    foreach (['php_version', 'unique_record_id', 'encryption', 'encrypt_pass', 'admin_password', 'template_version', 'data_location', 'data_htaccess'] as $code) {
        verify(in_array($code, $passCodes, true), 'secure config pass: ' . $code);
    }

    $legacyHash = '2a05218c7aa0a6dbd370985d984627b8';
    $weak = array_merge($secure, [
        'unique_record_id_enable' => false,
        'encrypt_v2_enable' => false,
        'encrypt_pass' => 'bluelotus',
        'pass_hash' => $legacyHash,
        'template_version_enable' => false,
        'data_path' => $root . '/docroot/inside-data',
        'auth_trust_x_forwarded_proto' => true,
        'xff_enable' => true,
        'keep_session' => true,
    ]);
    $weakItems = A::run($weak);
    $warnCodes = codes($weakItems, A::LEVEL_WARN);
    foreach (['unique_record_id', 'encryption', 'encrypt_pass', 'admin_password', 'data_location', 'data_htaccess', 'trusted_proxy'] as $code) {
        verify(in_array($code, $warnCodes, true), 'weak config warns: ' . $code);
    }
    $weakJson = json_encode($weakItems, JSON_UNESCAPED_UNICODE);
    verify(strpos($weakJson, 'bluelotus') === false && strpos($weakJson, $legacyHash) === false && strpos($weakJson, 'super-strong-secret-123') === false, 'audit output never contains password values/hashes');

    // Data directory inside webroot with a deny rule: location warns, htaccess passes.
    file_put_contents($root . '/docroot/inside-data/.htaccess', "Options -Indexes\ndeny from all\n");
    $items = A::run(array_merge($weak, ['auth_trust_x_forwarded_proto' => false]));
    verify(in_array('data_location', codes($items, A::LEVEL_WARN), true), 'inside webroot warns location');
    verify(in_array('data_htaccess', codes($items, A::LEVEL_PASS), true), 'deny htaccess passes when inside webroot');
    $insideItems = A::run($secure);
    verify(in_array('data_location', codes($insideItems, A::LEVEL_PASS), true), 'outside webroot passes location');

    // v2 enabled but environment lacks GCM.
    $items = A::run(array_merge($secure, ['v2_available' => false]));
    verify(in_array('encryption', codes($items, A::LEVEL_WARN), true), 'v2 unavailable warns encryption');

    // Empty/short encryption pass.
    $items = A::run(array_merge($secure, ['encrypt_pass' => 'short']));
    verify(in_array('encrypt_pass', codes($items, A::LEVEL_WARN), true), 'short encrypt pass warns');

    // Path containment and new-install defaults.
    verify(A::isPathInside($root . '/docroot/inside-data', $root . '/docroot'), 'path inside webroot detected');
    verify(!A::isPathInside($root . '/outside-data', $root . '/docroot'), 'path outside webroot detected');
    $sample = file_get_contents(dirname(__DIR__) . '/config-sample.php');
    verify(strpos($sample, "define('UNIQUE_RECORD_ID_ENABLE', true)") !== false
        && strpos($sample, "define('ENCRYPT_V2_ENABLE', true)") !== false
        && strpos($sample, "define('TEMPLATE_VERSION_ENABLE', true)") !== false, 'config-sample secure defaults');
    $installer = file_get_contents(dirname(__DIR__) . '/install.php');
    verify(strpos($installer, 'define("UNIQUE_RECORD_ID_ENABLE", true)') !== false
        && strpos($installer, 'define("ENCRYPT_V2_ENABLE", true)') !== false
        && strpos($installer, 'define("TEMPLATE_VERSION_ENABLE", true)') !== false
        && strpos($installer, 'Crypto::v2Available()') !== false, 'installer uses secure defaults and preflight');
    $admin = file_get_contents(dirname(__DIR__) . '/admin.php');
    verify(strpos($admin, 'securityAuditBanner') !== false && strpos($admin, 'SecurityAudit::run') !== false, 'admin renders audit warnings');
    verify(strpos($admin, 'ZeroClipboard.min.js') === false, 'admin no longer loads ZeroClipboard');
} catch (Throwable $e) {
    verify(false, get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    rrmdir3($root);
}
exit($failed ? 1 : 0);
