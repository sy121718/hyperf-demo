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

namespace App\Service\Attachment;

use App\Dto\Attachment\AttachmentRequest;
use App\Model\Attachment\SysAttachmentModel;
use Hyperf\Contract\ConfigInterface;
use Hyperf\HttpMessage\Upload\UploadedFile;
use RuntimeException;

/**
 * 真实文件上传（multipart，字段名 file）.
 *
 * 与只登记元数据的 Upload 区分开：本 Action 负责把文件流落盘到
 * document_root 下的存储目录，并把路径、哈希、尺寸写进 sys_attachment。
 *
 * 安全约束：
 * - 扩展名白名单见 config/autoload/attachment.php，不在表内直接拒绝；
 * - finfo 嗅探真实内容，拦截伪装成图片/文档的脚本（静态处理器虽不执行
 *   PHP，但拒绝掉更干净，也避免 .txt 里混 shell 代码被当文本下载）；
 * - 落盘文件名用内容 MD5 + 白名单扩展名，客户端文件名只入库展示，
 *   不参与路径拼接，杜绝路径穿越。
 *
 * 幂等性：同内容（MD5 相同）重复上传不会重复落盘，复用已有文件，
 * 但每次上传都会生成一条新的附件记录。
 */
class UploadFile
{
    /**
     * 内容嗅探结果命中这些前缀时拒绝：都是「可执行/脚本」类 MIME，
     * 正常不会以白名单扩展名出现，出现即视为伪装.
     */
    private const DENIED_MIME_PREFIXES = [
        'application/x-sh',
        'application/x-csh',
        'application/x-perl',
        'application/x-ruby',
        'application/x-php',
        'application/x-httpd-php',
        'application/x-shellscript',
        'application/x-msdownload',
        'application/x-msdos-program',
        'application/x-tcl',
        'text/x-php',
        'text/x-python',
        'text/x-perl',
        'text/x-shellscript',
        'text/x-script',
    ];

    public function __construct(
        protected SysAttachmentModel $attachmentModel,
        protected ConfigInterface $config,
    ) {
    }

    public function handle(AttachmentRequest $request): array
    {
        $file = $this->resolveFile($request);

        $originalName = $this->resolveOriginalName($file);
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExtensions = (array) $this->config->get('attachment.allowed_extensions', []);
        $fileType = $allowedExtensions[$extension] ?? null;

        if ($fileType === null) {
            paramError($extension === '' ? '文件缺少扩展名，无法识别类型' : "不支持的文件类型：.{$extension}");
        }

        $this->assertSize($file);

        $tmpPath = $file->getPathname();
        if (! is_file($tmpPath)) {
            paramError('上传的临时文件已失效，请重新上传');
        }

        $mimeType = $this->sniffMimeType($tmpPath);
        $this->assertNotScript($mimeType);

        $md5 = md5_file($tmpPath);
        $sha256 = hash_file('sha256', $tmpPath);
        if ($md5 === false || $sha256 === false) {
            throw new RuntimeException('计算文件哈希失败');
        }

        $storageDir = trim((string) $this->config->get('attachment.storage_dir', 'uploads'), '/');
        $relativePath = $storageDir . '/' . date('Ymd') . '/' . $md5 . '.' . $extension;
        $absolutePath = $this->documentRoot() . '/' . $relativePath;

        $this->store($file, $absolutePath);

        [$width, $height] = $fileType === 'image' ? $this->imageDimensions($absolutePath) : [null, null];

        $attachment = $this->attachmentModel->create([
            'category_id' => $request->category_id,
            'file_name' => basename($relativePath),
            'original_name' => $originalName,
            'file_path' => $relativePath,
            'file_size' => $file->getSize(),
            'file_type' => $fileType,
            // 以内容嗅探结果为准，客户端声明的 MIME 只作兜底
            'mime_type' => $mimeType ?? $file->getClientMediaType(),
            'storage_type' => 'local',
            'storage_path' => $relativePath,
            'url' => '/' . $relativePath,
            'md5' => $md5,
            'sha256' => $sha256,
            'width' => $width,
            'height' => $height,
            'status' => 1,
        ]);

        return $attachment->toArray();
    }

    /**
     * 取出 multipart 中的 file 字段.
     *
     * DTO 的 file 规则已保证字段存在且是有效上传实例，
     * 这里只兜底「字段名被改名」这类低级错误。
     */
    private function resolveFile(AttachmentRequest $request): UploadedFile
    {
        $file = $request->getUploadedFiles()['file'] ?? null;

        if (! $file instanceof UploadedFile) {
            paramError('缺少上传文件字段 file');
        }

        if ($file->getError() !== UPLOAD_ERR_OK) {
            paramError("文件上传失败（错误码 {$file->getError()}），请重新上传");
        }

        return $file;
    }

    /**
     * 客户端文件名清洗：去路径、限长，只用于入库展示.
     */
    private function resolveOriginalName(UploadedFile $file): string
    {
        $name = (string) $file->getClientFilename();
        // 部分浏览器会带完整路径，统一按 / 与 \ 取最后一段
        $name = basename(str_replace('\\', '/', $name));
        // original_name 列为 VARCHAR(255)，超长截断避免插入报错
        return mb_substr($name, 0, 255);
    }

    private function assertSize(UploadedFile $file): void
    {
        $size = $file->getSize();
        $maxSize = (int) $this->config->get('attachment.max_size', 10 * 1024 * 1024);

        if ($size <= 0) {
            paramError('上传文件为空');
        }

        if ($size > $maxSize) {
            paramError(sprintf('文件大小不能超过 %dMB', (int) ceil($maxSize / 1024 / 1024)));
        }
    }

    /**
     * finfo 嗅探真实 MIME，失败返回 null（不阻断上传）.
     */
    private function sniffMimeType(string $path): ?string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            return null;
        }

        // PHP 8.5 起 Finfo 是普通对象，无需 finfo_close（已废弃），由 GC 回收
        $mime = finfo_file($finfo, $path);

        return is_string($mime) && $mime !== '' ? $mime : null;
    }

    private function assertNotScript(?string $mimeType): void
    {
        if ($mimeType === null) {
            return;
        }

        foreach (self::DENIED_MIME_PREFIXES as $prefix) {
            if (str_starts_with($mimeType, $prefix)) {
                paramError('文件内容与扩展名不符（疑似脚本文件），已拒绝');
            }
        }
    }

    /**
     * 落盘：目标已存在（同 MD5 重复上传）时跳过移动，复用已有文件.
     */
    private function store(UploadedFile $file, string $absolutePath): void
    {
        $directory = dirname($absolutePath);

        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('创建上传目录失败：' . $directory);
        }

        if (! file_exists($absolutePath)) {
            $file->moveTo($absolutePath);
        }
    }

    /**
     * 图片尺寸；非图片或解析失败返回 [null, null].
     *
     * @return array{0: null|int, 1: null|int}
     */
    private function imageDimensions(string $path): array
    {
        $info = @getimagesize($path);

        if ($info === false) {
            return [null, null];
        }

        return [(int) $info[0], (int) $info[1]];
    }

    private function documentRoot(): string
    {
        return (string) $this->config->get('server.settings.document_root', BASE_PATH . '/public');
    }
}
