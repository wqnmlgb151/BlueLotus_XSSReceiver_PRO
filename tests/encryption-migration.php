<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('IN_XSS_PLATFORM', true);
require dirname(__DIR__) . '/app/autoload.php';

use App\Helper\Crypto;
use App\Service\EncryptionMigrationService as Migration;

$failed = false;
function verify($ok, $label) {
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
function makeSandbox(string $name): array {
    $root = sys_get_temp_dir() . '/bluelotus-migrate-' . $name . '-' . bin2hex(random_bytes(6));
    foreach (['data', 'myjs', 'template'] as $dir) { mkdir($root . '/' . $dir, 0777, true); }
    return [$root, $root . '/data', $root . '/myjs', $root . '/template'];
}
function writeFixtures(string $data, string $myjs, string $template, array $source): string {
    $pass = $source['pass'];
    $enable = $source['enable'];
    $type = $source['type'];
    $enc = fn(string $plain) => Crypto::encryptLegacy($plain, $enable, $pass, $type);
    $record1 = json_encode(['request_time' => '1700000200', 'user_IP' => '127.0.0.1', 'get_data' => ['n' => '中文']]);
    $record2 = json_encode(['request_time' => '1700000200-' . str_repeat('a', 32), 'user_IP' => '127.0.0.1', 'post_data' => ['x' => '1']]);
    file_put_contents($data . '/1700000200.php', '<?php exit();?>' . $enc($record1));
    file_put_contents($data . '/1700000200-' . str_repeat('a', 32) . '.php', '<?php exit();?>' . $enc($record2));
    file_put_contents($data . '/forbiddenIPList.dat', $enc(json_encode(['127.0.0.1' => 2])));
    file_put_contents($myjs . '/a.js', 'alert(1)');
    file_put_contents($myjs . '/a.desc', $enc('我的描述'));
    file_put_contents($template . '/中文.js', 'console.log(1)');
    file_put_contents($template . '/中文.desc', $enc('模板描述'));
    return $record1;
}
function hashTree(array $dirs): array {
    $hashes = [];
    foreach ($dirs as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->isFile()) {
                $hashes[str_replace('\\', '/', $file->getPathname())] = hash_file('sha256', $file->getPathname());
            }
        }
        ksort($hashes);
    }
    return $hashes;
}
function rrmdir(string $dir): void {
    if (!is_dir($dir)) { return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($dir);
}

try {
    if (!Crypto::v2Available()) { throw new RuntimeException('AES-256-GCM unavailable'); }
    $sources = [
        'unencrypted' => ['enable' => false, 'pass' => 'unused', 'type' => 'RC4'],
        'rc4' => ['enable' => true, 'pass' => 'old-pass-rc4', 'type' => 'RC4'],
        'aes' => ['enable' => true, 'pass' => 'old-pass-aes', 'type' => 'AES'],
    ];
    foreach ($sources as $name => $source) {
        [$root, $data, $myjs, $template] = makeSandbox($name);
        try {
            $record1 = writeFixtures($data, $myjs, $template, $source);
            $before = hashTree([$root]);
            $targetPass = $name === 'aes' ? 'new-pass-aes' : $source['pass'];
            $service = new Migration($data, $myjs, $template, $source, $targetPass);
            $items = $service->scan();
            $summary = Migration::summarize($items);
            verify($summary['total'] === 5 && $summary['pending'] === 5 && $summary['invalid'] === 0, $name . ': scan finds 5 pending');
            verify(hashTree([$root]) === $before, $name . ': dry-run/scan leaves files unchanged');

            $backup = $root . '/_backup';
            $manifest = $service->backup($items, $backup);
            verify(count($manifest['entries']) === 5, $name . ': backup manifest covers 5 files');
            verify(is_file($backup . '/manifest.json'), $name . ': backup manifest written');

            $result = $service->migrate($items);
            verify($result['migrated'] === 5 && $result['skipped'] === 0 && count($result['failed']) === 0, $name . ': migrate all 5 files');
            $recordFile = file_get_contents($data . '/1700000200.php');
            verify(strncmp($recordFile, '<?php exit();?>BLS2:', 20) === 0, $name . ': record has prefix and v2 envelope');
            $plain = Crypto::decryptV2(substr($recordFile, 15), $targetPass);
            verify($plain === $record1, $name . ': migrated record decrypts with target pass');
            $desc = Crypto::decryptV2(file_get_contents($template . '/中文.desc'), $targetPass);
            verify($desc === '模板描述', $name . ': migrated template description decrypts');
            if ($targetPass !== $source['pass']) {
                verify(Crypto::decryptV2(substr($recordFile, 15), $source['pass']) === null, $name . ': old pass fails after pass change');
            }
            foreach (['data/1700000200.php', 'data/1700000200-' . str_repeat('a', 32) . '.php', 'data/forbiddenIPList.dat', 'myjs/a.desc', 'template/中文.desc'] as $rel) {
                $raw = file_get_contents($root . '/' . $rel);
                if (substr($rel, -4) === '.php') { $raw = substr($raw, 15); }
                verify(strncmp($raw, Crypto::V2_PREFIX, 5) === 0, $name . ': v2 envelope in ' . $rel);
            }

            // After a passphrase change the site config is expected to use the new passphrase.
            $checkSource = $source;
            if ($targetPass !== $source['pass']) { $checkSource['pass'] = $targetPass; }
            $checkService = new Migration($data, $myjs, $template, $checkSource, $targetPass);
            $items2 = $checkService->scan();
            $summary2 = Migration::summarize($items2);
            verify($summary2['already_v2'] === 5 && $summary2['pending'] === 0, $name . ': rescan reports already_v2');
            $again = $checkService->migrate($items2);
            verify($again['skipped'] === 5 && $again['migrated'] === 0, $name . ': rerun is idempotent');

            $restored = $checkService->restore($backup);
            verify($restored['restored'] === 5 && count($restored['failed']) === 0, $name . ': restore all 5 files');
            $after = hashTree([$root . '/data', $root . '/myjs', $root . '/template']);
            verify($after === $before, $name . ': restored files match original hashes');
            if ($after !== $before) {
                foreach ($before as $path => $hash) {
                    if (!isset($after[$path]) || $after[$path] !== $hash) { echo "  DIFF {$path}\n"; }
                }
            }
        } finally {
            rrmdir($root);
        }
    }

    [$root, $data, $myjs, $template] = makeSandbox('invalid');
    try {
        $source = ['enable' => true, 'pass' => 'old-pass', 'type' => 'RC4'];
        writeFixtures($data, $myjs, $template, $source);
        file_put_contents($data . '/1700000300.php', '<?php exit();?>' . Crypto::encryptLegacy('not-json', true, 'old-pass', 'RC4'));
        $invalidHash = hash_file('sha256', $data . '/1700000300.php');
        $service = new Migration($data, $myjs, $template, $source, 'old-pass');
        $items = $service->scan();
        $summary = Migration::summarize($items);
        verify($summary['pending'] === 5 && $summary['invalid'] === 1, 'invalid fixture detected without touching valid items');
        $result = $service->migrate($items);
        verify($result['migrated'] === 5 && count($result['failed']) === 1, 'migrate skips invalid and reports failure');
        verify(hash_file('sha256', $data . '/1700000300.php') === $invalidHash, 'invalid record left untouched');
    } finally {
        rrmdir($root);
    }

    // Existing v2 passphrase rotation is re-encrypted when --new-pass is supplied.
    [$root, $data, $myjs, $template] = makeSandbox('rotate');
    try {
        $old = 'old-pass-rotate';
        file_put_contents($data . '/1700000400.php', '<?php exit();?>' . Crypto::encryptV2(json_encode(['request_time' => '1700000400']), $old));
        $service = new Migration($data, $myjs, $template, ['enable' => true, 'pass' => $old, 'type' => 'RC4'], 'new-pass-rotate');
        $summary = Migration::summarize($service->scan());
        verify($summary['pending'] === 1 && $summary['already_v2'] === 0, 'v2 rotation marks pending');
        $result = $service->migrate($service->scan());
        verify($result['migrated'] === 1, 'v2 rotation migrated');
        if ($result['migrated'] !== 1) { var_dump($result); }
        $raw = substr(file_get_contents($data . '/1700000400.php'), 15);
        verify(Crypto::decryptV2($raw, 'new-pass-rotate') !== null, 'v2 decrypts with rotated pass');
        verify(Crypto::decryptV2($raw, $old) === null, 'v2 old pass rejected after rotation');
        $rotatedService = new Migration($data, $myjs, $template, ['enable' => true, 'pass' => 'new-pass-rotate', 'type' => 'RC4'], 'new-pass-rotate');
        $rotatedSummary = Migration::summarize($rotatedService->scan());
        verify($rotatedSummary['already_v2'] === 1, 'rotation result rescan is already_v2');
    } finally {
        rrmdir($root);
    }

    // Template version snapshot descriptions live under data/template-versions and must migrate too.
    [$root, $data, $myjs, $template] = makeSandbox('tplversion');
    try {
        $source = ['enable' => true, 'pass' => 'old-pass-version', 'type' => 'RC4'];
        $versionDir = $data . '/template-versions/template/' . hash('sha256', "template\0alpha");
        mkdir($versionDir, 0777, true);
        $snapshot = $versionDir . '/v-20260101-120000-abcdef12.desc';
        file_put_contents($snapshot, Crypto::encryptLegacy('版本描述', true, $source['pass'], $source['type']));
        $service = new Migration($data, $myjs, $template, $source, $source['pass']);
        $summary = Migration::summarize($service->scan());
        verify($summary['total'] === 1 && $summary['pending'] === 1, 'version snapshot description scanned');
        $backup = $root . '/_backup';
        $service->backup($service->scan(), $backup);
        $result = $service->migrate($service->scan());
        verify($result['migrated'] === 1 && $result['skipped'] === 0 && count($result['failed']) === 0, 'version snapshot description migrated');
        verify(Crypto::decryptV2(file_get_contents($snapshot), $source['pass']) === '版本描述', 'version snapshot description decrypts after migration');
        $restored = $service->restore($backup);
        verify($restored['restored'] === 1 && Crypto::decryptLegacy(file_get_contents($snapshot), true, $source['pass'], $source['type']) === '版本描述', 'version snapshot description restored');
    } finally {
        rrmdir($root);
    }
} catch (Throwable $e) {
    verify(false, get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
}
exit($failed ? 1 : 0);
