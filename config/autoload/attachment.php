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
use function Hyperf\Support\env;

/*
 * 附件真实文件上传配置.
 *
 * 文件落盘在 document_root（public/）下的 storage_dir 子目录，
 * 由 StaticAssetMiddleware 直出（带 Cache-Control；Swoole 静态直出
 * 已关闭，见 config/autoload/server.php）。
 */
return [
    // 单文件大小上限（字节），可用 env 覆盖；DTO 校验与 Action 复核共用同一来源
    'max_size' => (int) env('UPLOAD_MAX_SIZE', 10 * 1024 * 1024),

    // 存储根目录（相对 document_root）
    'storage_dir' => 'uploads',

    // 扩展名白名单 => 文件类型分类。键必须小写，值写入 sys_attachment.file_type
    'allowed_extensions' => [
        'jpg' => 'image',
        'jpeg' => 'image',
        'png' => 'image',
        'gif' => 'image',
        'webp' => 'image',
        'bmp' => 'image',
        'pdf' => 'document',
        'doc' => 'document',
        'docx' => 'document',
        'xls' => 'document',
        'xlsx' => 'document',
        'ppt' => 'document',
        'pptx' => 'document',
        'csv' => 'document',
        'txt' => 'document',
        'md' => 'document',
        'zip' => 'archive',
        'rar' => 'archive',
        '7z' => 'archive',
        'tar' => 'archive',
        'gz' => 'archive',
        'mp3' => 'audio',
        'wav' => 'audio',
        'flac' => 'audio',
        'mp4' => 'video',
        'mov' => 'video',
        'avi' => 'video',
        'mkv' => 'video',
    ],
];
