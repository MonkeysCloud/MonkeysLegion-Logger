<?php

declare(strict_types=1);

namespace MonkeysLegion\Logger\Handler;

use MonkeysLegion\Logger\LogLevel;
use MonkeysLegion\Logger\LogRecord;

/**
 * No-op handler for testing or disabling logging.
 */
final class NullHandler implements HandlerInterface
{
    public function handle(LogRecord $record): bool
    {
        return true; // Always "handles" — discards silently
    }

    public function handles(LogLevel $level): bool
    {
        return true;
    }

    public function handleBatch(array $records): void
    {
        // No-op
    }

    public function close(): void
    {
        // No-op
    }
}
