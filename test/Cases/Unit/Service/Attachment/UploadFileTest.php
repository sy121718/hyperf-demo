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
use App\Service\Attachment\UploadFile;
use FastRoute\Dispatcher;
use Hyperf\Config\Config;
use Hyperf\Context\Context;
use Hyperf\Context\RequestContext;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\ValidatorInterface;
use Hyperf\HttpMessage\Server\Request as PsrRequest;
use Hyperf\HttpServer\Router\Dispatched;
use Hyperf\HttpServer\Router\Handler;
use Hyperf\Testing\HttpMessage\Upload\UploadedFile;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * 真实文件上传 Action 的行为测试.
 *
 * 落盘目录指到 runtime/ 下，与真实 public/uploads 隔离；
 * 模型用 Mockery 拦截，只验证写库数据与文件副作用。
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class UploadFileTest extends TestCase
{
    /** 测试落盘根目录（runtime/test-uploads-root） */
    private string $rootDir;

    /** 拒绝类用例不需要断言写库数据，挂一个空容器给 mockModel 引用 */
    private array $capturedSink = [];

    protected function setUp(): void
    {
        $this->rootDir = BASE_PATH . '/runtime/test-uploads-root';
        $this->clearDir($this->rootDir);

        $config = container()->get(ConfigInterface::class);
        $config->set('server.settings.document_root', $this->rootDir);
        $config->set('attachment.storage_dir', 'uploads');
        $config->set('attachment.max_size', 10 * 1024 * 1024);
    }

    protected function tearDown(): void
    {
        $this->clearDir($this->rootDir);
        Mockery::close();
        parent::tearDown();
    }

    public function testUploadPngWritesFileAndRecord(): void
    {
        // 1x1 透明 PNG，getimagesize 可解析出真实尺寸
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $file = $this->makeUpload($png, 'photo.png');

        $captured = [];
        $result = (new UploadFile($this->mockModel($captured), $this->config()))
            ->handle($this->makeRequest($file, ['category_id' => '2'], true));

        $this->assertSame(1, $result['id']);
        $this->assertSame('image', $captured['file_type']);
        $this->assertSame(2, $captured['category_id']);
        $this->assertSame(md5($png), $captured['md5']);
        $this->assertSame(hash('sha256', $png), $captured['sha256']);
        $this->assertSame(1, $captured['width']);
        $this->assertSame(1, $captured['height']);
        $this->assertSame('image/png', $captured['mime_type']);
        $this->assertSame('photo.png', $captured['original_name']);

        // 文件确实落盘，且路径与库记录一致
        $relative = $captured['file_path'];
        $this->assertStringStartsWith('uploads/', $relative);
        $this->assertFileExists($this->rootDir . '/' . $relative);
        $this->assertSame('/' . $relative, $captured['url']);
        $this->assertSame(file_get_contents($this->rootDir . '/' . $relative), $png);
    }

    public function testUploadRejectsDisallowedExtension(): void
    {
        $file = $this->makeUpload("MZ\x90\x00", 'setup.exe');

        $this->expectException(BusinessException::class);
        $this->expectExceptionCode(400);
        (new UploadFile($this->mockModel($this->capturedSink, false), $this->config()))
            ->handle($this->makeRequest($file));
    }

    public function testUploadRejectsEmptyFile(): void
    {
        $file = $this->makeUpload('', 'empty.txt', size: 0);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('上传文件为空');
        (new UploadFile($this->mockModel($this->capturedSink, false), $this->config()))
            ->handle($this->makeRequest($file));
    }

    public function testUploadRejectsOversizedFile(): void
    {
        $config = $this->config();
        $config->set('attachment.max_size', 10);

        $file = $this->makeUpload(str_repeat('a', 64), 'big.txt');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('文件大小不能超过');
        (new UploadFile($this->mockModel($this->capturedSink, false), $config))
            ->handle($this->makeRequest($file));
    }

    public function testUploadRejectsScriptDisguisedAsImage(): void
    {
        // 扩展名是 png，内容是 PHP 脚本：finfo 嗅探出 text/x-php 应拒绝
        $file = $this->makeUpload("<?php echo 'hello';\n", 'evil.png');

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('疑似脚本文件');
        (new UploadFile($this->mockModel($this->capturedSink, false), $this->config()))
            ->handle($this->makeRequest($file));
    }

    public function testUploadStripsClientPathFromOriginalName(): void
    {
        // 部分浏览器上传时携带完整路径，入库只保留最后一段
        $captured = [];
        $file = $this->makeUpload('hello world', 'note.txt');
        // getClientFilename 来自构造参数，这里换一种方式：直接伪造带路径的文件名
        $file = new UploadedFile($file->getPathname(), 11, UPLOAD_ERR_OK, 'C:\fakepath\note.txt', 'text/plain');

        (new UploadFile($this->mockModel($captured), $this->config()))
            ->handle($this->makeRequest($file));

        $this->assertSame('note.txt', $captured['original_name']);
    }

    public function testDuplicateContentReusesPhysicalFile(): void
    {
        $content = 'same content for dedup check';

        $first = $this->makeUpload($content, 'a.txt');
        $second = $this->makeUpload($content, 'b.txt');

        $capturedFirst = [];
        $capturedSecond = [];
        $action = new UploadFile($this->mockModel($capturedFirst), $this->config());
        $action->handle($this->makeRequest($first));

        $actionSecond = new UploadFile($this->mockModel($capturedSecond), $this->config());
        $actionSecond->handle($this->makeRequest($second));

        // 同内容同扩展名 => 同一落盘路径，第二个文件复用不覆盖
        $this->assertSame($capturedFirst['file_path'], $capturedSecond['file_path']);
        $this->assertFileExists($this->rootDir . '/' . $capturedFirst['file_path']);
        // 原始文件名各自保留
        $this->assertSame('a.txt', $capturedFirst['original_name']);
        $this->assertSame('b.txt', $capturedSecond['original_name']);
    }

    public function testUploadRejectsMissingFileField(): void
    {
        // 请求里没有任何上传文件：DTO 规则之外的兜底分支
        $request = $this->makeRequest(null);

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('缺少上传文件字段');
        (new UploadFile($this->mockModel($this->capturedSink, false), $this->config()))->handle($request);
    }

    /**
     * 构造带上传文件的请求 DTO（与 RequestValidationTest 同一套容器解析方式）.
     *
     * $validate 为 true 时补上路由上下文并执行校验回填，
     * category_id 等字段才会按属性类型转换写入 DTO。
     *
     * @param array<string, mixed> $body
     */
    private function makeRequest(?UploadedFile $file, array $body = [], bool $validate = false): AttachmentRequest
    {
        $psrRequest = new PsrRequest('POST', '/api/attachment/upload-file');
        $psrRequest = $psrRequest->withParsedBody($body);
        if ($file !== null) {
            $psrRequest = $psrRequest->withUploadedFiles(['file' => $file]);
        }
        if ($validate) {
            $psrRequest = $psrRequest->withAttribute(
                Dispatched::class,
                new Dispatched([
                    Dispatcher::FOUND,
                    new Handler('App\Controller\System\AttachmentController@uploadFile', '/api/attachment/upload-file'),
                    [],
                ])
            );
        }
        RequestContext::set($psrRequest);

        /** @var AttachmentRequest $dto */
        $dto = container()->get(AttachmentRequest::class);
        $dto->clearStoredParsedData();
        // DTO 是容器单例，spl_object_hash 恒定：不清掉上一个用例缓存的校验器，
        // validateResolved() 会直接复用旧结果
        Context::destroy(spl_object_hash($dto) . ':' . ValidatorInterface::class);

        if ($validate) {
            $dto->validateResolved();
        }

        return $dto;
    }

    private function makeUpload(string $content, string $clientName, ?int $size = null): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'hyperf-upload-test-');
        file_put_contents($tmp, $content);

        return new UploadedFile($tmp, $size ?? strlen($content), UPLOAD_ERR_OK, $clientName, null);
    }

    private function config(): Config
    {
        /** @var Config $config */
        return container()->get(ConfigInterface::class);
    }

    /**
     * 拦截 create() 的模型 mock：捕获写库数据并返回带 id 的假模型.
     *
     * 拒绝类用例走不到 create()，用 $expectCreate = false 免掉次数期望。
     *
     * @param array<string, mixed> $captured 引用，断言用
     */
    private function mockModel(array &$captured, bool $expectCreate = true): SysAttachmentModel
    {
        $created = Mockery::mock(stdClass::class);
        $created->id = 1;
        $created->shouldReceive('toArray')->andReturnUsing(function () use (&$captured) {
            return ['id' => 1] + $captured;
        });

        $model = Mockery::mock(SysAttachmentModel::class);
        $expectation = $model->shouldReceive('create')->withArgs(function (array $data) use (&$captured) {
            $captured = $data;
            return true;
        })->andReturn($created);

        if ($expectCreate) {
            $expectation->once();
        }

        return $model;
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
