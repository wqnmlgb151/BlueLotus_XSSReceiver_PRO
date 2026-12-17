<?php
namespace App\Helper;

/**
 * 单人 CTF 部署的只读安全自检。任何输出都不得包含密钥、口令哈希实值或密文。
 */
class SecurityAudit
{
    public const LEVEL_PASS = 'pass';
    public const LEVEL_WARN = 'warn';
    public const LEVEL_INFO = 'info';

    /**
     * @param array $override 便于测试显式传入配置（不传则读取运行时常量）
     * @return array<int, array{level:string,code:string,message:string}>
     */
    public static function run(array $override = []): array
    {
        $c = array_merge(self::currentConfig(), $override);
        $items = [];

        if ($c['php_ok']) {
            $items[] = self::item(self::LEVEL_PASS, 'php_version', 'PHP 版本满足 >= 8.0');
        } else {
            $items[] = self::item(self::LEVEL_WARN, 'php_version', 'PHP 版本低于 8.0，不受支持');
        }

        if ($c['unique_record_id_enable']) {
            $items[] = self::item(self::LEVEL_PASS, 'unique_record_id', '唯一记录 ID 已启用，避免同秒记录覆盖');
        } else {
            $items[] = self::item(self::LEVEL_WARN, 'unique_record_id', 'UNIQUE_RECORD_ID_ENABLE 未开启，同秒请求可能覆盖记录');
        }

        if (!$c['encrypt_enable']) {
            $items[] = self::item(self::LEVEL_WARN, 'encryption', 'ENCRYPT_ENABLE=false，采集数据未加密');
        } elseif (!$c['encrypt_v2_enable']) {
            $items[] = self::item(self::LEVEL_WARN, 'encryption', 'ENCRYPT_V2_ENABLE 未开启，新数据仍使用旧格式加密（无完整性认证）');
        } elseif (!$c['v2_available']) {
            $items[] = self::item(self::LEVEL_WARN, 'encryption', '已开启 ENCRYPT_V2_ENABLE 但当前 PHP 不支持 AES-256-GCM，写入将失败');
        } else {
            $items[] = self::item(self::LEVEL_PASS, 'encryption', '认证加密 v2（AES-256-GCM）已启用');
        }

        if ($c['encrypt_enable']) {
            $pass = (string) $c['encrypt_pass'];
            if ($pass === '' || strcasecmp(trim($pass), 'bluelotus') === 0 || strlen($pass) < 8) {
                $items[] = self::item(self::LEVEL_WARN, 'encrypt_pass', 'ENCRYPT_PASS 为空、过短（<8）或仍为默认值，请更换强口令');
            } else {
                $items[] = self::item(self::LEVEL_PASS, 'encrypt_pass', 'ENCRYPT_PASS 已自定义且长度满足要求');
            }
        }

        $passHash = (string) $c['pass_hash'];
        if ($passHash === '') {
            $items[] = self::item(self::LEVEL_WARN, 'admin_password', 'PASS 未配置，后台无法登录');
        } elseif (PasswordHasher::isModernHash($passHash)) {
            $items[] = self::item(self::LEVEL_PASS, 'admin_password', '后台密码使用现代散列，登录需要 HTTPS');
        } else {
            $items[] = self::item(self::LEVEL_WARN, 'admin_password', '后台密码仍为旧版哈希，建议升级现代散列并启用 HTTPS');
        }

        if ($c['template_version_enable']) {
            $items[] = self::item(self::LEVEL_PASS, 'template_version', '模板/我的 JS 版本管理已启用');
        } else {
            $items[] = self::item(self::LEVEL_INFO, 'template_version', '模板/我的 JS 版本管理未启用（可选项）');
        }

        $dataPath = self::resolvePath((string) $c['data_path']);
        $docRoot = (string) $c['document_root'];
        $inside = $docRoot !== '' && self::isPathInside($dataPath, $docRoot);
        if ($docRoot === '') {
            $items[] = self::item(self::LEVEL_INFO, 'data_location', '无法确定 Web 根目录，请确认 DATA_PATH 不在公开访问目录内');
        } elseif ($inside) {
            $items[] = self::item(self::LEVEL_WARN, 'data_location', 'DATA_PATH 位于 Web 根目录内，依赖 .htaccess/服务器规则阻止直接访问；建议迁出 Web 根目录');
        } else {
            $items[] = self::item(self::LEVEL_PASS, 'data_location', 'DATA_PATH 位于 Web 根目录之外');
        }

        $htaccess = $dataPath !== '' ? $dataPath . '/.htaccess' : '';
        $denies = $htaccess !== '' && is_file($htaccess) && self::hasDenyRule($htaccess);
        if (!$inside && $docRoot !== '') {
            $items[] = self::item(self::LEVEL_PASS, 'data_htaccess', '数据目录在 Web 根目录外，不依赖 .htaccess 防护');
        } elseif ($denies) {
            $items[] = self::item(self::LEVEL_PASS, 'data_htaccess', '数据目录存在拒绝访问规则（.htaccess）');
        } else {
            $items[] = self::item(self::LEVEL_WARN, 'data_htaccess', '数据目录缺少 deny 规则（.htaccess）；nginx/IIS 需配置等价拒绝规则');
        }

        if ($c['auth_trust_x_forwarded_proto']) {
            $items[] = self::item(self::LEVEL_WARN, 'trusted_proxy', 'AUTH_TRUST_X_FORWARDED_PROTO 已开启，仅应部署在可信 TLS 反向代理之后');
        }
        if ($c['xff_enable']) {
            $items[] = self::item(self::LEVEL_INFO, 'xff', 'XFF_ENABLE 已开启，请确认仅存在可信反向代理');
        }
        if ($c['keep_session']) {
            $items[] = self::item(self::LEVEL_INFO, 'keep_session', 'KEEP_SESSION 已开启，请限制 KEEP_SESSION_ALLOWED_HOSTS 并控制保活任务访问');
        }

        return $items;
    }

