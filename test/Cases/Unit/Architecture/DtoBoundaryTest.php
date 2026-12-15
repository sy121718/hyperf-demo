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

namespace HyperfTest\Cases\Unit\Architecture;

use App\Dto\BaseRequestDto;
use FilesystemIterator;
use Hyperf\HttpServer\Router\DispatcherFactory;
use Hyperf\HttpServer\Router\Handler;
use HyperfTest\Cases\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionMethod;
use ReflectionNamedType;
use RegexIterator;
use SplFileInfo;

/**
 * DTO 边界守护测试：把「进出业务层必须走 DTO」变成机器强制的纪律。
 *
 * 六条规则：
 *  R1 路由处理器要么无参，要么全部参数都是 BaseRequestDto 子类；
 *  R2 控制器里禁止再出现 ->route(...) 手工取路由参数；
 *  R3 控制器调用 Action 的 handle() 时，第一个实参只能是空或裸变量
 *     （禁止 (int) $request->id、$request->x ?? 默认值 这类现场拆解）；
 *  R4 success() 的第一个实参只能是 null、内联 Response:: 调用、
 *     或同文件内由 Response:: 赋值过来的变量；
 *  R5 控制器引用的 Action，其 handle() 第一个参数必须缺席或是 DTO
 *     （ACTION_EXCEPTIONS 里的跨模块聚合/批量入口除外）；
 *  R6 控制器与 DTO 目录禁止 use App\Model（模型只归业务层碰）。
 *
 * R4 的「变量来源」检查是文件级的启发式：只要同文件存在
 * `$x = ...Response::...;` 即放行，不做方法级作用域分析——
 * 守护测试的目的是拦住裸数组出口，不是做完整数据流分析。
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class DtoBoundaryTest extends TestCase
{
    /**
     * 允许 handle() 第一参不是 DTO 的 Action（FQCN）.
     *
     * - Dashboard 两个聚合 Action：入参是 Gate 产出的权限码数组，不面向前端请求；
     * - Permission 两个批量 Action：入参是 DTO 数组（批量入口，元素仍是 DTO）。
     */
    private const ACTION_EXCEPTIONS = [
        'App\Service\Dashboard\GetOverview',
        'App\Service\Dashboard\GetActivity',
        'App\Service\Permission\BatchCreate',
        'App\Service\Permission\BatchUpdate',
    ];

    public function testRouteHandlersInjectRequestDto(): void
    {
        $routes = $this->collectRoutes();
        $this->assertGreaterThan(80, count($routes), '路由数量异常偏少，路由注册可能没生效');

        $violations = [];
        foreach ($routes as [$httpMethod, $path, $callback]) {
            if (! str_contains($callback, '@')) {
                continue; // 闭包路由不在本规则范围
            }
            [$class, $method] = explode('@', $callback, 2);
            if (! class_exists($class) || ! method_exists($class, $method)) {
                continue; // 由 RouteDefinitionTest 负责
            }

            $reflection = new ReflectionMethod($class, $method);
            foreach ($reflection->getParameters() as $param) {
                $type = $param->getType();
                $typeName = $type instanceof ReflectionNamedType ? $type->getName() : null;
                if ($typeName !== null && is_subclass_of($typeName, BaseRequestDto::class)) {
                    continue;
                }
                $violations[] = sprintf(
                    '%s %s -> %s 参数 $%s 类型为 %s，应为 BaseRequestDto 子类或无参',
                    $httpMethod,
                    $path,
                    $callback,
                    $param->getName(),
                    $typeName ?? 'mixed'
                );
            }
        }

        $this->assertSame([], $violations, "R1 违规（路由处理器未注入请求 DTO）：\n" . implode("\n", $violations));
    }

    public function testControllersDoNotReadRouteParamsManually(): void
    {
        $violations = [];
        foreach ($this->controllerSources() as [$file, $src]) {
            if (preg_match_all('/->route\s*\(/', $src, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[0] as $hit) {
                    $text = (string) $hit[0];
                    $offset = (int) $hit[1];
                    $violations[] = sprintf('%s:%d %s', $this->rel($file), $this->lineOf($src, $offset), $text);
                }
            }
        }

        $this->assertSame([], $violations, "R2 违规（控制器手工取路由参数，应改为注入请求 DTO）：\n" . implode("\n", $violations));
    }

    public function testHandleFirstArgumentIsPlainVariable(): void
    {
        $violations = [];
        foreach ($this->controllerSources() as [$file, $src]) {
            foreach ($this->findCalls($src, '->handle') as [$args, $offset]) {
                $first = trim($args[0] ?? '');
                if ($first === '' || preg_match('/^\$[A-Za-z_]\w*$/', $first)) {
                    continue;
                }
                $violations[] = sprintf('%s:%d handle(%s)', $this->rel($file), $this->lineOf($src, $offset), implode(', ', $args));
            }
        }

        $this->assertSame([], $violations, "R3 违规（handle() 第一参不是裸变量，应在 DTO 内取参）：\n" . implode("\n", $violations));
    }

    public function testSuccessPayloadGoesThroughResponseDto(): void
    {
        $violations = [];
        foreach ($this->controllerSources() as [$file, $src]) {
            foreach ($this->findCalls($src, '->success') as [$args, $offset]) {
                $first = trim($args[0] ?? '');
                if ($first === 'null' || str_contains($first, 'Response::')) {
                    continue;
                }
                if (preg_match('/^\$[A-Za-z_]\w*$/', $first)
                    && preg_match('/' . preg_quote($first, '/') . '\s*=\s*[^;]*Response::[^;]*;/', $src)) {
                    // 文件级启发式：同文件存在该变量由 Response:: 赋值的语句即放行
                    continue;
                }
                $violations[] = sprintf(
                    '%s:%d success(%s...)',
                    $this->rel($file),
                    $this->lineOf($src, $offset),
                    mb_substr($first, 0, 60)
                );
            }
        }

        $this->assertSame([], $violations, "R4 违规（success() 出口未走响应 DTO）：\n" . implode("\n", $violations));
    }

    public function testActionHandlesAcceptRequestDto(): void
    {
        $violations = [];
        foreach ($this->controllerSources() as [$file, $src]) {
            $aliasMap = $this->serviceAliasMap($src);

            if (preg_match_all('/container\(\)->get\(\s*([A-Za-z_][\w\\\]*)::class\s*\)/', $src, $m, PREG_OFFSET_CAPTURE)) {
                foreach ($m[1] as $hit) {
                    $ref = (string) $hit[0];
                    $offset = (int) $hit[1];
                    $fqcn = $this->resolveServiceClass($ref, $aliasMap);
                    if ($fqcn === null) {
                        $violations[] = sprintf('%s:%d 无法解析 Action 引用 %s', $this->rel($file), $this->lineOf($src, $offset), $ref);
                        continue;
                    }
                    if (! class_exists($fqcn)) {
                        $violations[] = sprintf('%s:%d Action 类不存在 %s', $this->rel($file), $this->lineOf($src, $offset), $fqcn);
                        continue;
                    }
                    if (! method_exists($fqcn, 'handle')) {
                        continue; // 非 Action 的普通服务类（如 Gate）
                    }

                    $method = new ReflectionMethod($fqcn, 'handle');
                    $params = $method->getParameters();
                    if ($params === []) {
                        continue; // 无参 Action 合规
                    }
                    if (in_array($fqcn, self::ACTION_EXCEPTIONS, true)) {
                        continue;
                    }
                    $type = $params[0]->getType();
                    $typeName = $type instanceof ReflectionNamedType ? $type->getName() : null;
                    if ($typeName !== null && is_subclass_of($typeName, BaseRequestDto::class)) {
                        continue;
                    }
                    $violations[] = sprintf(
                        '%s:%d 引用 %s，其 handle() 第一参为 %s',
                        $this->rel($file),
                        $this->lineOf($src, $offset),
                        $fqcn,
                        $typeName ?? 'mixed'
                    );
                }
            }
        }

        $this->assertSame([], $violations, "R5 违规（Action handle() 未接收请求 DTO）：\n" . implode("\n", $violations));
    }

    public function testControllersAndDtoDoNotTouchModels(): void
    {
        $violations = [];
        foreach (['app/Controller', 'app/Dto'] as $dir) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(BASE_PATH . '/' . $dir, FilesystemIterator::SKIP_DOTS)
            );
            foreach (new RegexIterator($iterator, '/\.php$/') as $path) {
                /** @var SplFileInfo $path */
                $src = (string) file_get_contents($path->getPathname());
                if (preg_match_all('/^use\s+App\\\Model\\\[\w\\\]+;/m', $src, $m, PREG_OFFSET_CAPTURE)) {
                    foreach ($m[0] as $hit) {
                        $text = (string) $hit[0];
                        $offset = (int) $hit[1];
                        $violations[] = sprintf('%s:%d %s', $this->rel($path->getPathname()), $this->lineOf($src, $offset), $text);
                    }
                }
            }
        }

        $this->assertSame([], $violations, "R6 违规（控制器/DTO 直接引用模型）：\n" . implode("\n", $violations));
    }

    /**
     * 扫描全部控制器源码，返回 [相对路径, 源码] 列表.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function controllerSources(): array
    {
        $result = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(BASE_PATH . '/app/Controller', FilesystemIterator::SKIP_DOTS)
        );
        foreach (new RegexIterator($iterator, '/\.php$/') as $file) {
            /** @var SplFileInfo $file */
            $src = (string) file_get_contents($file->getPathname());
            $result[] = [$file->getPathname(), $src];
        }

        $this->assertGreaterThanOrEqual(15, count($result), '控制器文件数量异常偏少，扫描可能失效');
        return $result;
    }

    /**
     * 找出 `$src` 中所有 `->NAME(...)` 调用，返回 [实参列表, 偏移量].
     *
     * 实参按顶层逗号切分，括号配对扫描，支持多行与嵌套调用。
     *
     * @return array<int, array{0: array<int, string>, 1: int}>
     */
    private function findCalls(string $src, string $needle): array
    {
        $result = [];
        $offset = 0;
        while (($pos = strpos($src, $needle, $offset)) !== false) {
            $open = $pos + strlen($needle);
            while ($open < strlen($src) && preg_match('/\s/', $src[$open])) {
                ++$open;
            }
            if (($src[$open] ?? '') !== '(') {
                $offset = $open;
                continue;
            }

            $args = $this->extractArgs($src, $open);
            if ($args !== null) {
                $result[] = [$args, $pos];
            }
            $offset = $open + 1;
        }

        return $result;
    }

    /**
     * 从 `$src[$open]`（'(' 处）做括号配对，返回顶层实参列表；未闭合返回 null.
     *
     * @return null|array<int, string>
     */
    private function extractArgs(string $src, int $open): ?array
    {
        $depth = 0;
        $args = [];
        $current = '';
        $quote = null;

        for ($i = $open, $len = strlen($src); $i < $len; ++$i) {
            $ch = $src[$i];

            if ($quote !== null) {
                $current .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $current .= $src[++$i];
                    continue;
                }
                if ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($ch === "'" || $ch === '"') {
                $quote = $ch;
                $current .= $ch;
                continue;
            }
            if ($ch === '(') {
                ++$depth;
                if ($depth > 1) {
                    $current .= $ch;
                }
                continue;
            }
            if ($ch === ')') {
                --$depth;
                if ($depth === 0) {
                    $args[] = $current;
                    return $args;
                }
                $current .= $ch;
                continue;
            }
            if ($ch === ',' && $depth === 1) {
                $args[] = $current;
                $current = '';
                continue;
            }
            $current .= $ch;
        }

        return null;
    }

    /**
     * 解析控制器源码中 `use App\Service\...` 的别名表：短名 => 完整前缀.
     *
     * @return array<string, string>
     */
    private function serviceAliasMap(string $src): array
    {
        $map = [];
        if (preg_match_all('/^use\s+(App\\\Service\\\[\w\\\]+)(?:\s+as\s+([A-Za-z_]\w*))?;/m', $src, $m)) {
            foreach ($m[1] as $i => $fq) {
                $short = $m[2][$i] !== '' ? $m[2][$i] : substr($fq, (int) strrpos($fq, '\\') + 1);
                $map[$short] = $fq;
            }
        }
        return $map;
    }

    /**
     * 把 `Alias\Sub` 形式的引用解析为 FQCN；无法解析返回 null.
     */
    private function resolveServiceClass(string $ref, array $aliasMap): ?string
    {
        $segments = explode('\\', $ref);
        $head = $segments[0];

        if ($head === 'App') {
            return $ref;
        }
        if (isset($aliasMap[$head])) {
            array_shift($segments);
            $rest = implode('\\', $segments);
            return $rest === '' ? $aliasMap[$head] : $aliasMap[$head] . '\\' . $rest;
        }

        return null;
    }

    /**
     * 取出所有路由，统一成 [HTTP 方法, 路径, 回调] 三元组（与 RouteDefinitionTest 同口径）.
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function collectRoutes(): array
    {
        $data = (new DispatcherFactory())->getRouter('http')->getData();
        $result = [];

        foreach ($data as $chunks) {
            if (! is_array($chunks)) {
                continue;
            }
            foreach ($chunks as $httpMethod => $chunk) {
                if (! is_array($chunk)) {
                    continue;
                }
                foreach ($chunk as $item) {
                    if ($item instanceof Handler) {
                        if (is_string($item->callback)) {
                            $result[] = [(string) $httpMethod, $item->route, $item->callback];
                        }
                        continue;
                    }
                    foreach ((array) ($item['routeMap'] ?? []) as $entry) {
                        $handler = $entry[0] ?? null;
                        if ($handler instanceof Handler && is_string($handler->callback)) {
                            $result[] = [(string) $httpMethod, $handler->route, $handler->callback];
                        }
                    }
                }
            }
        }

        return $result;
    }

    private function lineOf(string $src, int $offset): int
    {
        return substr_count(substr($src, 0, $offset), "\n") + 1;
    }

    private function rel(string $path): string
    {
        return preg_replace('#^' . preg_quote(BASE_PATH . '/', '/') . '#', '', $path) ?? $path;
    }
}
