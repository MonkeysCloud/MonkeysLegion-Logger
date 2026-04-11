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

namespace MonkeysLegion\Logger;

use Psr\Log\LoggerInterface as PsrLoggerInterface;

/**
 * Extended PSR-3 logger interface with v2-specific features.
 *
 * Adds context stacking, immutable context, channel access, and metrics.
 */
interface LoggerInterface extends PsrLoggerInterface
{
    /**
     * Get the channel name for this logger.
     */
    public function channel(): string;

    /**
     * Push a context array onto the stack. All subsequent log records
     * will include this context until popContext() is called.
     *
     * @param array<string, mixed> $context
     */
    public function pushContext(array $context): void;

    /**
     * Pop the most recently pushed context from the stack.
     *
     * @return array<string, mixed> The popped context, or empty array.
     */
    public function popContext(): array;

    /**
     * Return a new logger instance with the given context permanently merged.
     *
     * @param array<string, mixed> $context
     */
    public function withContext(array $context): static;

    /**
     * Get the current log metrics.
     */
    public function getMetrics(): LogMetrics;

    /**
     * Flush and close all handlers.
     */
    public function close(): void;
}
