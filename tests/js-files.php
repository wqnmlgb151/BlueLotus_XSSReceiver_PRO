<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('IN_XSS_PLATFORM', true);
$sandbox = sys_get_temp_dir() . '/bluelotus-jsfiles-' . bin2hex(random_bytes(8));
foreach (['data', 'template', 'myjs'] as $dir) { mkdir($sandbox . '/' . $dir, 0777, true); }
define('DATA_PATH', $sandbox . '/data');
define('JS_TEMPLATE_PATH', $sandbox . '/template');
define('MY_JS_PATH', $sandbox . '/myjs');
define('ENCRYPT_ENABLE', true);
define('ENCRYPT_TYPE', 'RC4');
define('ENCRYPT_PASS', 'synthetic-js-key');
define('TEMPLATE_VERSION_ENABLE', false);
require dirname(__DIR__) . '/app/autoload.php';

use App\Helper\Crypto;
use App\Helper\JsName;
use App\Service\JsFileService;
use App\Controller\JsTemplateController as Ctrl;

$failed = false;
function verify($ok, $label) {
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}
function rrmdir4(string $dir): void {
    if (!is_dir($dir)) { return; }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $file) { $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname()); }
    rmdir($dir);
}

try {
    foreach (['alpha', '中文 模板'] as $name) {
        verify(JsName::isValid($name), 'valid js name: ' . $name);
    }
    foreach (['../evil', 'a/b', '', 'bad?name', ' trail', 'con', 'prn'] as $name) {
        verify(!JsName::isValid($name), 'invalid js name rejected: ' . $name);
    }
    verify(JsFileService::resolveBase('template') === dirname(__DIR__) . '/template', 'relative path resolves to project root');

    $service = new JsFileService(JS_TEMPLATE_PATH);
    verify($service->saveDesc('alpha', '描述一') && $service->saveContent('alpha', 'alert(1)'), 'service saves js and encrypted desc');
    verify(Crypto::decryptChecked(file_get_contents(JS_TEMPLATE_PATH . '/alpha.desc')) === '描述一', 'desc stored encrypted');
    verify($service->loadContent('alpha') === 'alert(1)' && $service->loadContent('missing') === false, 'service load content');
    verify($service->saveDesc('beta', '描述二') && $service->saveContent('beta', 'alert(2)'), 'service saves second entry');
    $entries = $service->listEntries();
    verify(count($entries) === 2 && $entries[0]['js_name'] === 'beta' && $entries[1]['js_description'] === '描述一', 'service list entries with decrypted descriptions');
    verify($entries[0]['js_uri'] === JS_TEMPLATE_PATH . '/beta.js', 'service preserves absolute js_uri');
    verify($service->deleteEntry('alpha') && !is_file(JS_TEMPLATE_PATH . '/alpha.js') && !is_file(JS_TEMPLATE_PATH . '/alpha.desc'), 'service delete removes current files');
    verify(!$service->deleteEntry('alpha'), 'service delete missing returns false');
    verify($service->clearEntries() && $service->listEntries() === [], 'service clear removes all entries');

    // Controller with versioning disabled keeps legacy behavior and ignores version commands.
    $_POST = ['name' => 'ctrl', 'desc' => '控制器描述', 'content' => '// ctrl'];
    verify(Ctrl::handle('add') === true, 'legacy controller add');
    $_GET = ['name' => 'ctrl'];
    verify(Ctrl::handle('get') === '// ctrl', 'legacy controller get');
    verify(Ctrl::handle('list')[0]['js_description'] === '控制器描述', 'legacy controller list');
    $_POST = ['old_name' => 'ctrl', 'name' => 'renamed', 'desc' => '新描述', 'content' => '// renamed'];
    verify(Ctrl::handle('modify') === true && !is_file(JS_TEMPLATE_PATH . '/ctrl.js') && is_file(JS_TEMPLATE_PATH . '/renamed.js'), 'legacy controller modify/rename');
    $_GET = ['name' => 'renamed'];
    verify(Ctrl::handle('del') === true && !is_file(JS_TEMPLATE_PATH . '/renamed.js'), 'legacy controller del');
    $_POST = ['name' => 'a', 'desc' => 'd', 'content' => 'a'];
    verify(Ctrl::handle('add') === true, 'legacy add before clear');
    verify(Ctrl::handle('clear') === true && $service->listEntries() === [], 'legacy controller clear');
    verify(Ctrl::handle('history') === [] && Ctrl::handle('get_version') === false && Ctrl::handle('restore') === false, 'version commands disabled when flag off');
    $_POST = ['name' => ['array'], 'desc' => 'd', 'content' => 'c'];
    verify(Ctrl::handle('add') === false, 'legacy controller rejects array parameters');
    $_POST = ['name' => '../evil', 'desc' => 'd', 'content' => 'c'];
    verify(Ctrl::handle('add') === false && !file_exists($sandbox . '/evil.js'), 'legacy controller rejects traversal name');
} catch (Throwable $e) {
    verify(false, get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    rrmdir4($sandbox);
}
exit($failed ? 1 : 0);
