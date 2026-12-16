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

use App\Dto\DataScope\DataScopeRequest;
use App\Model\System\SysDataScopeRuleModel;

class GetList
{
    public function __construct(
        protected SysDataScopeRuleModel $ruleModel,
    ) {
    }

    public function handle(DataScopeRequest $request): mixed
    {
        // 列表页只查必要字段
        $fields = $request->withDetail() ? ['*'] : [
            'id', 'rule_name', 'table_name', 'field', 'operator',
            'value_source', 'api_pattern', 'status', 'create_time',
        ];

        return $this->ruleModel
            ->filter($request->toQueryArray())
            ->when($request->search, fn ($q) => $q->whereAny($this->ruleModel->getSearchableFields(), 'like', "%{$request->search}%"))
            ->sort($request->toQueryArray())
            ->paginate($request->pageSize(), $fields, 'page', $request->pageNumber());
    }
}
