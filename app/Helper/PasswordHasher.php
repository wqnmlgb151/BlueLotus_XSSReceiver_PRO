<?php
namespace App\Helper;

final class PasswordHasher
{
    /** 旧版密码盐值 —— 仅用于兼容旧 32 位 MD5 哈希，与 static/js/login.min.js 保持同步 */
    public const SALT = '!KTMdg#^^I6Z!deIVR#SgpAI6qTN7oVl';

    /**
     * 生成现代密码哈希（优先 Argon2id，环境不支持时回退 bcrypt）。
     * 结果供 config.php 的 PASS 使用；使用现代哈希登录需要 HTTPS。
     */
    public static function hash(string $plain): string
    {
        return password_hash($plain, self::algorithm());
    }

    /** 当前环境可用的现代密码算法。 */
    public static function algorithm()
    {
        if (defined('PASSWORD_ARGON2ID') && function_exists('password_algos')
            && in_array(PASSWORD_ARGON2ID, password_algos(), true)) {
            return PASSWORD_ARGON2ID;
        }
        return PASSWORD_BCRYPT;
    }

    /** 是否为 password_hash 生成的现代哈希。 */
    public static function isModernHash(string $stored): bool
    {
        return (bool) preg_match('/^\$(argon2(?:id|i|d)|2[aby])\$/', $stored);
    }

    /** 校验现代哈希。 */
    public static function verifyModern(string $plain, string $stored): bool
    {
        return self::isModernHash($stored) && password_verify($plain, $stored);
    }

    /** 按存储格式自动选择现代或旧版校验（旧版输入为原始密码）。 */
    public static function verify(string $plain, string $stored): bool
    {
        if (self::isModernHash($stored)) {
            return self::verifyModern($plain, $stored);
        }
        return hash_equals(self::legacyHash($plain), $stored);
    }

    /** 现代哈希是否需要按当前算法/参数重新生成。 */
    public static function needsRehash(string $stored): bool
    {
        return self::isModernHash($stored) && password_needs_rehash($stored, self::algorithm());
    }

    /**
     * 旧版哈希：md5(salt . plain . salt) 迭代 3 次。
     * 保留用于读取历史 config.php 的 PASS 与挑战应答登录。
     */
    public static function legacyHash(string $plain): string
    {
        $key = md5(self::SALT . $plain . self::SALT);
        $key = md5(self::SALT . $key . self::SALT);
        return md5(self::SALT . $key . self::SALT);
    }

    /**
     * 校验旧版客户端挑战应答。
     * 算法: md5(salt . storedHash . challenge . salt) 迭代 3 次
     */
    public static function verifyChallenge(string $storedHash, string $challenge, string $clientResponse): bool
    {
        $key = md5(self::SALT . $storedHash . $challenge . self::SALT);
        $key = md5(self::SALT . $key . $challenge . self::SALT);
        $key = md5(self::SALT . $key . $challenge . self::SALT);
        return hash_equals($key, $clientResponse);
    }
}
