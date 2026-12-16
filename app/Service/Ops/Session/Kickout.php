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

namespace App\Service\Ops\Session;

use App\Common\CacheKeys;
use App\Dto\Session\SessionRequest;
use App\Model\Admin\SysAdminSessionsModel;
use Psr\SimpleCache\CacheInterface;

class Kickout
{
    public function __construct(
        protected SysAdminSessionsModel $sessionModel,
        protected CacheInterface $cache,
    ) {
    }

    public function handle(SessionRequest $request): bool
    {
        $id = (int) $request->id;
        $session = $this->sessionModel->findOrNotFound($id, '会话');

        if ($session->status !== 1) {
            return true;
        }

        $session->status = 0;
        $session->save();

        if (! empty($session->token_hash)) {
            $this->cache->delete(CacheKeys::authSession($session->token_hash));
        }

        return true;
    }
}
