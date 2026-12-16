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

namespace App\Exception\Handler;

use App\Exception\BusinessException;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\ExceptionHandler\ExceptionHandler;
use Hyperf\HttpMessage\Exception\HttpException;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Hyperf\RateLimit\Exception\RateLimitException;
use Hyperf\Validation\ValidationException;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

class AppExceptionHandler extends ExceptionHandler
{
    public function __construct(protected StdoutLoggerInterface $logger)
    {
    }

    public function handle(Throwable $throwable, ResponseInterface $response): ResponseInterface
    {
        $this->stopPropagation();

        $code = 500;
        $message = '服务器内部错误';
        $data = null;
        // 失败一律返回真实 HTTP 状态码：调用方按状态码走错误分支，
        // 同时仍可从响应体读取 code/message 展示细节，两边口径一致
        $httpStatus = 200;

        if ($throwable instanceof BusinessException) {
            $code = $throwable->getCode() ?: 400;
            // 业务码约定落在 400-599（paramError 已按该口径收敛），
            // 越界值兜底 500，避免发出非法状态码
            $httpStatus = $code = ($code >= 400 && $code <= 599) ? $code : 500;
            $message = $throwable->getMessage();
        } elseif ($throwable instanceof ValidationException) {
            $httpStatus = $code = 422;
            $message = '数据验证失败';
            $data = $throwable->errors();
        } elseif ($throwable instanceof InvalidArgumentException) {
            $code = $throwable->getCode() ?: 400;
            $httpStatus = $code = ($code >= 400 && $code <= 599) ? $code : 500;
            $message = $throwable->getMessage();
        } elseif ($throwable instanceof HttpException) {
            // 路由未命中 / 方法不允许，需返回真实 HTTP 状态，否则调用方无法区分
            $httpStatus = $code = $throwable->getStatusCode();
            $message = match ($code) {
                404 => '请求的资源不存在',
                405 => '请求方法不允许',
                default => $throwable->getMessage() ?: '请求异常',
            };
        } elseif ($throwable instanceof RateLimitException) {
            // 限流触发：返回真实 429，前端可据此提示稍后再试
            $httpStatus = $code = 429;
            $message = '请求过于频繁，请稍后再试';
        } else {
            // 未捕获异常：真实 500，与 body.code 口径一致（E 轮遗漏，
            // 冒烟时发现 HTTP 200 + body 500 会让按状态码分支的客户端误判）
            $httpStatus = 500;
            $this->logger->error(sprintf('%s[%s] in %s', $throwable->getMessage(), $throwable->getLine(), $throwable->getFile()));
            $this->logger->error($throwable->getTraceAsString());
        }

        $body = json_encode([
            'success' => false,
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE);

        // json_encode 失败（如消息里混入非法 UTF-8）时兜底为固定 JSON，
        // 好过把 false 当响应体发出去
        if ($body === false) {
            $body = '{"success":false,"code":500,"message":"服务器内部错误","data":null}';
        }

        return $response
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withStatus($httpStatus)
            ->withBody(new SwooleStream($body));
    }

    public function isValid(Throwable $throwable): bool
    {
        return true;
    }
}
