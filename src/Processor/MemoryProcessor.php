<?php

declare(strict_types=1);

/**
 * MonkeysLegion Logger v2
 *
 * @package   MonkeysLegion\Logger
 * @author    MonkeysCloud <jorge@monkeyscloud.com>
 * @license   MIT
 *
 * @requires  PHP 8.4
 */

namespace MonkeysLegion\Logger\Processor;

use MonkeysLegion\Logger\LogRecord;

/**
 * Adds current and peak memory usage to extra.
 */
final class MemoryProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly bool $realUsage   = true,
        private readonly bool $formatBytes = true,
    ) {}

    public function __invoke(LogRecord $record): LogRecord
    {
        $usage = memory_get_usage($this->realUsage);
        $peak  = memory_get_peak_usage($this->realUsage);

        return $record->withExtra([
            'memory_usage' => $this->formatBytes ? $this->format($usage) : $usage,
            'memory_peak'  => $this->formatBytes ? $this->format($peak) : $peak,
        ]);
    }

    private function format(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        $value = (float) $bytes;

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return round($value, 2) . ' ' . $units[$index];
    }
}
