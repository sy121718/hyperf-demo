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

use App\Middleware\PermissionMiddleware;
use App\Model\Rbac\SysPermissionDictModel;
use Hyperf\Context\ApplicationContext;
use Hyperf\Context\Context;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\DbConnection\Db;
use Hyperf\HttpMessage\Server\Request;
use Hyperf\HttpMessage\Server\Response;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Hyperf\HttpMessage\Uri\Uri;
use Hyperf\HttpServer\Contract\ResponseInterface;
use Hyperf\HttpServer\Router\Dispatched;
use Hyperf\HttpServer\Router\DispatcherFactory;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\SimpleCache\CacheInterface;
use ReflectionMethod;

/**
 * 权限中间件的路径解析与准入判定.
 * @internal
 */
#[CoversNothing]
#[Internal]
class PermissionMiddlewareTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        Context::destroy('auth_user');
        parent::tearDown();
    }

    /**
     * 带参路由必须解析成字典里的占位符形式，否则等值匹配落空即被放行.
     */
    #[DataProvider('apiPathProvider')]
    public function testResolvesRoutePatternInsteadOfRawUri(string $method, string $uri, string $expectedPath): void
    {
        $this->assertSame($expectedPath, $this->resolvePath($method, $uri));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function apiPathProvider(): array
    {
        return [
            '带 id 的详情接口' => ['GET', '/api/admin/info/1', '/api/admin/info/{id}'],
            '带 id 的更新接口' => ['PUT', '/api/admin/update/42', '/api/admin/update/{id}'],
            '带 dict_id 的字典项接口' => ['GET', '/api/dict/items/7', '/api/dict/items/{dict_id}'],
        ];
    }

    public function testNoParamRouteStaysUnchanged(): void
    {
        $this->assertSame('/api/admin/list', $this->resolvePath('GET', '/api/admin/list'));
    }

    /**
     * 无权限的普通管理员访问带参写接口必须 403，不能因为路径对不上而放行.
     *
     * 这条锁定的就是漏洞本身：修复前 resolveApiPath() 拿原始 URI 去等值匹配，
     * 带参接口查不到权限码，中间件直接放行，测试会拿到 200。
     */
    public function testDeniesUserWithoutPermissionOnParamRoute(): void
    {
        $response = $this->runMiddleware('DELETE', '/api/admin/delete/9', ['admin:list']);

        $this->assertSame(403, $response->getStatusCode());
    }

    public function testAllowsUserHoldingThePermission(): void
    {
        $response = $this->runMiddleware('DELETE', '/api/admin/delete/9', ['admin:delete']);

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * 回归防线：每条带参路由归一化后，必须能查到字典里登记的权限码.
     *
     * 漏洞成因是「字典存占位符、中间件拿真实 URI 等值匹配」，两边格式不一致。
     * 这条测试直接比对两边的格式：新加带参路由时如果忘记登记权限，或登记的
     * 占位符形式与路由不一致，会在这里失败，而不是等到线上被人越权。
     *
     * 本用例查真实库（sys_permission_dict 是 seed 数据的一部分），
     * 不 mock，否则失去意义。
     */
    public function testEveryParamRouteMatchesARegisteredPermission(): void
    {
        // 不能读 Router::getData()：测试容器里没有跑启动扫描，路由集合是空的，
        // 遍历会永远通过（假阳性）。直接解析路由定义文件。
        $source = file_get_contents(BASE_PATH . '/config/routes.php');
        $this->assertIsString($source);

        $registered = [];
        $rows = Db::table('sys_permission_dict')
            ->where('status', 1)
            ->get(['http_method', 'api_path']);
        foreach ($rows as $row) {
            $registered[strtoupper((string) $row->http_method) . ' ' . $row->api_path] = true;
        }

        $unmatched = [];
        preg_match_all("/Router::(get|post|put|delete|patch)\\(\\s*'([^']+)'/", $source, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $verb, $path]) {
            if (! str_contains($path, '{')) {
                continue;
            }

            $normalized = (string) preg_replace('/\{(\w+)(?::[^}]+)?\}/', '{$1}', $path);
            $key = strtoupper($verb) . ' /api/' . $normalized;
            if (! isset($registered[$key])) {
                $unmatched[] = $key;
            }
        }

        $this->assertSame(
            [],
            $unmatched,
            "以下带参路由在 sys_permission_dict 里查不到权限码：\n" . implode("\n", $unmatched)
        );
    }

    /**
     * 超管不看权限码，直接放行.
     */
    public function testSuperAdminBypassesPermissionCheck(): void
    {
        $response = $this->runMiddleware('DELETE', '/api/admin/delete/9', [], isAdmin: 1);

        $this->assertSame(200, $response->getStatusCode());
    }

    /**
     * 字典未登记的路由：fail-open 放行，但必须打告警让遗漏可见.
     */
    public function testUnregisteredRouteFailsOpenWithWarning(): void
    {
        Context::set('auth_user', ['id' => 1, 'username' => 'tester', 'is_admin' => 0, 'status' => 1]);

        // 缓存全部未命中 → 走查库路径
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->andReturn(null);
        $cache->shouldReceive('set')->andReturn(true);

        // 查库也查不到登记 → fail-open
        $permissionModel = Mockery::mock(SysPermissionDictModel::class);
        $permissionModel->shouldReceive('where')->andReturnSelf();
        $permissionModel->shouldReceive('first')->andReturn(null);

        $logger = Mockery::mock(StdoutLoggerInterface::class);
        $logger->shouldReceive('warning')->once()->with(Mockery::on(
            static fn (string $message): bool => str_contains($message, '/api/admin/delete/{id}')
        ));

        $httpResponse = Mockery::mock(ResponseInterface::class);
        $middleware = new PermissionMiddleware($httpResponse, $permissionModel, $cache, $logger);

        $passthrough = new Response();
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->once()->andReturn($passthrough);

        $result = $middleware->process($this->makeRequest('DELETE', '/api/admin/delete/9'), $handler);

        $this->assertSame($passthrough, $result);
    }

    /**
     * 取中间件真正参与匹配的路径.
     */
    private function resolvePath(string $method, string $uri): string
    {
        $ref = new ReflectionMethod(PermissionMiddleware::class, 'resolveApiPath');

        return $ref->invoke($this->makeMiddleware([]), $this->makeRequest($method, $uri));
    }

    /**
     * @param array<int, string> $permCodes 该用户持有的权限码
     */
    private function runMiddleware(string $method, string $uri, array $permCodes, int $isAdmin = 0): PsrResponseInterface
    {
        Context::set('auth_user', [
            'id' => 2,
            'admin_code' => 'plain_admin',
            'status' => 1,
            'is_admin' => $isAdmin,
        ]);

        /** @var MockInterface|RequestHandlerInterface $handler */
        $handler = Mockery::mock(RequestHandlerInterface::class);
        $handler->shouldReceive('handle')->andReturn(new Response());

        return $this->makeMiddleware($permCodes)->process($this->makeRequest($method, $uri), $handler);
    }

    /**
     * @param array<int, string> $permCodes
     */
    private function makeMiddleware(array $permCodes): PermissionMiddleware
    {
        /** @var MockInterface|ResponseInterface $httpResponse */
        $httpResponse = Mockery::mock(ResponseInterface::class);
        $httpResponse->shouldReceive('json')->andReturnUsing(
            static fn (array $body) => (new Response())
                ->withStatus(403)
                ->withBody(new SwooleStream((string) json_encode($body, JSON_UNESCAPED_UNICODE)))
        );

        // 缓存全部命中，避免真实查库。
        //
        // perm:api:{METHOD}:{md5(路径)} 里的 md5 不可逆，所以这里按「字典里真实存在的
        // api_path」预先算好映射：只有占位符形式（/api/admin/delete/{id}）能查到
        // admin:delete，原始 URI（/api/admin/delete/9）查不到。这正好复现漏洞链路：
        // 路径对不上 → getPermCode() 返回 null → 中间件放行。
        $dictPath = '/api/admin/delete/{id}';
        $apiCodeMap = [
            'DELETE:' . md5($dictPath) => 'admin:delete',
        ];

        /** @var CacheInterface|MockInterface $cache */
        $cache = Mockery::mock(CacheInterface::class);
        $cache->shouldReceive('get')->andReturnUsing(
            static function (string $key) use ($permCodes, $apiCodeMap) {
                if (str_starts_with($key, 'perm:codes:')) {
                    return $permCodes;
                }
                if (str_starts_with($key, 'perm:api:PUBLIC:')) {
                    return false;
                }
                if (str_starts_with($key, 'perm:api:')) {
                    return $apiCodeMap[substr($key, strlen('perm:api:'))] ?? '';
                }

                return null;
            }
        );
        $cache->shouldReceive('set')->andReturn(true);

        /** @var MockInterface|SysPermissionDictModel $permissionModel */
        $permissionModel = Mockery::mock(SysPermissionDictModel::class);

        return new PermissionMiddleware($httpResponse, $permissionModel, $cache, Mockery::mock(StdoutLoggerInterface::class));
    }

    private function makeRequest(string $method, string $uri): Request
    {
        $factory = ApplicationContext::getContainer()->get(DispatcherFactory::class);
        $dispatched = new Dispatched($factory->getDispatcher('http')->dispatch($method, $uri), 'http');

        return (new Request($method, new Uri($uri)))
            ->withAttribute(Dispatched::class, $dispatched);
    }
}
