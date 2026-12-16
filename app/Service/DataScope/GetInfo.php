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

class GetInfo
{
    public function __construct(
        protected SysDataScopeRuleModel $ruleModel,
    ) {
    }

    public function handle(DataScopeRequest $request): mixed
    {
        return $this->ruleModel->findOrNotFound((int) $request->id, '数据范围规则');
    }
}
