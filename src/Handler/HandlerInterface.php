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

namespace MonkeysLegion\Logger\Handler;

use MonkeysLegion\Logger\LogLevel;
use MonkeysLegion\Logger\LogRecord;

/**
 * Contract for log handlers.
 */
interface HandlerInterface
{
    /**
     * Handle a log record.
     *
     * @return bool True if the record was handled, false otherwise.
     */
    public function handle(LogRecord $record): bool;

    /**
     * Whether this handler handles the given log level.
     */
    public function handles(LogLevel $level): bool;

    /**
     * Handle a batch of records.
     *
     * @param list<LogRecord> $records
     */
    public function handleBatch(array $records): void;

    /**
     * Close the handler and release resources.
     */
    public function close(): void;
}
