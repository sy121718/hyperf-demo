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
use Hyperf\AsyncQueue\Driver\RedisDriver;

/*
 * 异步队列配置（hyperf/async-queue）.
 *
 * enable=true 时服务启动会由 ConsumerManager 按池自动注册消费进程，
 * 无需在 processes.php 手写 ConsumerProcess。消费进程不断从 Redis
 * 取任务执行；Job 对象整体序列化进 Redis、消费端反序列化后调用
 * handle()，因此 Job 构造器只允许标量/数组，服务依赖在 handle()
 * 里用 container() 现取。
 *
 * 当前用途：操作日志异步落库（RecordOperationLogJob）、邮件即发
 * （SendPendingEmailJob，email:send-pending 定时任务保留作兜底）。
 */
return [
    'default' => [
        'enable' => true,
        'driver' => RedisDriver::class,
        // 复用默认 Redis 连接池，队列不单独建池
        'redis' => [
            'pool' => 'default',
        ],
        // 集群哈希标签写法；单节点下等价于 queue 前缀
        'channel' => '{queue}',
        // 消费轮询阻塞秒数
        'timeout' => 2,
        // 任务抛异常后的重试间隔
        'retry_seconds' => 5,
        // 单任务执行超时（秒）：邮件批任务最长可达
        // batch_limit × SMTP 超时（20 × 30s 量级），取 10s 会把正常
        // 长任务推进 timeout 队列；真正卡死由 SENDING 回收兜底
        'handle_timeout' => 600,
        // 两个消费进程：邮件投递可能卡在 SMTP 上，留一个进程继续消费操作日志
        'processes' => 2,
        'concurrent' => [
            'limit' => 10,
        ],
        // 0 表示不限单轮消费条数
        'max_messages' => 0,
    ],
];
