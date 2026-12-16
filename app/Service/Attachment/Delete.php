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
use Hyperf\Contract\StdoutLoggerInterface;

class Delete
{
    public function __construct(
        protected SysAttachmentModel $attachmentModel,
        protected ConfigInterface $config,
        protected StdoutLoggerInterface $logger,
    ) {
    }

    public function handle(AttachmentRequest $request): bool
    {
        $id = (int) $request->id;
        $attachment = $this->attachmentModel->findOrNotFound($id, '附件');

        $attachment->delete();

        $this->removeLocalFile($attachment);

        return true;
    }

    /**
     * 尽力清理本地物理文件.
     *
     * 只处理真实上传落盘的文件（file_path 在存储目录内）；
     * 旧的元数据登记行 file_path 可能是任意外部路径，不动。
     *
     * MD5 去重意味着同一天上传的相同内容共享同一个物理文件，
     * 删除记录前必须确认没有其它记录还在引用该路径，
     * 否则会把仍被引用的文件误删。本方法在 delete() 之后调用，
     * 此时再数同路径记录，剩下的都是「其它引用者」。
     */
    private function removeLocalFile(SysAttachmentModel $attachment): void
    {
        if ($attachment->storage_type !== 'local') {
            return;
        }

        $relativePath = (string) $attachment->file_path;
        $storageDir = trim((string) $this->config->get('attachment.storage_dir', 'uploads'), '/');

        if ($relativePath === '' || ! str_starts_with($relativePath, $storageDir . '/')) {
            return;
        }

        // 还有同路径的存活记录：文件被共享，不能删
        $stillReferenced = $this->attachmentModel
            ->where('file_path', $relativePath)
            ->where('storage_type', 'local')
            ->exists();
        if ($stillReferenced) {
            return;
        }

        $absolutePath = $this->documentRoot() . '/' . $relativePath;
        if (is_file($absolutePath) && ! @unlink($absolutePath)) {
            $this->logger->warning('附件物理文件删除失败: ' . $absolutePath);
        }
    }

    private function documentRoot(): string
    {
        return (string) $this->config->get('server.settings.document_root', BASE_PATH . '/public');
    }
}
