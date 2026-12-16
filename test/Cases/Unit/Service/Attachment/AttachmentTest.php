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

namespace HyperfTest\Cases\Unit\Service\Attachment;

use App\Dto\Attachment\AttachmentRequest;
use App\Exception\BusinessException;
use App\Model\Attachment\SysAttachmentModel;
use App\Service\Attachment\Delete;
use App\Service\Attachment\GetList;
use App\Service\Attachment\Upload;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Database\Query\Builder as QueryBuilder;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @internal
 */
#[Internal]
#[CoversNothing]
class AttachmentTest extends TestCase
{
    /** 删除用例的落盘根目录 */
    private string $rootDir = BASE_PATH . '/runtime/test-attachment-delete';

    protected function setUp(): void
    {
        $this->clearDir($this->rootDir);
        mkdir($this->rootDir . '/uploads/20261216', 0755, true);

        $config = container()->get(ConfigInterface::class);
        $config->set('server.settings.document_root', $this->rootDir);
        $config->set('attachment.storage_dir', 'uploads');
    }

    protected function tearDown(): void
    {
        $this->clearDir($this->rootDir);
        Mockery::close();
    }

    public function testUploadSuccess(): void
    {
        $request = AttachmentRequest::fromArray([
            'file_name' => 'test.jpg',
            'file_path' => '/uploads/test.jpg',
            'file_size' => 1024,
            'file_type' => 'image',
            'mime_type' => 'image/jpeg',
        ]);

        $created = Mockery::mock(stdClass::class);
        $created->id = 1;
        $created->shouldReceive('toArray')->andReturn(['id' => 1, 'file_name' => 'test.jpg']);

        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('create')->once()->andReturn($created);

        $result = (new Upload($model))->handle($request);

        $this->assertSame(1, $result['id']);
    }

    public function testUploadDefaultsStorageTypeAndStatus(): void
    {
        $captured = null;
        $created = Mockery::mock(stdClass::class);
        $created->id = 1;
        $created->shouldReceive('toArray')->andReturn(['id' => 1]);

        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('create')->once()->withArgs(function (array $data) use (&$captured) {
            $captured = $data;
            return true;
        })->andReturn($created);

        (new Upload($model))->handle(AttachmentRequest::fromArray([
            'file_name' => 'a.txt',
            'file_path' => '/tmp/a.txt',
            'file_size' => 3,
            'file_type' => 'txt',
        ]));

        $this->assertSame('local', $captured['storage_type']);
        $this->assertSame(1, $captured['status']);
    }

    public function testDeleteSuccess(): void
    {
        $attachment = $this->mockAttachment(null, null);

        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('findOrNotFound')->with(1, '附件')->andReturn($attachment);

        $this->assertTrue($this->makeDelete($model)->handle(AttachmentRequest::fromArray(['id' => 1])));
    }

    public function testDeleteNotFound(): void
    {
        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('findOrNotFound')
            ->andThrow(new BusinessException(404, '附件不存在'));

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(404);
        $this->makeDelete($model)->handle(AttachmentRequest::fromArray(['id' => 999]));
    }

    public function testDeleteRemovesLocalFileUnderStorageDir(): void
    {
        $relativePath = 'uploads/20261216/abc123.png';
        $absolutePath = $this->rootDir . '/' . $relativePath;
        file_put_contents($absolutePath, 'png-bytes');

        $attachment = $this->mockAttachment('local', $relativePath);

        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('findOrNotFound')->andReturn($attachment);

        // 无其它同路径记录：exists 返回 false，文件应被删除
        $query = Mockery::mock(QueryBuilder::class);
        $query->shouldReceive('where')->with('file_path', $relativePath)->andReturnSelf();
        $query->shouldReceive('where')->with('storage_type', 'local')->andReturnSelf();
        $query->shouldReceive('exists')->andReturn(false);
        $model->shouldReceive('where')->with('file_path', $relativePath)->andReturn($query);

        $this->makeDelete($model)->handle(AttachmentRequest::fromArray(['id' => 1]));

        $this->assertFileDoesNotExist($absolutePath);
    }

    public function testDeleteKeepsFileOutsideStorageDir(): void
    {
        // 旧的元数据登记行：file_path 是任意外部路径，不在存储目录内，不动它
        $externalPath = $this->rootDir . '/legacy/external.txt';
        mkdir(dirname($externalPath), 0755, true);
        file_put_contents($externalPath, 'keep-me');

        $attachment = $this->mockAttachment('local', 'legacy/external.txt');

        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('findOrNotFound')->andReturn($attachment);

        $this->makeDelete($model)->handle(AttachmentRequest::fromArray(['id' => 1]));

        $this->assertFileExists($externalPath);
    }

    public function testDeleteKeepsNonLocalStorageFile(): void
    {
        // storage_type 非 local（如 oss）：磁盘上没有对应文件，跳过清理
        $attachment = $this->mockAttachment('oss', 'uploads/20261216/abc123.png');

        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('findOrNotFound')->andReturn($attachment);

        $this->assertTrue($this->makeDelete($model)->handle(AttachmentRequest::fromArray(['id' => 1])));
    }

    public function testDeleteKeepsFileSharedByOtherRecords(): void
    {
        // MD5 去重：同内容上传共享物理文件。删掉一条记录后仍有同路径记录时，
        // 文件不能 unlink，否则存活记录的图片会 404
        $relativePath = 'uploads/20261216/shared123.png';
        $absolutePath = $this->rootDir . '/' . $relativePath;
        file_put_contents($absolutePath, 'shared-bytes');

        $attachment = $this->mockAttachment('local', $relativePath);

        $model = Mockery::mock(SysAttachmentModel::class);
        $model->shouldReceive('findOrNotFound')->andReturn($attachment);

        // 删除后仍有一条同路径记录存活：exists 返回 true
        $query = Mockery::mock(QueryBuilder::class);
        $query->shouldReceive('where')->with('file_path', $relativePath)->andReturnSelf();
        $query->shouldReceive('where')->with('storage_type', 'local')->andReturnSelf();
        $query->shouldReceive('exists')->andReturn(true);
        $model->shouldReceive('where')->with('file_path', $relativePath)->andReturn($query);

        $this->makeDelete($model)->handle(AttachmentRequest::fromArray(['id' => 1]));

        $this->assertFileExists($absolutePath, '共享文件应保留');
    }

    public function testGetListClassExists(): void
    {
        $this->assertTrue(class_exists(GetList::class));
    }

    /**
     * 构造带指定属性的附件模型部分 mock.
     */
    private function mockAttachment(?string $storageType, ?string $filePath): SysAttachmentModel
    {
        $attachment = Mockery::mock(SysAttachmentModel::class)->makePartial();
        $attachment->shouldReceive('delete')->once()->andReturn(true);

        if ($storageType !== null) {
            $attachment->storage_type = $storageType;
        }
        if ($filePath !== null) {
            $attachment->file_path = $filePath;
        }

        return $attachment;
    }

    private function makeDelete(SysAttachmentModel $model): Delete
    {
        return new Delete(
            $model,
            container()->get(ConfigInterface::class),
            Mockery::mock(StdoutLoggerInterface::class),
        );
    }

    private function clearDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->clearDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
