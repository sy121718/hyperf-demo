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

class Create
{
    public function __construct(
        protected SysDataScopeRuleModel $ruleModel,
        protected ConfigInterface $config,
    ) {
    }

    public function handle(DataScopeRequest $request): array
    {
        $table = (string) $request->table_name;
        $field = (string) $request->field;

        // 表未注册 / 字段不存在 / 静态规则空值，都在写入前拦住
        DataScopeRuleValidator::assertTable($this->config, $table);
        DataScopeRuleValidator::assertField($table, $field);

        $dbData = $request->toDbArray();
        $valueSource = (string) ($dbData['value_source'] ?? 'static');
        DataScopeRuleValidator::assertStaticValue($valueSource, $dbData['value'] ?? null);

        $dbData['status'] = $dbData['status'] ?? 1;
        $dbData['sort_order'] = $dbData['sort_order'] ?? 0;

        $rule = $this->ruleModel->create($dbData);

        // 规则缓存立即失效，新规则马上生效（不等 TTL）
        CacheKeys::flush(CacheKeys::DATA_SCOPE_RULES);

        return $rule->fresh()->toArray();
    }
}
