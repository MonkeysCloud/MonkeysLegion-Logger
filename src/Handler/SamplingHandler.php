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
 * NOVEL: Probabilistic sampling handler.
 *
 * Only passes through a percentage of log records. Essential for
 * high-throughput production servers where full debug logging
 * would be too expensive but you still want a statistical sample.
 *
 * Example: SamplingHandler($inner, sampleRate: 0.01) → logs 1% of records.
 */
final class SamplingHandler implements HandlerInterface
{
    /**
     * @param HandlerInterface $handler    The inner handler.
     * @param float            $sampleRate Probability (0.0–1.0) of passing a record through.
     */
    public function __construct(
        private readonly HandlerInterface $handler,
        private readonly float            $sampleRate = 0.1,
    ) {
        if ($sampleRate < 0.0 || $sampleRate > 1.0) {
            throw new \InvalidArgumentException(
                "Sample rate must be between 0.0 and 1.0, got {$sampleRate}",
            );
        }
    }

    public function handle(LogRecord $record): bool
    {
        // Always pass through error-level and above
        if ($record->level->isError()) {
            return $this->handler->handle($record);
        }

        // Probabilistic sampling for lower levels
        if ((mt_rand(1, 10000) / 10000) <= $this->sampleRate) {
            return $this->handler->handle($record);
        }

        return false;
    }

    public function handles(LogLevel $level): bool
    {
        return $this->handler->handles($level);
    }

    public function handleBatch(array $records): void
    {
        foreach ($records as $record) {
            $this->handle($record);
        }
    }

    public function close(): void
    {
        $this->handler->close();
    }
}
