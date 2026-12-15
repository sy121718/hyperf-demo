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

namespace HyperfTest\Cases\Unit\Dto;

use App\Dto\Permission\PermissionRequest;
use FastRoute\Dispatcher;
use Hyperf\Context\Context;
use Hyperf\Context\RequestContext;
use Hyperf\Context\ResponseContext;
use Hyperf\Contract\ValidatorInterface;
use Hyperf\HttpMessage\Server\Request as PsrRequest;
use Hyperf\HttpMessage\Server\Response as PsrResponse;
use Hyperf\HttpServer\Router\Dispatched;
use Hyperf\HttpServer\Router\Handler;
use Hyperf\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * 权限批量接口的 items/ids 封顶校验：超过 200 条应在校验层拒绝.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class PermissionRequestBatchLimitTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        // FormRequest::failedValidation() 会读 ResponseContext 生成 422 响应
        ResponseContext::set(new PsrResponse());
    }

    protected function tearDown(): void
    {
        RequestContext::set(new PsrRequest('GET', '/'));
        parent::tearDown();
    }

    /**
     * batchCreate 超过 200 条被拒绝.
     */
    public function testBatchCreateRejectsMoreThan200Items(): void
    {
        $items = array_fill(0, 201, ['perm_code' => 'x', 'perm_name' => 'x']);
        $dto = $this->makeRequest('batchCreate', ['items' => $items]);

        $this->expectException(ValidationException::class);
        $dto->validateResolved();
    }

    /**
     * batchCreate 恰好 200 条通过.
     */
    public function testBatchCreateAcceptsExactly200Items(): void
    {
        $items = array_fill(0, 200, ['perm_code' => 'x', 'perm_name' => 'x']);
        $dto = $this->makeRequest('batchCreate', ['items' => $items]);

        $dto->validateResolved();

        $this->assertCount(200, $dto->items);
    }

    /**
     * batchDelete 超过 200 个 ID 被拒绝.
     */
    public function testBatchDeleteRejectsMoreThan200Ids(): void
    {
        $ids = range(1, 201);
        $dto = $this->makeRequest('batchDelete', ['ids' => $ids]);

        $this->expectException(ValidationException::class);
        $dto->validateResolved();
    }

    /**
     * 构造带路由上下文的权限 DTO.
     *
     * @param array<string, mixed> $body
     */
    private function makeRequest(string $action, array $body): PermissionRequest
    {
        $psrRequest = new PsrRequest('POST', '/api/permission/' . $action);
        $psrRequest = $psrRequest->withParsedBody($body);
        $psrRequest = $psrRequest->withAttribute(
            Dispatched::class,
            new Dispatched([
                Dispatcher::FOUND,
                new Handler('App\Controller\System\PermissionController@' . $action, '/api/permission/' . $action),
                [],
            ])
        );
        RequestContext::set($psrRequest);

        /** @var PermissionRequest $dto */
        $dto = container()->get(PermissionRequest::class);
        $dto->clearStoredParsedData();
        // FormRequest 用 spl_object_hash 作缓存键，连续构造会命中上一个用例的校验器
        Context::destroy(spl_object_hash($dto) . ':' . ValidatorInterface::class);

        return $dto;
    }
}
