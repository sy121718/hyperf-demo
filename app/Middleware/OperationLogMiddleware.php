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

namespace App\Middleware;

use App\Job\RecordOperationLogJob;
use Hyperf\AsyncQueue\Driver\DriverFactory;
use Hyperf\Context\Context;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\HttpServer\Router\Dispatched;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * 操作日志中间件：记录认证组内全部写请求.
 *
 * 读端（日志列表、概览「今日操作」、活跃度排行）早已就位，但写端一直没有
 * 调用方，两张日志表长期空转。这里在中间件层统一接线：
 *
 * - 只记录 POST/PUT/PATCH/DELETE 等写方法，GET/HEAD/OPTIONS 跳过
 * - operation 优先取 PermissionMiddleware 解析后写入 Context 的权限码，
 *   字典没有登记的路由兜底为「METHOD 路由 pattern」
 * - 成败按响应体 success 字段判定（失败响应同时携带真实 HTTP 状态码，
 *   但 body 字段信息更完整，仍为判定依据），失败原因写入 content；
 *   控制器抛出的异常在重抛前也会被记录
 * - 日志经队列异步落库：请求路径只做一次 Redis 推送，写库由消费进程
 *   完成，慢 INSERT 不再拖住业务响应
 * - 推送失败只打告警，不影响业务响应（日志允许丢，业务不能停）
 */
class OperationLogMiddleware implements MiddlewareInterface
{
    /** 无需记录的幂等方法 */
    private const SKIP_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(
        protected DriverFactory $driverFactory,
        protected StdoutLoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $method = strtoupper($request->getMethod());
        if (in_array($method, self::SKIP_METHODS, true)) {
            return $handler->handle($request);
        }

        $start = microtime(true);

        try {
            $response = $handler->handle($request);
        } catch (Throwable $e) {
            // 控制器抛出的异常会先经过这里，再被全局异常处理器转换；记录后原样重抛
            $this->record($request, $method, $start, 0, $e->getMessage());
            throw $e;
        }

        [$ok, $message] = $this->judgeResult($response);
        $this->record($request, $method, $start, $ok ? 1 : 0, $ok ? null : ($message !== '' ? $message : null));

        return $response;
    }

    /**
     * 判定本次请求成败.
     *
     * 优先看响应体的 success 字段（携带失败消息，信息比状态码完整）；
     * 非 JSON 响应（如文件下载）退化为按状态码判定——业务失败现已返回
     * 真实 HTTP 状态码，该退化路径同样成立。
     *
     * @return array{0: bool, 1: string} [是否成功, 失败消息]
     */
    private function judgeResult(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true);
        if (is_array($decoded) && array_key_exists('success', $decoded)) {
            return [(bool) $decoded['success'], (string) ($decoded['message'] ?? '')];
        }

        return [$response->getStatusCode() < 400, ''];
    }

    /**
     * 推送一条操作日志进队列；失败只告警，不向上抛.
     */
    private function record(ServerRequestInterface $request, string $method, float $start, int $result, ?string $content): void
    {
        try {
            $operation = Context::get('resolved_perm_code');
            if (! is_string($operation) || $operation === '') {
                $operation = $method . ' ' . PermissionMiddleware::resolveApiPath($request);
            }

            $parsedBody = $request->getParsedBody();

            // 消费进程里没有请求 Context，RecordOperation 原本从 Context
            // 兜底的字段必须在这里带全（见 RecordOperationLogJob 类注释）
            $authUser = Context::get('auth_user');
            $adminId = is_array($authUser) ? (int) ($authUser['id'] ?? 0) : 0;
            $userAgent = $request->getHeaderLine('User-Agent');

            $this->driverFactory->get('default')->push(new RecordOperationLogJob([
                'operation' => $operation,
                'service_method' => $this->resolveHandlerName($request),
                'request_data' => is_array($parsedBody) ? $this->maskPasswords($parsedBody) : null,
                'result' => $result,
                'content' => $content,
                'execution_time' => (int) round((microtime(true) - $start) * 1000),
                'admin_id' => $adminId,
                'create_by' => $adminId > 0 ? $adminId : null,
                'api_path' => $request->getUri()->getPath(),
                'http_method' => $method,
                'ip' => clientIp($request),
                'user_agent' => $userAgent !== '' ? $userAgent : null,
            ]));
        } catch (Throwable $e) {
            $this->logger->warning(sprintf(
                '操作日志入队失败: %s [%s %s]',
                $e->getMessage(),
                $method,
                $request->getUri()->getPath()
            ));
        }
    }

    /**
     * 取路由处理器的控制器@方法名，便于日志定位.
     */
    private function resolveHandlerName(ServerRequestInterface $request): ?string
    {
        $dispatched = $request->getAttribute(Dispatched::class);
        if ($dispatched instanceof Dispatched && $dispatched->handler !== null) {
            $callback = $dispatched->handler->callback;
            return is_string($callback) ? $callback : null;
        }

        return null;
    }

    /**
     * 密码类字段脱敏，避免明文密码进入日志.
     *
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function maskPasswords(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->maskPasswords($value);
            } elseif (stripos((string) $key, 'password') !== false) {
                $data[$key] = '******';
            }
        }

        return $data;
    }
}
