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

namespace App\Command;

use App\Command\Concerns\ConsoleOutput;
use App\Common\Utils\SqlFileSplitter;
use Hyperf\Command\Annotation\AsCommand;
use Hyperf\DbConnection\Db;
use Throwable;

/**
 * 执行 migrations 目录下的 SQL 迁移.
 *
 * 口径:
 * - 每个迁移文件按文件名升序执行,成功后把文件名记入 `migration` 表,
 *   已记录的文件不再执行;
 * - 存量库(表已手工建好、记录表为空)第一次先跑 `migrate --baseline`,
 *   只登记不执行;全新库直接 `migrate` 从头执行;
 * - 某个文件失败即停(后面的文件可能依赖它的结构),失败的文件不记录,
 *   修复后重跑会从它继续。
 *
 * 迁移文件编写约定:必须可安全地按文件名顺序执行一次;
 * 需要支持失败重试的文件自身做到幂等(参照 2026_12_16 两个迁移)。
 */
#[AsCommand(signature: 'migrate {--baseline : 只登记不执行,用于收养存量库}', description: '按文件名顺序应用 migrations 下未执行的 SQL 迁移')]
class MigrateCommand
{
    use ConsoleOutput;

    public function handle(bool $baseline = false): void
    {
        $dir = BASE_PATH . '/migrations';
        if (! is_dir($dir)) {
            $this->error("迁移目录不存在:{$dir}");

            return;
        }

        $this->ensureTable();

        $applied = Db::table('migration')->pluck('filename')->all();
        $pending = array_values(array_diff($this->migrationFiles($dir), $applied));

        if ($baseline) {
            $this->baseline($pending);

            return;
        }

        if ($pending === []) {
            $this->info('所有迁移均已应用。');

            return;
        }

        foreach ($pending as $file) {
            if (! $this->apply($dir . '/' . $file)) {
                // 失败即停:后面的文件可能依赖失败文件的结构或数据
                return;
            }
        }
    }

    /**
     * 迁移记录表(幂等创建).
     */
    private function ensureTable(): void
    {
        Db::statement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `migration` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `filename` VARCHAR(255) NOT NULL COMMENT '迁移文件名',
                `executed_at` DATETIME(3) NOT NULL COMMENT '执行时间(UTC)',
                PRIMARY KEY (`id`),
                UNIQUE KEY `uk_migration_filename` (`filename`)
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci COMMENT = '迁移执行记录'
            SQL);
    }

    /**
     * 列出目录下全部迁移文件,按文件名排序(日期前缀即执行顺序).
     *
     * @return list<string>
     */
    private function migrationFiles(string $dir): array
    {
        $files = glob($dir . '/*.sql') ?: [];
        sort($files);

        return array_map(basename(...), $files);
    }

    /**
     * 只登记不执行:存量库手工建过表但记录表为空时使用.
     *
     * @param list<string> $files
     */
    private function baseline(array $files): void
    {
        if ($files === []) {
            $this->info('没有需要登记的迁移。');

            return;
        }

        $now = millisecond();
        foreach ($files as $file) {
            Db::table('migration')->insert(['filename' => $file, 'executed_at' => $now]);
        }

        $this->info(sprintf('已登记 %d 个迁移文件(未执行)。', count($files)));
    }

    /**
     * 执行单个迁移文件并登记,返回是否成功.
     */
    private function apply(string $path): bool
    {
        $file = basename($path);
        $sql = file_get_contents($path);
        if ($sql === false) {
            $this->error("读取 {$file} 失败");

            return false;
        }

        $statements = SqlFileSplitter::split($sql);
        $this->info(sprintf('应用 %s(%d 条语句)', $file, count($statements)));

        try {
            foreach ($statements as $statement) {
                Db::statement($statement);
            }
        } catch (Throwable $e) {
            $this->error(sprintf('应用 %s 失败:%s', $file, $e->getMessage()));

            return false;
        }

        Db::table('migration')->insert([
            'filename' => $file,
            'executed_at' => millisecond(),
        ]);
        $this->info("完成 {$file}");

        return true;
    }
}
