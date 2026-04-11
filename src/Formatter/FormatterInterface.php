<?php

declare(strict_types=1);

namespace MonkeysLegion\Logger\Formatter;

use MonkeysLegion\Logger\LogRecord;

/**
 * Contract for log record formatters.
 */
interface FormatterInterface
{
    /**
     * Format a single log record into a string.
     */
    public function format(LogRecord $record): string;

    /**
     * Format a batch of log records.
     *
     * @param list<LogRecord> $records
     */
    public function formatBatch(array $records): string;
}
