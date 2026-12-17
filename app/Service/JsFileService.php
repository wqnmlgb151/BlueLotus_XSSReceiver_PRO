<?php
namespace App\Service;

use App\Helper\Crypto;
use App\Helper\JsName;

/**
 * JS 模板 / 我的 JS 当前文件的读写服务（未启用版本管理时的路径与旧版行为一致）。
 */
class JsFileService
{
    private string $pathSpec;
    private string $baseDir;

    public function __construct(string $basePath)
    {
        $this->pathSpec = rtrim($basePath, '/\\');
        $this->baseDir = self::resolveBase($basePath);
    }

    public static function resolveBase(string $path): string
    {
        if (strpos($path, '/') === 0 || (PHP_OS_FAMILY === 'Windows' && preg_match('/^[A-Za-z]:[\\\\\\/]/', $path))) {
            return rtrim($path, '/\\');
        }
        return rtrim(dirname(__DIR__, 2) . '/' . $path, '/\\');
    }

    public function listEntries(): array
    {
        $list = [];
        $files = glob($this->baseDir . '/*.js');
        if (!is_array($files)) {
            error_log('XSSReceiver: js directory scan failed');
            return [];
        }
        arsort($files);
        foreach ($files as $file) {
            $item = [];
            $item['js_uri'] = $this->pathSpec . '/' . basename($file);
            $filename = preg_replace('/^.+[\\\\\\/]/', '', $file);
            $filename = substr($filename, 0, strlen($filename) - 3);
            $item['js_name'] = $filename;
            $item['js_name_abbr'] = htmlspecialchars($filename, ENT_QUOTES, 'UTF-8');

            $result = @file_get_contents($this->baseDir . '/' . $filename . '.desc');
            $result = $result ? $result : '';
            $decoded = Crypto::decryptChecked($result);
            $result = $decoded === null ? '解密失败，无法获得描述' : $decoded;
            if ($decoded !== null && json_encode($result) === false) {
                $result = '加密密码不符，无法获得描述';
            }
            $item['js_description'] = $result;
            $item['js_description_abbr'] = htmlspecialchars($result, ENT_QUOTES, 'UTF-8');
            $list[] = $item;
        }
        return $list;
    }

    public function loadContent(string $filename)
    {
        if (!JsName::isValid($filename)) {
            return false;
        }
        $file = $this->baseDir . '/' . $filename . '.js';
        if (!is_file($file)) {
            return false;
        }
        $info = @file_get_contents($file);
        return $info === false ? '' : $info;
    }

    public function saveContent(string $filename, string $content): bool
    {
        if (!JsName::isValid($filename)) {
            return false;
        }
        return @file_put_contents($this->baseDir . '/' . $filename . '.js', $content) !== false;
    }

    public function saveDesc(string $filename, string $desc): bool
    {
        if (!JsName::isValid($filename)) {
            return false;
        }
        $encrypted = Crypto::encryptChecked($desc);
        if ($encrypted === null) {
            error_log('XSSReceiver: js description encryption failed');
            return false;
        }
        return @file_put_contents($this->baseDir . '/' . $filename . '.desc', $encrypted) !== false;
    }

    public function deleteEntry(string $filename): bool
    {
        if (!JsName::isValid($filename)) {
            return false;
        }
        $desc = $this->baseDir . '/' . $filename . '.desc';
        if (is_file($desc)) {
            @unlink($desc);
        }
        $js = $this->baseDir . '/' . $filename . '.js';
        if (!is_file($js)) {
            return false;
        }
        $deleted = @unlink($js);
        if (!$deleted) {
            error_log('XSSReceiver: js delete failed');
        }
        return $deleted;
    }

    public function clearEntries(): bool
    {
        $success = true;
        foreach (['desc', 'js'] as $ext) {
            $files = glob($this->baseDir . '/*.' . $ext);
            if (!is_array($files)) {
                $success = false;
                continue;
            }
            foreach ($files as $file) {
                if (is_file($file) && !@unlink($file)) {
                    $success = false;
                    error_log('XSSReceiver: js clear failed');
                }
            }
        }
        return $success;
    }
}
