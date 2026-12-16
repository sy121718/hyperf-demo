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

use App\Common\CacheKeys;
use App\Common\Utils\DataScope\DataScopeRuleValidator;
use App\Dto\DataScope\DataScopeRequest;
use App\Model\System\SysDataScopeRuleModel;
use Hyperf\Contract\ConfigInterface;

class Update
{
    public function __construct(
        protected SysDataScopeRuleModel $ruleModel,
        protected ConfigInterface $config,
    ) {
    }

    public function handle(DataScopeRequest $request): array
    {
        $rule = $this->ruleModel->findOrNotFound((int) $request->id, '数据范围规则');

        $dbData = $request->toDbArrayFiltered();

        // 字段校验以「更新后的最终状态」为准：
        // 表没提交就按原规则所在表，字段没提交就跳过（原字段对原表必然合法）
        if (isset($dbData['table_name'])) {
            DataScopeRuleValidator::assertTable($this->config, (string) $dbData['table_name']);
        }
        if (isset($dbData['field'])) {
            $table = (string) ($dbData['table_name'] ?? $rule->table_name);
            DataScopeRuleValidator::assertField($table, (string) $dbData['field']);
        }

        $valueSource = (string) ($dbData['value_source'] ?? $rule->value_source);
        $value = array_key_exists('value', $dbData) ? $dbData['value'] : $rule->value;
        DataScopeRuleValidator::assertStaticValue($valueSource, $value);

        $rule->update($dbData);

        CacheKeys::flush(CacheKeys::DATA_SCOPE_RULES);

        return $rule->fresh()->toArray();
    }
}
