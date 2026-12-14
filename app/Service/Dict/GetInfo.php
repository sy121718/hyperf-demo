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

namespace App\Service\Dict;

use App\Dto\Dict\DictRequest;
use App\Model\System\SysDictModel;

class GetInfo
{
    public function __construct(
        protected SysDictModel $dictModel,
    ) {
    }

    public function handle(DictRequest $request): array
    {
        $id = (int) $request->id;
        $dict = $this->dictModel->findOrNotFound($id, '字典', ['items']);

        return $dict->toArray();
    }
}
