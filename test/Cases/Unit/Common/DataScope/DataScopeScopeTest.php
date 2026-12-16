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

namespace HyperfTest\Cases\Unit\Common\DataScope;

use App\Common\Model\Scope\DataScopeScope;
use App\Common\Utils\DataScope\DataScopeResolver;
use App\Model\Notify\NoticeModel;
use Hyperf\Database\Model\Builder;
use Mockery;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Internal;
use PHPUnit\Framework\TestCase;

/**
 * 全局作用域把求值结果注入查询构建器，条件一律带表名前缀.
 *
 * @internal
 */
#[Internal]
#[CoversNothing]
class DataScopeScopeTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        // 还原容器解析，避免 mock 泄漏到其他用例
        container()->unbind(DataScopeResolver::class);
        parent::tearDown();
    }

    public function testScopeInjectsQualifiedConditions(): void
    {
        $resolver = Mockery::mock(DataScopeResolver::class);
        $resolver->shouldReceive('conditionsFor')->with('notice')->once()->andReturn([
            ['create_by', 'in', [3]],
            ['status', 'not_in', [0]],
        ]);
        container()->set(DataScopeResolver::class, $resolver);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldReceive('where')->with('notice.create_by', 'in', [3])->once();
        $builder->shouldReceive('where')->with('notice.status', 'not_in', [0])->once();

        (new DataScopeScope())->apply($builder, new NoticeModel());

        // 期望由 Mockery::close() 统一断言
        $this->addToAssertionCount(1);
    }

    public function testScopeWithoutConditionsAddsNothing(): void
    {
        $resolver = Mockery::mock(DataScopeResolver::class);
        $resolver->shouldReceive('conditionsFor')->with('notice')->once()->andReturn([]);
        container()->set(DataScopeResolver::class, $resolver);

        $builder = Mockery::mock(Builder::class);
        $builder->shouldNotReceive('where');

        (new DataScopeScope())->apply($builder, new NoticeModel());

        $this->addToAssertionCount(1);
    }

    public function testNoticeModelRegistersScopeOnBoot(): void
    {
        // 挂 DataScoped 的模型首次 boot 时必须注册全局作用域，
        // 否则规则配了也不会生效（静默失败）
        $model = new NoticeModel();

        $this->assertTrue($model->hasGlobalScope(DataScopeScope::class));
    }
}
