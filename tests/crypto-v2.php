<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('IN_XSS_PLATFORM', true);
$sandbox = sys_get_temp_dir() . '/bluelotus-cryptov2-' . bin2hex(random_bytes(8));
mkdir($sandbox);
define('DATA_PATH', $sandbox);
define('IPDATA_PATH', $sandbox . '/missing.dat');
define('ENCRYPT_ENABLE', true);
define('ENCRYPT_TYPE', 'RC4');
define('ENCRYPT_PASS', 'synthetic-v2-key');
define('ENCRYPT_V2_ENABLE', true);
require dirname(__DIR__) . '/app/autoload.php';

use App\Helper\Crypto;
use App\Storage\FileStorage;

$failed = false;
function verify($ok, $label) {
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}

try {
    if (!Crypto::v2Available()) { throw new RuntimeException('AES-256-GCM unavailable in test environment'); }
    $pass = 'synthetic-v2-key';
    foreach (['', '中文 payload', str_repeat('a', 4096), "binary\x00\xFFdata"] as $plain) {
        $cipher = Crypto::encryptV2($plain, $pass);
        verify(is_string($cipher) && strncmp($cipher, Crypto::V2_PREFIX, 5) === 0, 'v2 prefix produced');
        verify(Crypto::decryptV2($cipher, $pass) === $plain, 'v2 roundtrip: ' . strlen($plain) . ' bytes');
        verify(Crypto::decryptV2($cipher, 'wrong-key') === null, 'v2 wrong key rejected');
    }
    $cipher = Crypto::encryptV2('tamper target payload', $pass);
    $raw = base64_decode(substr($cipher, 5), true);
    foreach ([0 => 'salt', 16 => 'nonce', 28 => 'tag', 44 => 'ciphertext'] as $offset => $label) {
        $copy = $raw;
        $copy[$offset] = chr(ord($copy[$offset]) ^ 0x01);
        verify(Crypto::decryptV2(Crypto::V2_PREFIX . base64_encode($copy), $pass) === null, 'tamper rejected: ' . $label);
    }
    foreach (['BLS2:', 'BLS2:!!!', 'BLS2:' . base64_encode('short'), 'not-v2'] as $bad) {
        verify(Crypto::decryptV2($bad, $pass) === null, 'malformed v2 rejected: ' . $bad);
    }

    foreach ([
        ['disabled', false, 'RC4'],
        ['rc4', true, 'RC4'],
        ['aes', true, 'AES'],
    ] as [$label, $enable, $type]) {
        $plain = 'legacy ' . $label . ' 中文';
        $legacy = Crypto::encryptLegacy($plain, $enable, $pass, $type);
        verify(Crypto::decryptLegacy($legacy, $enable, $pass, $type) === $plain, 'legacy roundtrip: ' . $label);
        if ($enable) {
            verify(Crypto::decryptLegacy($legacy, $enable, 'wrong', $type) !== $plain, 'legacy wrong key differs: ' . $label);
        }
    }
    $legacyFixture = 'Tf3jatHR0dFcc6a5ha7WMJeCsRaV8EMAnQsO03NGt20b';
    verify(Crypto::decryptLegacy($legacyFixture, true, 'synthetic-test-key', 'AES') === 'legacy AES fixture 中文', 'legacy AES fixture retained');

    $runtimeCipher = Crypto::encrypt('runtime configured 中文');
    verify(strncmp($runtimeCipher, Crypto::V2_PREFIX, 5) === 0, 'runtime encrypt writes v2 when enabled');
    verify(Crypto::decrypt($runtimeCipher) === 'runtime configured 中文', 'runtime decrypt reads v2');

    $storage = new FileStorage(DATA_PATH, IPDATA_PATH);
    $record = ['request_time' => '1700000100', 'user_IP' => '127.0.0.1', 'get_data' => ['q' => 'v2']];
    verify($storage->save($record, '1700000100'), 'v2 record saved');
    $content = file_get_contents(DATA_PATH . '/1700000100.php');
    verify(strncmp($content, '<?php exit();?>BLS2:', 20) === 0, 'record file stores v2 envelope');
    verify($storage->load('1700000100')['get_data']['q'] === 'v2', 'v2 record loaded');

    $legacyRecord = ['request_time' => '1700000101', 'user_IP' => '127.0.0.1', 'get_data' => ['q' => 'legacy']];
    $legacyPayload = Crypto::encryptLegacy(json_encode($legacyRecord), true, ENCRYPT_PASS, ENCRYPT_TYPE);
    file_put_contents(DATA_PATH . '/1700000101.php', '<?php exit();?>' . $legacyPayload);
    verify($storage->load('1700000101')['get_data']['q'] === 'legacy', 'legacy record read in v2 mode');

    // Flip a tag byte explicitly to ensure authentication failure.
    $rawV2 = base64_decode(substr($content, 20), true);
    $rawV2[28] = chr(ord($rawV2[28]) ^ 0x01);
    file_put_contents(DATA_PATH . '/1700000102.php', '<?php exit();?>' . Crypto::V2_PREFIX . base64_encode($rawV2));
    verify($storage->load('1700000102') === null, 'tampered v2 record rejected');
    verify(count($storage->listAll()) === 2, 'mixed list ignores tampered record');
} catch (Throwable $e) {
    verify(false, get_class($e) . ': ' . $e->getMessage());
} finally {
    foreach (glob($sandbox . '/*') as $file) { if (is_file($file)) { unlink($file); } }
    rmdir($sandbox);
}
exit($failed ? 1 : 0);