    public static function warnings(array $items): array
    {
        return array_values(array_filter($items, function ($item) {
            return ($item['level'] ?? '') === self::LEVEL_WARN;
        }));
    }

    public static function isPathInside(string $path, string $root): bool
    {
        if ($path === '' || $root === '') {
            return false;
        }
        $normalize = function (string $value): string {
            $real = @realpath($value);
            $value = $real !== false ? $real : $value;
            $value = str_replace('\\', '/', $value);
            if (PHP_OS_FAMILY === 'Windows') {
                $value = strtolower($value);
            }
            return rtrim($value, '/');
        };
        $p = $normalize($path);
        $r = $normalize($root);
        if ($p === '' || $r === '') {
            return false;
        }
        return $p === $r || strpos($p, $r . '/') === 0;
    }

    private static function resolvePath(string $path): string
    {
        if ($path === '') {
            return '';
        }
        if (strpos($path, '/') === 0 || (PHP_OS_FAMILY === 'Windows' && preg_match('/^[A-Za-z]:[\\\\\\/]/', $path))) {
            return $path;
        }
        return dirname(__DIR__, 2) . '/' . $path;
    }

    private static function hasDenyRule(string $htaccess): bool
    {
        $content = @file_get_contents($htaccess);
        if ($content === false) {
            return false;
        }
        return (bool) preg_match('/^\s*(deny\s+from\s+all|Require\s+all\s+denied)\s*$/im', $content);
    }

    private static function currentConfig(): array
    {
        return [
            'php_ok' => version_compare(PHP_VERSION, '8.0.0', '>='),
            'unique_record_id_enable' => defined('UNIQUE_RECORD_ID_ENABLE') && UNIQUE_RECORD_ID_ENABLE,
            'encrypt_enable' => defined('ENCRYPT_ENABLE') && ENCRYPT_ENABLE,
            'encrypt_v2_enable' => defined('ENCRYPT_V2_ENABLE') && ENCRYPT_V2_ENABLE,
            'encrypt_pass' => defined('ENCRYPT_PASS') ? (string) ENCRYPT_PASS : '',
            'v2_available' => Crypto::v2Available(),
            'pass_hash' => defined('PASS') ? (string) PASS : '',
            'template_version_enable' => defined('TEMPLATE_VERSION_ENABLE') && TEMPLATE_VERSION_ENABLE,
            'data_path' => defined('DATA_PATH') ? (string) DATA_PATH : '',
            'document_root' => isset($_SERVER['DOCUMENT_ROOT']) ? (string) $_SERVER['DOCUMENT_ROOT'] : '',
            'auth_trust_x_forwarded_proto' => defined('AUTH_TRUST_X_FORWARDED_PROTO') && AUTH_TRUST_X_FORWARDED_PROTO,
            'xff_enable' => defined('XFF_ENABLE') && XFF_ENABLE,
            'keep_session' => defined('KEEP_SESSION') && KEEP_SESSION,
        ];
    }

    private static function item(string $level, string $code, string $message): array
    {
        return ['level' => $level, 'code' => $code, 'message' => $message];
    }
}
