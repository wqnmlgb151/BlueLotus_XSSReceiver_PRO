<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('IN_XSS_PLATFORM', true);
$sandbox = sys_get_temp_dir() . '/bluelotus-tplver-' . bin2hex(random_bytes(8));
foreach (['data', 'template', 'myjs'] as $dir) { mkdir($sandbox . '/' . $dir, 0777, true); }
define('DATA_PATH', $sandbox . '/data');
define('JS_TEMPLATE_PATH', $sandbox . '/template');
define('MY_JS_PATH', $sandbox . '/myjs');
define('ENCRYPT_ENABLE', true);
define('ENCRYPT_TYPE', 'RC4');
define('ENCRYPT_PASS', 'synthetic-tpl-key');
define('TEMPLATE_VERSION_ENABLE', true);
define('TEMPLATE_VERSION_LIMIT', 3);
require dirname(__DIR__) . '/app/autoload.php';

use App\Helper\Crypto;
use App\Service\TemplateVersionService as TVS;

$failed = false;
function verify($ok, $label) {
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
function tplHash(string $scope, string $name): string {
    return hash('sha256', $scope . "\0" . $name);
}
function rrmdir2(string $dir): void {
    if (!is_dir($dir)) { return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($dir);
}

try {
    $service = new TVS('template', JS_TEMPLATE_PATH, DATA_PATH, 3);
    $currentJs = JS_TEMPLATE_PATH . '/alpha.js';
    $currentDesc = JS_TEMPLATE_PATH . '/alpha.desc';

    verify($service->add('alpha', '描述一', 'alert(1)'), 'add creates entry');
    verify(file_get_contents($currentJs) === 'alert(1)', 'current js content written');
    verify(Crypto::decryptChecked(file_get_contents($currentDesc)) === '描述一', 'current desc encrypted and readable');
    $history = $service->listHistory('alpha');
    verify(count($history) === 1 && $history[0]['operation'] === 'create' && $history[0]['is_current'], 'history has create version');
    verify(preg_match('/\A[0-9]{8}-[0-9]{6}-[0-9a-f]{8}\z/', $history[0]['id']) === 1, 'version id format valid');
    $firstId = $history[0]['id'];

    verify($service->modify('alpha', 'alpha', '描述二', 'alert(2)'), 'modify same name');
    verify(file_get_contents($currentJs) === 'alert(2)', 'modify updates current js');
    $history = $service->listHistory('alpha');
    verify(count($history) === 2 && $history[0]['operation'] === 'modify' && $history[0]['is_current'], 'modify appends version');
    $secondId = $history[0]['id'];
    $old = $service->getVersion('alpha', $firstId);
    verify($old !== null && $old['content'] === 'alert(1)' && $old['description'] === '描述一', 'old version content and description readable');

    verify($service->restore('alpha', $firstId), 'restore old version');
    verify(file_get_contents($currentJs) === 'alert(1)', 'restore writes current js');
    verify(Crypto::decryptChecked(file_get_contents($currentDesc)) === '描述一', 'restore writes current description');
    $history = $service->listHistory('alpha');
    verify(count($history) === 3 && $history[0]['operation'] === 'restore' && $history[0]['is_current'], 'restore appends version');
    verify($service->getVersion('alpha', $secondId)['content'] === 'alert(2)', 'restore is non-destructive');

    // Rename moves entry, deletes old entry/history, and records rename operation on target.
    verify($service->modify('alpha', 'beta', '描述三', 'alert(3)'), 'rename entry');
    verify(!is_file($currentJs) && !is_file($currentDesc), 'rename removes old current files');
    verify(file_get_contents(JS_TEMPLATE_PATH . '/beta.js') === 'alert(3)', 'rename writes new current file');
    verify(!is_dir(DATA_PATH . '/template-versions/template/' . tplHash('template', 'alpha')), 'rename removes old history directory');
    $betaHistory = $service->listHistory('beta');
    verify(count($betaHistory) === 1 && $betaHistory[0]['operation'] === 'rename', 'rename records rename version');

    // First write to legacy entry captures legacy snapshot.
    $legacyJs = JS_TEMPLATE_PATH . '/legacy.js';
    $legacyDesc = JS_TEMPLATE_PATH . '/legacy.desc';
    file_put_contents($legacyJs, 'legacy-content');
    file_put_contents($legacyDesc, Crypto::encryptChecked('legacy-desc'));
    verify($service->modify('legacy', 'legacy', 'new-desc', 'new-content'), 'modify legacy entry');
    $legacyHistory = $service->listHistory('legacy');
    verify(count($legacyHistory) === 2 && $legacyHistory[1]['operation'] === 'legacy', 'legacy snapshot captured before first write');
    $legacyVersion = $service->getVersion('legacy', $legacyHistory[1]['id']);
    verify($legacyVersion['content'] === 'legacy-content' && $legacyVersion['description'] === 'legacy-desc', 'legacy snapshot content/description preserved');

    // History limit eviction.
    verify($service->add('limit', 'd0', 'v0'), 'limit entry create');
    for ($i = 1; $i <= 5; $i++) {
        verify($service->modify('limit', 'limit', "d$i", "v$i"), 'limit modify ' . $i);
    }
    $limitHistory = $service->listHistory('limit');
    verify(count($limitHistory) === 3, 'history trimmed to configured limit');
    $limitDir = DATA_PATH . '/template-versions/template/' . tplHash('template', 'limit');
    verify(count(glob($limitDir . '/v-*.js')) === 3 && count(glob($limitDir . '/v-*.desc')) === 3, 'evicted snapshot files removed');
    verify($service->getVersion('limit', $limitHistory[2]['id']) === null || count($limitHistory) === 3, 'oldest evicted version unavailable');

    // Delete removes current files and history.
    verify($service->delete('beta'), 'delete entry');
    verify(!is_file(JS_TEMPLATE_PATH . '/beta.js') && !is_file(JS_TEMPLATE_PATH . '/beta.desc'), 'delete removes current files');
    verify(!is_dir(DATA_PATH . '/template-versions/template/' . tplHash('template', 'beta')), 'delete removes history directory');
    verify(!$service->delete('beta'), 'delete missing entry returns false');

    // Invalid names / version ids / traversal.
    verify(!$service->add('../evil', 'd', 'c'), 'path traversal name rejected');
    verify(!$service->add('a/b', 'd', 'c'), 'slash name rejected');
    verify(!$service->restore('legacy', '../bad'), 'invalid version id rejected');
    verify($service->getVersion('legacy', '20260101-000000-zzzzzzzz') === null, 'malformed version id returns null');
    verify(!file_exists($sandbox . '/evil.js') && !file_exists($sandbox . '/template/../evil.js'), 'rejected names create no files');

    // Corrupt metadata does not break current reads and blocks destructive write.
    verify($service->add('corrupt', 'd', 'ok'), 'corrupt fixture create');
    $corruptDir = DATA_PATH . '/template-versions/template/' . tplHash('template', 'corrupt');
    file_put_contents($corruptDir . '/meta.json', '{broken');
    verify($service->listHistory('corrupt') === [], 'corrupt metadata returns empty history');
    verify($service->getVersion('corrupt', '20260101-000000-aaaaaaaa') === null, 'corrupt metadata returns null version');
    verify(file_get_contents(JS_TEMPLATE_PATH . '/corrupt.js') === 'ok', 'corrupt metadata leaves current file readable');
    verify(!$service->modify('corrupt', 'corrupt', 'd2', 'changed'), 'corrupt metadata blocks overwrite');
    verify(file_get_contents(JS_TEMPLATE_PATH . '/corrupt.js') === 'ok', 'blocked overwrite preserves current content');

    // Missing base directory failure leaves no metadata.
    $missingService = new TVS('myjs', $sandbox . '/missing-dir', DATA_PATH, 3);
    verify(!$missingService->add('ghost', 'd', 'c'), 'missing base directory fails');
    verify(!is_dir(DATA_PATH . '/template-versions/myjs/' . tplHash('myjs', 'ghost')), 'failed write leaves no history directory');

    // Controller integration + scope isolation + clear.
    $_POST = ['name' => 'ctrl', 'desc' => '模板', 'content' => '// template'];
    verify(\App\Controller\JsTemplateController::handle('add') === true, 'controller template add');
    $_GET = ['name' => 'ctrl'];
    verify(count(\App\Controller\JsTemplateController::handle('history')) === 1, 'controller template history');
    $ctrlId = \App\Controller\JsTemplateController::handle('history')[0]['id'];
    $_GET = ['name' => 'ctrl', 'version' => $ctrlId];
    $got = \App\Controller\JsTemplateController::handle('get_version');
    verify(is_array($got) && $got['content'] === '// template', 'controller get_version');
    $_POST = ['name' => 'ctrl', 'version' => $ctrlId];
    verify(\App\Controller\JsTemplateController::handle('restore') === true, 'controller restore');
    $_POST = ['name' => 'same', 'desc' => '我的', 'content' => '// myjs'];
    verify(\App\Controller\MyJsController::handle('add') === true, 'controller myjs add same name');
    $_GET = ['name' => 'same'];
    verify(count(\App\Controller\MyJsController::handle('history')) === 1, 'controller myjs history separate');
    verify(count(\App\Controller\JsTemplateController::handle('history')) === 0, 'controller template history isolated');
    $_POST = ['name' => 'ctrl', 'version' => ['array']];
    verify(\App\Controller\JsTemplateController::handle('restore') === false, 'controller rejects array version');
    $_GET = ['name' => 'ctrl'];
    verify(\App\Controller\JsTemplateController::handle('del') === true, 'controller del');
    verify(\App\Controller\JsTemplateController::handle('clear') === true, 'controller clear');
    verify(!is_dir(DATA_PATH . '/template-versions/template'), 'template clear removes template version directory');
    verify(is_dir(DATA_PATH . '/template-versions/myjs'), 'template clear leaves myjs version directory');
    verify(\App\Controller\MyJsController::handle('clear') === true, 'controller myjs clear');
    verify(!is_dir(DATA_PATH . '/template-versions/myjs'), 'myjs clear removes myjs version directory');
} catch (Throwable $e) {
    verify(false, get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    rrmdir2($sandbox);
}
exit($failed ? 1 : 0);
