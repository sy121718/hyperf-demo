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

namespace HyperfTest\Cases\Unit\Dto;

use App\Dto\Attachment\AttachmentRequest;
use FastRoute\Dispatcher;
use Hyperf\Context\Context;
use Hyperf\Context\RequestContext;
use Hyperf\Context\ResponseContext;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\ValidatorInterface;
use Hyperf\HttpMessage\Server\Request as PsrRequest;
use Hyperf\HttpMessage\Server\Response as PsrResponse;
use Hyperf\HttpServer\Router\Dispatched;
use Hyperf\HttpServer\Router\Handler;
use Hyperf\Testing\HttpMessage\Upload\UploadedFile;
use Hyperf\Validation\ValidationException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * attachment/upload-file 路由动作的 DTO 规则守护.
 *
 * 只覆盖规则选择与文件字段的校验行为；
 * 落盘、嗅探等 Action 行为见 UploadFileTest。
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class AttachmentUploadFileRuleTest extends TestCase
{
    private string $tmpFile;

    protected function setUp(): void
    {
        parent::setUp();
        ResponseContext::set(new PsrResponse());

        $this->tmpFile = tempnam(sys_get_temp_dir(), 'hyperf-attach-rule-');
        file_put_contents($this->tmpFile, str_repeat('x', 2048));

        container()->get(ConfigInterface::class)->set('attachment.max_size', 10 * 1024 * 1024);
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpFile);
        RequestContext::set(new PsrRequest('GET', '/'));
        parent::tearDown();
    }

    public function testUploadFileRulesSelectFileFieldOnly(): void
    {
        $dto = $this->makeRequest();

        $rules = $dto->rules();

        $this->assertSame(['file', 'category_id'], array_keys($rules));
        // 元数据登记分支的字段不应串到文件上传场景
        $this->assertArrayNotHasKey('file_name', $rules);
        $this->assertArrayNotHasKey('file_path', $rules);
    }

    public function testValidUploadPassesAndHydratesCategoryId(): void
    {
        $dto = $this->makeRequest($this->uploadedFile(), ['category_id' => '3']);

        $dto->validateResolved();

        $this->assertSame(3, $dto->category_id);
    }

    public function testMissingFileFieldFailsValidation(): void
    {
        $dto = $this->makeRequest(null);

        $this->expectException(ValidationException::class);
        $dto->validateResolved();
    }

    public function testOversizedFileFailsValidation(): void
    {
        container()->get(ConfigInterface::class)->set('attachment.max_size', 1024);

        $dto = $this->makeRequest($this->uploadedFile());

        $this->expectException(ValidationException::class);
        $dto->validateResolved();
    }

    private function uploadedFile(): UploadedFile
    {
        return new UploadedFile($this->tmpFile, 2048, UPLOAD_ERR_OK, 'report.pdf', 'application/pdf');
    }

    /**
     * 构造带 uploadFile 路由上下文的 DTO.
     *
     * @param array<string, mixed> $body
     */
    private function makeRequest(?UploadedFile $file = null, array $body = []): AttachmentRequest
    {
        $psrRequest = new PsrRequest('POST', '/api/attachment/upload-file');
        $psrRequest = $psrRequest->withParsedBody($body);
        if ($file !== null) {
            $psrRequest = $psrRequest->withUploadedFiles(['file' => $file]);
        }
        $psrRequest = $psrRequest->withAttribute(
            Dispatched::class,
            new Dispatched([
                Dispatcher::FOUND,
                new Handler('App\Controller\System\AttachmentController@uploadFile', '/api/attachment/upload-file'),
                [],
            ])
        );
        RequestContext::set($psrRequest);

        /** @var AttachmentRequest $dto */
        $dto = container()->get(AttachmentRequest::class);
        $dto->clearStoredParsedData();
        Context::destroy(spl_object_hash($dto) . ':' . ValidatorInterface::class);

        return $dto;
    }
}
