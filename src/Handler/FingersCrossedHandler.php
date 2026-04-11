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
 * FingersCrossed handler — Symfony-inspired "black box" recorder.
 *
 * Buffers all log records in memory. When a record reaching the
 * activation level arrives, the entire buffer is flushed to the
 * inner handler — giving full debug context for production errors.
 *
 * If no activation-level record arrives, the buffer is discarded,
 * preventing unnecessary disk I/O for successful requests.
 */
final class FingersCrossedHandler implements HandlerInterface
{
    /** @var list<LogRecord> */
    private array $buffer = [];

    private bool $activated = false;

    /**
     * @param HandlerInterface $handler         The inner handler to flush to.
     * @param LogLevel         $activationLevel Level that triggers the flush.
     * @param int              $bufferSize      Max buffer size (0 = unlimited).
     */
    public function __construct(
        private readonly HandlerInterface $handler,
        private readonly LogLevel         $activationLevel = LogLevel::Error,
        private readonly int              $bufferSize      = 0,
    ) {}

    public function handle(LogRecord $record): bool
    {
        if ($this->activated) {
            // After activation, pass through directly
            return $this->handler->handle($record);
        }

        $this->buffer[] = $record;

        // Enforce buffer limit
        if ($this->bufferSize > 0 && count($this->buffer) > $this->bufferSize) {
            array_shift($this->buffer);
        }

        // Check activation
        if ($record->level->meetsThreshold($this->activationLevel)) {
            $this->activate();
        }

        return true;
    }

    public function handles(LogLevel $level): bool
    {
        // Always accept — we buffer everything
        return true;
    }

    public function handleBatch(array $records): void
    {
        foreach ($records as $record) {
            $this->handle($record);
        }
    }

    public function close(): void
    {
        // Discard buffer if never activated
        $this->buffer = [];
        $this->handler->close();
    }

    /**
     * Whether the handler has been activated (has flushed).
     */
    public bool $isActivated {
        get => $this->activated;
    }

    /**
     * Manually activate and flush the buffer.
     */
    public function activate(): void
    {
        $this->activated = true;
        $this->handler->handleBatch($this->buffer);
        $this->buffer = [];
    }

    /**
     * Reset to non-activated state.
     */
    public function reset(): void
    {
        $this->activated = false;
        $this->buffer    = [];
    }
}
