<?php
namespace App\Helper;

/**
 * JS 模板 / 我的 JS 条目名称校验（与历史 FILE_REGEX 语义一致）。
 */
final class JsName
{
    public const REGEX = '/(?!((^(con)$)|^(con)\..*|(^(prn)$)|^(prn)\..*|(^(aux)$)|^(aux)\..*|(^(nul)$)|(^(nul)\..*)|(^(com)[1-9]$)|^(com)[1-9]\..*|(^(lpt)[1-9]$)|^(lpt)[1-9]\..*)|^\s+|.*\s$)(^[^\/\\\:\*\?\"\<\>\|]{1,255}$)/';

    public static function isValid(string $name): bool
    {
        return preg_match(self::REGEX, $name) === 1;
    }
}
