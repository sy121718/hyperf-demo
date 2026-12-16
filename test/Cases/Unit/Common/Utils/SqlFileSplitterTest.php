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

namespace HyperfTest\Cases\Unit\Common\Utils;

use App\Common\Utils\SqlFileSplitter;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * SQL 语句分割器.
 *
 * 迁移执行器逐条喂给 Swoole MySQL 客户端,切错一条就会把
 * 字符串里的分号当成语句边界,执行到一半报语法错误。
 * 这里锁住各种引号、转义、注释组合下的切分口径。
 * @internal
 */
#[CoversNothing]
#[Internal]
class SqlFileSplitterTest extends TestCase
{
    public function testSplitsSimpleStatements(): void
    {
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlFileSplitter::split('SELECT 1; SELECT 2;'));
    }

    public function testStatementWithoutTrailingSemicolon(): void
    {
        $this->assertSame(['SELECT 1'], SqlFileSplitter::split('SELECT 1'));
    }

    public function testIgnoresEmptyStatements(): void
    {
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlFileSplitter::split("SELECT 1;;\n  ;\nSELECT 2;  "));
    }

    public function testSemicolonInsideSingleQuote(): void
    {
        // 语句末尾的分号是结束符,切分后不带;字符串内的分号保留
        $this->assertSame(["INSERT INTO t (a) VALUES ('x;y')"], SqlFileSplitter::split("INSERT INTO t (a) VALUES ('x;y');"));
    }

    public function testSemicolonInsideDoubleQuote(): void
    {
        $this->assertSame(['SELECT "x;y" FROM t'], SqlFileSplitter::split('SELECT "x;y" FROM t;'));
    }

    public function testBackslashEscapedQuoteDoesNotCloseString(): void
    {
        // SQL 文本:SELECT 'a\'b; c'; —— 转义引号不是结束符,分号在字符串内
        $this->assertSame(["SELECT 'a\\'b; c'"], SqlFileSplitter::split("SELECT 'a\\'b; c';"));
    }

    public function testEscapedBackslashFollowedBySemicolon(): void
    {
        // SQL 文本:SELECT 'a\\; b'; —— \\ 是转义反斜杠,分号仍在字符串内
        $this->assertSame(["SELECT 'a\\\\; b'"], SqlFileSplitter::split("SELECT 'a\\\\; b';"));
    }

    public function testDoubledSingleQuoteDoesNotCloseString(): void
    {
        // SQL 文本:SELECT 'a''b; c'; —— '' 是一个引号字符,分号在字符串内
        $this->assertSame(["SELECT 'a''b; c'"], SqlFileSplitter::split("SELECT 'a''b; c';"));
    }

    public function testSemicolonInsideBacktickIdentifier(): void
    {
        $this->assertSame(['SELECT `col;umn` FROM `tbl`'], SqlFileSplitter::split('SELECT `col;umn` FROM `tbl`;'));
    }

    public function testLineCommentWithDoubleDash(): void
    {
        $sql = "SELECT 1; -- note;\nSELECT 2;";
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlFileSplitter::split($sql));
    }

    public function testDoubleDashWithoutSpaceIsNotComment(): void
    {
        // MySQL 口径:-- 后必须跟空白或行尾才是注释,--2 不是
        $this->assertSame(['SELECT 1--2'], SqlFileSplitter::split('SELECT 1--2'));
    }

    public function testHashComment(): void
    {
        $sql = "SELECT 1; # note;\nSELECT 2;";
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlFileSplitter::split($sql));
    }

    public function testBlockComment(): void
    {
        $sql = 'SELECT 1; /* note ; more */ SELECT 2;';
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlFileSplitter::split($sql));
    }

    public function testUnterminatedBlockCommentSwallowsRest(): void
    {
        $this->assertSame(['SELECT 1'], SqlFileSplitter::split('SELECT 1; /* open ; SELECT 2'));
    }

    public function testCrlfLineEndings(): void
    {
        $sql = "SELECT 1;\r\n-- note\r\nSELECT 2;\r\n";
        $this->assertSame(['SELECT 1', 'SELECT 2'], SqlFileSplitter::split($sql));
    }

    public function testWhitespaceOnlyInput(): void
    {
        $this->assertSame([], SqlFileSplitter::split("  \n\t "));
    }

    public function testCommentOnlyInput(): void
    {
        $this->assertSame([], SqlFileSplitter::split("-- hello\n/* block */\n"));
    }

    public function testRealWorldMigrationShape(): void
    {
        // 模拟真实迁移文件:SET NAMES + 注释 + 含分号与换行的字符串字面量
        $sql = <<<'SQL'
            SET NAMES utf8mb4;

            INSERT INTO `notice` (`id`, `content`)
            VALUES (1, '第一条;内容
            第二行;也有分号');
            SQL;

        $statements = SqlFileSplitter::split($sql);
        $this->assertCount(2, $statements);
        $this->assertSame('SET NAMES utf8mb4', $statements[0]);
        // flexi heredoc 已按结束符缩进裁掉行首空格,字符串内换行原样保留
        $this->assertStringContainsString("第一条;内容\n第二行;也有分号", $statements[1]);
    }
}
