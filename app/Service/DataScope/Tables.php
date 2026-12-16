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

namespace App\Service\DataScope;

use App\Common\Utils\DataScope\DataScopeTableSchema;
use Hyperf\Contract\ConfigInterface;

/**
 * 可设限的表与字段选项，供后台规则表单的下拉联动使用.
 */
class Tables
{
    public function __construct(
        protected ConfigInterface $config,
    ) {
    }

    /**
     * @return array<int, array{table_name: string, label: string, fields: array<int, string>}>
     */
    public function handle(): array
    {
        $registry = (array) $this->config->get('data_scope.tables', []);

        $result = [];
        foreach ($registry as $table => $label) {
            $result[] = [
                'table_name' => (string) $table,
                'label' => (string) $label,
                'fields' => DataScopeTableSchema::fields((string) $table),
            ];
        }

        return $result;
    }
}
