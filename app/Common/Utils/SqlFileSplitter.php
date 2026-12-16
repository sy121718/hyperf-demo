<?php

declare(strict_types=1);
/**
 * This file is part of Hyperf.
 *
 * @link     https://www.hyperf.io
 * @document https://hyperf.wiki
 * @contact  group@hyperf.io
 * @license  https://github.com/hyperf/hyperf/blob/master/LICENSE
 */

namespace App\Common\Utils;

/**
 * 把 SQL 文本切分为独立语句.
 *
 * 背景:migrations/*.sql 是多语句脚本(SET NAMES、注释、含分号的字符串字面量),
 * Swoole 的 MySQL 客户端一次只执行一条语句,需要逐条执行,
 * 而朴素的 explode(';') 会被字符串与注释里的分号切坏。
 *
 * 切分规则:
 * - 只有引号外的分号才结束语句;
 * - 字符串内反斜杠转义按两个字符消费(与 MySQL 默认转义模式一致);
 * - 单引号内连续两个单引号 '' 视为一个引号字符,不结束字符串;
 * - `-- ` 行注释(-- 后须跟空白或行尾,与 MySQL 一致)、`#` 行注释、
 *   `/* *\/` 块注释整体跳过;
 * - 空语句(连续分号、结尾分号、纯空白)忽略。
 */
final class SqlFileSplitter
{
    /**
     * @return list<string> 语句列表,均已 trim
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $buffer = '';
        $quote = '';
        $length = strlen($sql);
        $index = 0;

        while ($index < $length) {
            $char = $sql[$index];

            if ($quote !== '') {
                // 字符串内:反斜杠转义消费两个字符;连续引号视为转义出的引号字符
                $buffer .= $char;
                if ($char === '\\' && $index + 1 < $length) {
                    $buffer .= $sql[$index + 1];
                    $index += 2;
                    continue;
                }
                if ($char === $quote) {
                    if ($index + 1 < $length && $sql[$index + 1] === $quote) {
                        $buffer .= $quote;
                        $index += 2;
                        continue;
                    }
                    $quote = '';
                }
                ++$index;
                continue;
            }

            // 行注释:--(后跟空白或行尾)或 #,跳到行尾
            if ($char === '#' || self::isDoubleDashComment($sql, $index)) {
                $newline = strpos($sql, "\n", $index);
                $index = $newline === false ? $length : $newline + 1;
                continue;
            }

            // 块注释:跳到 */;未闭合时视为注释到文件尾
            if ($char === '/' && $index + 1 < $length && $sql[$index + 1] === '*') {
                $end = strpos($sql, '*/', $index + 2);
                $index = $end === false ? $length : $end + 2;
                continue;
            }

            // 字符串或反引号标识符开始
            if ($char === "'" || $char === '"' || $char === '`') {
                $quote = $char;
                $buffer .= $char;
                ++$index;
                continue;
            }

            // 语句结束符
            if ($char === ';') {
                $trimmed = trim($buffer);
                if ($trimmed !== '') {
                    $statements[] = $trimmed;
                }
                $buffer = '';
                ++$index;
                continue;
            }

            $buffer .= $char;
            ++$index;
        }

        $trimmed = trim($buffer);
        if ($trimmed !== '') {
            $statements[] = $trimmed;
        }

        return $statements;
    }

    /**
     * 位置 $index 是否为 `-- ` 行注释起点(MySQL 要求 -- 后跟空白、控制字符或行尾).
     */
    private static function isDoubleDashComment(string $sql, int $index): bool
    {
        if ($sql[$index] !== '-' || ($sql[$index + 1] ?? '') !== '-') {
            return false;
        }

        $next = $sql[$index + 2] ?? '';

        return $next === '' || in_array($next, [' ', "\t", "\r", "\n"], true);
    }
}
