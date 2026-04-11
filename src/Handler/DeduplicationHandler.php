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
 * Deduplication handler — suppresses repeated log entries.
 *
 * Tracks message fingerprints within a configurable time window.
 * Prevents alert fatigue from repeated identical log entries.
 */
final class DeduplicationHandler implements HandlerInterface
{
    /** @var array<string, float> fingerprint → last seen timestamp */
    private array $seen = [];

    /**
     * @param HandlerInterface $handler          The inner handler.
     * @param int              $deduplicationWindow Seconds to suppress duplicates.
     */
    public function __construct(
        private readonly HandlerInterface $handler,
        private readonly int              $deduplicationWindow = 60,
    ) {}

    public function handle(LogRecord $record): bool
    {
        $fingerprint = $this->fingerprint($record);
        $now         = microtime(true);

        // Check if we've seen this recently
        if (isset($this->seen[$fingerprint])) {
            $lastSeen = $this->seen[$fingerprint];
            if (($now - $lastSeen) < $this->deduplicationWindow) {
                return false; // Suppress duplicate
            }
        }

        $this->seen[$fingerprint] = $now;

        // Cleanup old entries periodically
        if (count($this->seen) > 1000) {
            $this->cleanup($now);
        }

        return $this->handler->handle($record);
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
        $this->seen = [];
        $this->handler->close();
    }

    /**
     * Generate a fingerprint from level + message.
     */
    private function fingerprint(LogRecord $record): string
    {
        return hash('xxh128', $record->level->value . ':' . $record->message);
    }

    /**
     * Remove expired entries from the seen map.
     */
    private function cleanup(float $now): void
    {
        $this->seen = array_filter(
            $this->seen,
            fn(float $ts) => ($now - $ts) < $this->deduplicationWindow,
        );
    }
}
