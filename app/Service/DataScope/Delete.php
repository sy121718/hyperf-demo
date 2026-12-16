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
use App\Dto\DataScope\DataScopeRequest;
use App\Model\System\SysDataScopeRuleModel;

class Delete
{
    public function __construct(
        protected SysDataScopeRuleModel $ruleModel,
    ) {
    }

    public function handle(DataScopeRequest $request): bool
    {
        $rule = $this->ruleModel->findOrNotFound((int) $request->id, '数据范围规则');

        $rule->delete();

        CacheKeys::flush(CacheKeys::DATA_SCOPE_RULES);

        return true;
    }
}
