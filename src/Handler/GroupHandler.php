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
 * Dispatches log records to multiple handlers (replaces StackLogger).
 */
final class GroupHandler implements HandlerInterface
{
    /** @var list<HandlerInterface> */
    private readonly array $handlers;

    /**
     * @param list<HandlerInterface> $handlers
     */
    public function __construct(
        array $handlers,
        private readonly bool $bubble = true,
    ) {
        $this->handlers = $handlers;
    }

    public function handle(LogRecord $record): bool
    {
        $handled = false;

        foreach ($this->handlers as $handler) {
            if ($handler->handle($record)) {
                $handled = true;

                if (!$this->bubble) {
                    break;
                }
            }
        }

        return $handled;
    }

    public function handles(LogLevel $level): bool
    {
        foreach ($this->handlers as $handler) {
            if ($handler->handles($level)) {
                return true;
            }
        }

        return false;
    }

    public function handleBatch(array $records): void
    {
        foreach ($this->handlers as $handler) {
            $handler->handleBatch($records);
        }
    }

    public function close(): void
    {
        foreach ($this->handlers as $handler) {
            $handler->close();
        }
    }

    /**
     * Number of handlers in the group.
     */
    public int $count {
        get => count($this->handlers);
    }
}
