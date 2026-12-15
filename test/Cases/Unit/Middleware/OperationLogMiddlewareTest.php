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

namespace HyperfTest\Cases\Unit\Middleware;

use App\Exception\BusinessException;
use App\Middleware\OperationLogMiddleware;
use App\Service\Log\RecordOperation;
use FastRoute\Dispatcher;
use Hyperf\Context\Context;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Hyperf\HttpServer\Router\Dispatched;
use Hyperf\HttpServer\Router\Handler;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 操作日志中间件：写请求记录、成败判定、operation 来源与密码脱敏.
 * @internal
 */
#[CoversNothing]
#[Internal]
class OperationLogMiddlewareTest extends TestCase
{
    /** @var null|array<string, mixed> 最近一次 RecordOperation::handle 收到的数据 */
    private ?array $captured = null;

    protected function setUp(): void
    {
        $this->captured = null;
    }

    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('resolved_perm_code');
        parent::tearDown();
    }

    /**
     * GET 请求不记录.
     */
    public function testGetRequestSkipped(): void
    {
        $record = Mockery::mock(RecordOperation::class);
        $record->shouldNotReceive('handle');

        $response = $this->jsonResponse(['success' => true, 'code' => 200]);
        $middleware = new OperationLogMiddleware($record, $this->logger());

        $result = $middleware->process($this->request('GET', '/api/role/list'), $this->handler($response));

        $this->assertSame($response, $result);
    }

    /**
     * 成功的写请求记录成功日志，operation 取 Context 里的权限码.
     */
    public function testSuccessfulPostRecordsSuccess(): void
    {
        Context::set('resolved_perm_code', 'role:create');

        $response = $this->jsonResponse(['success' => true, 'code' => 200, 'message' => '创建成功']);
        $result = $this->processWith(
            $this->request('POST', '/api/role/create', ['role_name' => '运维']),
            $response,
            'App\Controller\System\RoleController@create',
            '/api/role/create'
        );

        $this->assertSame($response, $result);
        $this->assertSame('role:create', $this->captured['operation']);
        $this->assertSame(1, $this->captured['result']);
        $this->assertNull($this->captured['content']);
        $this->assertSame('App\Controller\System\RoleController@create', $this->captured['service_method']);
        $this->assertSame(['role_name' => '运维'], $this->captured['request_data']);
        $this->assertIsInt($this->captured['execution_time']);
        $this->assertGreaterThanOrEqual(0, $this->captured['execution_time']);
    }

    /**
     * 响应体 success=false 判失败，消息进 content.
     */
    public function testFailureBodyRecordsFailure(): void
    {
        Context::set('resolved_perm_code', 'role:create');

        $response = $this->jsonResponse(['success' => false, 'code' => 400, 'message' => '角色编码已存在']);

        $this->processWith($this->request('POST', '/api/role/create'), $response);

        $this->assertSame(0, $this->captured['result']);
        $this->assertSame('角色编码已存在', $this->captured['content']);
    }

    /**
     * 控制器抛异常：先记录失败日志，再原样重抛.
     */
    public function testThrownExceptionRecordedAndRethrown(): void
    {
        Context::set('resolved_perm_code', 'role:delete');

        $record = $this->recordMock();
        $middleware = new OperationLogMiddleware($record, $this->logger());

        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andThrow(new BusinessException(400, '菜单不存在'));

        try {
            $middleware->process($this->request('DELETE', '/api/role/delete/1'), $handler);
            $this->fail('异常应被重抛');
        } catch (BusinessException $e) {
            $this->assertSame('菜单不存在', $e->getMessage());
        }

        $this->assertSame(0, $this->captured['result']);
        $this->assertSame('菜单不存在', $this->captured['content']);
    }

    /**
     * Context 无权限码时兜底为「METHOD 路由 pattern」，带参路由按 pattern 聚合.
     */
    public function testFallbackOperationUsesRoutePattern(): void
    {
        $response = $this->jsonResponse(['success' => true]);

        $this->processWith(
            $this->request('POST', '/api/role/update/7', ['role_name' => 'x']),
            $response,
            'App\Controller\System\RoleController@update',
            '/api/role/update/{id:\d+}'
        );

        $this->assertSame('POST /api/role/update/{id}', $this->captured['operation']);
    }

    /**
     * 密码类字段脱敏，其余字段原样保留.
     */
    public function testPasswordFieldsMasked(): void
    {
        Context::set('resolved_perm_code', 'auth:changePassword');

        $response = $this->jsonResponse(['success' => true]);

        $this->processWith($this->request('POST', '/api/auth/change-password', [
            'old_password' => 'secret1',
            'new_password' => 'secret2',
            'confirm_password' => 'secret2',
            'remark' => 'normal',
        ]), $response);

        $this->assertSame('******', $this->captured['request_data']['old_password']);
        $this->assertSame('******', $this->captured['request_data']['new_password']);
        $this->assertSame('******', $this->captured['request_data']['confirm_password']);
        $this->assertSame('normal', $this->captured['request_data']['remark']);
    }

    /**
     * 非 JSON 响应（如文件流）按 HTTP 状态码判定.
     */
    public function testNonJsonResponseJudgedByStatusCode(): void
    {
        Context::set('resolved_perm_code', 'attachment:upload');

        $record = $this->recordMock();
        $middleware = new OperationLogMiddleware($record, $this->logger());

        $response = (new Response())->withStatus(500)->withBody(new SwooleStream('binary-data'));
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andReturn($response);

        $middleware->process($this->request('POST', '/api/attachment/upload'), $handler);

        $this->assertSame(0, $this->captured['result']);
        $this->assertNull($this->captured['content']);
    }

    /**
     * 走一遍中间件并捕获 RecordOperation 收到的数据，返回中间件响应.
     */
    private function processWith(Request $request, ResponseInterface $response, ?string $callback = null, ?string $route = null): ResponseInterface
    {
        if ($callback !== null) {
            $request = $request->withAttribute(
                Dispatched::class,
                new Dispatched([
                    Dispatcher::FOUND,
                    new Handler($callback, $route ?? '/'),
                    [],
                ])
            );
        }

        $middleware = new OperationLogMiddleware($this->recordMock(), $this->logger());
        return $middleware->process($request, $this->handler($response));
    }

    /**
     * RecordOperation mock：捕获 handle 入参.
     */
    private function recordMock(): RecordOperation
    {
        $record = Mockery::mock(RecordOperation::class);
        $record->shouldReceive('handle')->andReturnUsing(
            function (array $data): int {
                $this->captured = $data;
                return 1;
            }
        );
        return $record;
    }

    private function logger(): StdoutLoggerInterface
    {
        return Mockery::mock(StdoutLoggerInterface::class);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function request(string $method, string $uri, array $body = []): Request
    {
        return (new Request($method, $uri))->withParsedBody($body);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function jsonResponse(array $body): Response
    {
        return (new Response())->withBody(new SwooleStream((string) json_encode($body, JSON_UNESCAPED_UNICODE)));
    }

    private function handler(ResponseInterface $response): RequestHandlerInterface
    {
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andReturn($response);
        return $handler;
    }
}
