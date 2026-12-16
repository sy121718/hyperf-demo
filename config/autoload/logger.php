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
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;

use function Hyperf\Support\env;

return [
    // 默认通道
    'default' => env('LOG_CHANNEL', 'default'),

    'channels' => [
        // 应用主日志
        // 按天轮转（hyperf-Y-m-d.log），保留 LOG_MAX_FILES 天——
        // StreamHandler 无轮转，生产环境会让单文件无限增长
        'default' => [
            'handler' => [
                'class' => RotatingFileHandler::class,
                'constructor' => [
                    'filename' => BASE_PATH . '/runtime/logs/hyperf.log',
                    'maxFiles' => (int) env('LOG_MAX_FILES', 14),
                    'level' => Level::fromName((string) env('LOG_LEVEL', 'Debug')),
                ],
            ],
            'formatter' => [
                'class' => LineFormatter::class,
                'constructor' => [
                    'format' => null,
                    'dateFormat' => 'Y-m-d H:i:s',
                    'allowInlineLineBreaks' => true,
                ],
            ],
        ],

        // SQL 日志独立成文件，便于单独开关与切割。
        // 按天轮转（sql-Y-m-d.log），保留 LOG_SQL_MAX_FILES 天。
        // 查询统一以 Info 级别写入：级别设到 Info 之上即等于关闭 SQL 日志。
        'sql' => [
            'handler' => [
                'class' => RotatingFileHandler::class,
                'constructor' => [
                    'filename' => BASE_PATH . '/runtime/logs/sql.log',
                    'maxFiles' => (int) env('LOG_SQL_MAX_FILES', 14),
                    // 取值为 Monolog Level 名（Debug/Info/Notice/Warning/Error/...）
                    'level' => Level::fromName((string) env('LOG_SQL_LEVEL', 'Debug')),
                ],
            ],
            'formatter' => [
                'class' => LineFormatter::class,
                'constructor' => [
                    'format' => null,
                    'dateFormat' => 'Y-m-d H:i:s',
                    'allowInlineLineBreaks' => true,
                ],
            ],
        ],
    ],
];
