<?php
namespace App\Helper;

class Crypto
{
    public const V2_PREFIX = 'BLS2:';
    private const HKDF_INFO = 'BlueLotus-XSSReceiver-v2';
    private const V2_CIPHER = 'aes-256-gcm';
    private const SALT_LEN = 16;
    private const NONCE_LEN = 12;
    private const TAG_LEN = 16;

    /** 当前 PHP 环境是否支持 v2 认证加密（AES-256-GCM）。 */
    public static function v2Available(): bool
    {
        if (!function_exists('openssl_encrypt') || !function_exists('openssl_decrypt')) {
            return false;
        }
        return in_array(self::V2_CIPHER, openssl_get_cipher_methods(), true);
    }

    /**
     * 加密数据（运行时配置）。失败时抛出异常；写入路径应优先使用 encryptChecked()。
     */
    public static function encrypt(string $info): string
    {
        $result = self::encryptChecked($info);
        if ($result === null) {
            throw new \RuntimeException('Encryption failed');
        }
        return $result;
    }

    /**
     * 按运行时配置加密；返回 null 表示加密失败，调用方不得写入占位密文。
     */
    public static function encryptChecked(string $info): ?string
    {
        if (ENCRYPT_ENABLE) {
            if (defined('ENCRYPT_V2_ENABLE') && ENCRYPT_V2_ENABLE) {
                return self::encryptV2($info, ENCRYPT_PASS);
            }
            return self::encryptLegacy($info, true, ENCRYPT_PASS, ENCRYPT_TYPE);
        }
        return base64_encode($info);
    }

    /**
     * 解密数据；失败时返回空字符串（兼容旧调用约定）。
     * 需要区分“解密失败”和“空明文”时使用 decryptChecked()。
     */
    public static function decrypt(string $info): string
    {
        $result = self::decryptChecked($info);
        return $result === null ? '' : $result;
    }

    /**
     * 自动识别 v2 前缀与旧格式；返回 null 表示认证/解码失败。
     */
    public static function decryptChecked(string $info): ?string
    {
        if (strncmp($info, self::V2_PREFIX, strlen(self::V2_PREFIX)) === 0) {
            $plain = self::decryptV2($info, ENCRYPT_PASS);
            if ($plain === null) {
                error_log('XSSReceiver: encrypted payload authentication failed');
            }
            return $plain;
        }
        if (ENCRYPT_ENABLE) {
            return self::decryptLegacy($info, true, ENCRYPT_PASS, ENCRYPT_TYPE);
        }
        $decoded = base64_decode($info);
        return $decoded === false ? '' : $decoded;
    }

    /** 旧格式加解密：供运行时兼容、迁移工具与测试显式传入配置使用。 */
    public static function encryptLegacy(string $info, bool $enable, string $pass, string $type): string
    {
        if (!$enable) {
            return base64_encode($info);
        }
        if ($type === 'AES') {
            require_once dirname(__DIR__, 2) . '/aes.php';
            return AESEncryptCtr($info, $pass);
        }
        require_once dirname(__DIR__, 2) . '/rc4.php';
        return base64_encode(rc4($info, $pass));
    }

    public static function decryptLegacy(string $info, bool $enable, string $pass, string $type): string
    {
        if (!$enable) {
            $decoded = base64_decode($info);
            return $decoded === false ? '' : $decoded;
        }
        if ($type === 'AES') {
            $raw = base64_decode($info, true);
            if ($raw === false || strlen($raw) < 8) {
                return '';
            }
            require_once dirname(__DIR__, 2) . '/aes.php';
            return AESDecryptCtr($info, $pass);
        }
        require_once dirname(__DIR__, 2) . '/rc4.php';
        $raw = base64_decode($info);
        return $raw === false ? '' : rc4($raw, $pass);
    }

    /**
     * v2 格式：BLS2: + base64(salt[16] || nonce[12] || tag[16] || ciphertext)。
     * 返回 null 表示环境不支持或加密失败。
     */
    public static function encryptV2(string $plain, string $pass): ?string
    {
        if (!self::v2Available()) {
            error_log('XSSReceiver: AES-256-GCM unavailable for encryption');
            return null;
        }
        try {
            $salt = random_bytes(self::SALT_LEN);
            $nonce = random_bytes(self::NONCE_LEN);
            $key = hash_hkdf('sha256', $pass, 32, self::HKDF_INFO, $salt);
            $tag = '';
            $cipher = openssl_encrypt(
                $plain,
                self::V2_CIPHER,
                $key,
                OPENSSL_RAW_DATA,
                $nonce,
                $tag,
                self::V2_PREFIX,
                self::TAG_LEN
            );
            if ($cipher === false || strlen($tag) !== self::TAG_LEN) {
                error_log('XSSReceiver: v2 encryption failed');
                return null;
            }
            return self::V2_PREFIX . base64_encode($salt . $nonce . $tag . $cipher);
        } catch (\Throwable $e) {
            error_log('XSSReceiver: v2 encryption error');
            return null;
        }
    }

    /** 解密 v2 格式；认证失败、格式非法或环境不支持返回 null。 */
    public static function decryptV2(string $payload, string $pass): ?string
    {
        if (!self::v2Available() || strncmp($payload, self::V2_PREFIX, strlen(self::V2_PREFIX)) !== 0) {
            return null;
        }
        $raw = base64_decode(substr($payload, strlen(self::V2_PREFIX)), true);
        $min = self::SALT_LEN + self::NONCE_LEN + self::TAG_LEN;
        if ($raw === false || strlen($raw) < $min) {
            return null;
        }
        $salt = substr($raw, 0, self::SALT_LEN);
        $nonce = substr($raw, self::SALT_LEN, self::NONCE_LEN);
        $tag = substr($raw, self::SALT_LEN + self::NONCE_LEN, self::TAG_LEN);
        $cipher = substr($raw, $min);
        $key = hash_hkdf('sha256', $pass, 32, self::HKDF_INFO, $salt);
        $plain = openssl_decrypt(
            $cipher,
            self::V2_CIPHER,
            $key,
            OPENSSL_RAW_DATA,
            $nonce,
            $tag,
            self::V2_PREFIX
        );
        return $plain === false ? null : $plain;
    }
}
