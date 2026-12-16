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

use Hyperf\Contract\ConfigInterface;
use Hyperf\HttpServer\Contract\ResponseInterface as HttpResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * 静态资源直出,补缓存头.
 *
 * Swoole 的 enable_static_handler 在 PHP 管线之前直出,带不了 Cache-Control。
 * 而三个目录的缓存语义都是稳定的:
 * - /assets/、/admin/assets/ 是构建产物,文件名含内容 hash;
 * - /uploads/ 是附件,落盘文件名为内容 MD5,同 URL 即同内容。
 * 因此关闭 Swoole 直出,改由本中间件统一输出并下发 immutable 缓存头。
 *
 * 越权防护:realpath 解析后必须仍落在前缀对应目录内,
 * `../` 回溯(如 /assets/../.env)一律放行给后续管线。
 */
class StaticAssetMiddleware implements MiddlewareInterface
{
    /** 前缀 => document_root 下的基准目录,realpath  containment 校验用 */
    private const PREFIX_BASES = [
        '/assets/' => '/assets',
        '/admin/assets/' => '/admin/assets',
        '/uploads/' => '/uploads',
    ];

    /** 扩展名 -> Content-Type;未收录的一律 application/octet-stream */
    private const MIME_TYPES = [
        // 前端构建产物
        'js' => 'text/javascript',
        'mjs' => 'text/javascript',
        'css' => 'text/css',
        'map' => 'application/json',
        'json' => 'application/json',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'bmp' => 'image/bmp',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
        // 附件白名单(见 config/autoload/attachment.php)
        'pdf' => 'application/pdf',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'csv' => 'text/csv',
        'txt' => 'text/plain',
        'md' => 'text/markdown',
        'zip' => 'application/zip',
        'rar' => 'application/vnd.rar',
        '7z' => 'application/x-7z-compressed',
        'tar' => 'application/x-tar',
        'gz' => 'application/gzip',
        'mp3' => 'audio/mpeg',
        'wav' => 'audio/wav',
        'flac' => 'audio/flac',
        'mp4' => 'video/mp4',
        'mov' => 'video/quicktime',
        'avi' => 'video/x-msvideo',
        'mkv' => 'video/x-matroska',
    ];

    public function __construct(
        private readonly HttpResponse $response,
        private readonly ConfigInterface $config,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $handler->handle($request);
        }

        $path = rawurldecode($request->getUri()->getPath());
        $prefix = $this->matchPrefix($path);
        if ($prefix === null) {
            return $handler->handle($request);
        }

        $documentRoot = (string) $this->config->get('server.settings.document_root', '');
        $real = realpath($documentRoot . $path);

        // 文件不存在,或 realpath 逃出前缀基准目录(../ 回溯)都交给后续管线
        if ($real === false
            || ! str_starts_with($real, $documentRoot . self::PREFIX_BASES[$prefix] . DIRECTORY_SEPARATOR)
            || ! is_file($real)
        ) {
            return $handler->handle($request);
        }

        // HEAD 只回头部;Content-Length 两种方法都按真实文件大小给
        $body = $request->getMethod() === 'HEAD' ? '' : (string) file_get_contents($real);
        $extension = strtolower(pathinfo($real, PATHINFO_EXTENSION));

        return $this->response->raw($body)
            ->withHeader('Content-Type', self::MIME_TYPES[$extension] ?? 'application/octet-stream')
            ->withHeader('Content-Length', (string) filesize($real))
            // 文件名即内容指纹,改内容必换名,一年 immutable 安全
            ->withHeader('Cache-Control', 'public, max-age=31536000, immutable');
    }

    /**
     * 命中受管前缀时返回该前缀,否则 null.
     */
    private function matchPrefix(string $path): ?string
    {
        foreach (array_keys(self::PREFIX_BASES) as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return $prefix;
            }
        }

        return null;
    }
}
