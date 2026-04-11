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
 * Buffers log records in memory and flushes to a wrapped handler.
 *
 * Useful for deferring disk I/O until the end of a request or
 * when a buffer limit is reached.
 */
final class BufferHandler implements HandlerInterface
{
    /** @var list<LogRecord> */
    private array $buffer = [];

    /**
     * @param HandlerInterface $handler        The inner handler to flush to.
     * @param int              $bufferLimit    Max records to buffer (0 = unlimited).
     * @param bool             $flushOnOverflow Flush when limit is reached vs. discard.
     * @param bool             $flushOnShutdown Auto-flush remaining records on PHP shutdown.
     */
    public function __construct(
        private readonly HandlerInterface $handler,
        private readonly int             $bufferLimit    = 0,
        private readonly bool            $flushOnOverflow = true,
        bool                             $flushOnShutdown = true,
    ) {
        if ($flushOnShutdown) {
            register_shutdown_function($this->flush(...));
        }
    }

    public function handle(LogRecord $record): bool
    {
        $this->buffer[] = $record;

        if ($this->bufferLimit > 0 && count($this->buffer) > $this->bufferLimit) {
            if ($this->flushOnOverflow) {
                $this->flush();
            } else {
                // Discard oldest
                array_shift($this->buffer);
            }
        }

        return true;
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

    public function flush(): void
    {
        $this->handler->handleBatch($this->buffer);
        $this->buffer = [];
    }

    public function close(): void
    {
        $this->flush();
        $this->handler->close();
    }

    /**
     * Get buffered record count.
     */
    public int $count {
        get => count($this->buffer);
    }

    /**
     * Get buffered records (for inspection/testing).
     *
     * @return list<LogRecord>
     */
    public function getBuffer(): array
    {
        return $this->buffer;
    }

    /**
     * Clear the buffer without flushing.
     */
    public function clear(): void
    {
        $this->buffer = [];
    }
}
