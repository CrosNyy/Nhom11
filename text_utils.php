<?php
declare(strict_types=1);

function textLength(string $text): int
{
    if (function_exists('mb_strlen')) return mb_strlen($text, 'UTF-8');
    if (function_exists('iconv_strlen')) return (int)iconv_strlen($text, 'UTF-8');
    preg_match_all('/./us', $text, $matches);
    return count($matches[0]);
}
function textSlice(string $text, int $start, int $length): string
{
    if (function_exists('mb_substr')) return mb_substr($text, $start, $length, 'UTF-8');
    if (function_exists('iconv_substr')) return (string)iconv_substr($text, $start, $length, 'UTF-8');
    return implode('', array_slice(preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [], $start, $length));
}
