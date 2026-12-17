<?php
namespace App\Controller;

use App\Config\AppConfig;
use App\Service\TemplateVersionService;

abstract class JsFileController
{
    abstract protected static function path(): string;
    abstract protected static function scope(): string;

    private static function versioningEnabled(): bool
    {
        return AppConfig::templateVersionEnable();
    }

    private static function versionService(): TemplateVersionService
    {
        return new TemplateVersionService(
            static::scope(),
            static::path(),
            AppConfig::dataPath(),
            AppConfig::templateVersionLimit()
        );
    }

    private static function stringValue($value): ?string
    {
        return is_string($value) ? $value : null;
    }

    public static function handle(string $cmd)
    {
        $path = static::path();

        switch ($cmd) {
            case 'list':
                return list_js_name_and_desc($path);

            case 'add':
                if (isset($_POST['name'], $_POST['desc'], $_POST['content'])) {
                    if (self::versioningEnabled()) {
                        $name = self::stringValue($_POST['name']);
                        $desc = self::stringValue($_POST['desc']);
                        $content = self::stringValue($_POST['content']);
                        if ($name === null || $desc === null || $content === null) {
                            return false;
                        }
                        return self::versionService()->add($name, $desc, $content);
                    }
                    return save_js_desc($path, $_POST['desc'], $_POST['name'])
                        && save_js_content($path, $_POST['content'], $_POST['name']);
                }
                return false;

            case 'modify':
                if (isset($_POST['old_name'], $_POST['name'], $_POST['desc'], $_POST['content'])) {
                    if (self::versioningEnabled()) {
                        $oldName = self::stringValue($_POST['old_name']);
                        $name = self::stringValue($_POST['name']);
                        $desc = self::stringValue($_POST['desc']);
                        $content = self::stringValue($_POST['content']);
                        if ($oldName === null || $name === null || $desc === null || $content === null) {
                            return false;
                        }
                        return self::versionService()->modify($oldName, $name, $desc, $content);
                    }
                    $result = true;
                    if ($_POST['old_name'] !== $_POST['name']) {
                        $result = delete_js($path, $_POST['old_name']);
                    }
                    if ($result) {
                        $result = save_js_desc($path, $_POST['desc'], $_POST['name'])
                            && save_js_content($path, $_POST['content'], $_POST['name']);
                    }
                    return $result;
                }
                return false;

            case 'get':
                return isset($_GET['name']) ? load_js_content($path, $_GET['name']) : false;

            case 'del':
                if (self::versioningEnabled()) {
                    $name = isset($_GET['name']) ? self::stringValue($_GET['name']) : null;
                    return $name === null ? false : self::versionService()->delete($name);
                }
                return isset($_GET['name']) ? delete_js($path, $_GET['name']) : false;

            case 'clear':
                if (self::versioningEnabled()) {
                    return self::versionService()->clearAll();
                }
                return clear_js($path);

            case 'history':
                if (!self::versioningEnabled()) {
                    return [];
                }
                $name = isset($_GET['name']) ? self::stringValue($_GET['name']) : null;
                return $name === null ? [] : self::versionService()->listHistory($name);

            case 'get_version':
                if (!self::versioningEnabled()) {
                    return false;
                }
                $name = self::stringValue($_GET['name'] ?? $_POST['name'] ?? null);
                $version = self::stringValue($_GET['version'] ?? $_POST['version'] ?? null);
                if ($name === null || $version === null) {
                    return false;
                }
                return self::versionService()->getVersion($name, $version) ?? false;

            case 'restore':
                if (!self::versioningEnabled()) {
                    return false;
                }
                $name = self::stringValue($_POST['name'] ?? null);
                $version = self::stringValue($_POST['version'] ?? null);
                if ($name === null || $version === null) {
                    return false;
                }
                return self::versionService()->restore($name, $version);

            default:
                return false;
        }
    }
}
