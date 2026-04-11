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

use MonkeysLegion\Logger\Handler\HandlerInterface;
use MonkeysLegion\Logger\Processor\ProcessorInterface;

/**
 * MonkeysLegion Logger v2 — Main Logger.
 *
 * PSR-3 compliant with context stacking, metrics, and processor pipeline.
 * Zero magic, DI-first, PHP 8.4 native.
 */
final class Logger implements LoggerInterface
{
    private LogMetrics $metrics;

    /** @var list<array<string, mixed>> Context stack */
    private array $contextStack = [];

    /** @var array<string, mixed> Permanent merged context */
    private array $permanentContext = [];

    /**
     * @param list<HandlerInterface>  $handlers
     * @param list<ProcessorInterface> $processors
     */
    public function __construct(
        private readonly array  $handlers   = [],
        private readonly array  $processors = [],
        private readonly string $channelName = 'app',
        array $context = [],
    ) {
        $this->metrics = new LogMetrics();
        $this->permanentContext = $context;
    }

    // ── PSR-3 Level Methods ───────────────────────────────────

    public function emergency(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Emergency, (string) $message, $context);
    }

    public function alert(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Alert, (string) $message, $context);
    }

    public function critical(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Critical, (string) $message, $context);
    }

    public function error(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Error, (string) $message, $context);
    }

    public function warning(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Warning, (string) $message, $context);
    }

    public function notice(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Notice, (string) $message, $context);
    }

    public function info(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Info, (string) $message, $context);
    }

    public function debug(string|\Stringable $message, array $context = []): void
    {
        $this->addRecord(LogLevel::Debug, (string) $message, $context);
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if ($level instanceof LogLevel) {
            $logLevel = $level;
        } elseif (is_string($level)) {
            $logLevel = LogLevel::fromPsr3($level);
        } else {
            throw new \Psr\Log\InvalidArgumentException(
                sprintf('Log level must be a string or LogLevel enum, %s given.', get_debug_type($level)),
            );
        }

        $this->addRecord($logLevel, (string) $message, $context);
    }

    // ── Extended Interface ────────────────────────────────────

    public function channel(): string
    {
        return $this->channelName;
    }

    public function pushContext(array $context): void
    {
        $this->contextStack[] = $context;
    }

    public function popContext(): array
    {
        return array_pop($this->contextStack) ?? [];
    }

    public function withContext(array $context): static
    {
        return new self(
            handlers:    $this->handlers,
            processors:  $this->processors,
            channelName: $this->channelName,
            context:     [...$this->permanentContext, ...$context],
        );
    }

    public function getMetrics(): LogMetrics
    {
        return $this->metrics;
    }

    public function close(): void
    {
        foreach ($this->handlers as $handler) {
            $handler->close();
        }
    }

    // ── Core ──────────────────────────────────────────────────

    /**
     * Build a LogRecord, run processors, dispatch to handlers.
     */
    private function addRecord(LogLevel $level, string $message, array $context): void
    {
        // Merge context: permanent → stack → call-site
        $mergedContext = $this->permanentContext;
        foreach ($this->contextStack as $stackContext) {
            $mergedContext = [...$mergedContext, ...$stackContext];
        }
        $mergedContext = [...$mergedContext, ...$context];

        // Normalize exceptions
        if (isset($mergedContext['exception']) && $mergedContext['exception'] instanceof \Throwable) {
            $mergedContext['exception'] = $this->formatThrowable($mergedContext['exception']);
        }

        $record = new LogRecord(
            level:   $level,
            message: $message,
            context: $mergedContext,
            channel: $this->channelName,
        );

        // Run processors
        foreach ($this->processors as $processor) {
            $record = $processor($record);
        }

        // Track metrics
        $this->metrics->record($level);

        // Dispatch to handlers
        foreach ($this->handlers as $handler) {
            if ($handler->handles($level)) {
                try {
                    $handler->handle($record);
                } catch (\Throwable) {
                    // Never let a logging failure crash the application.
                    // Silently continue to the next handler.
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatThrowable(\Throwable $e, int $depth = 0): array
    {
        $data = [
            'class'   => $e::class,
            'message' => $e->getMessage(),
            'code'    => $e->getCode(),
            'file'    => $e->getFile() . ':' . $e->getLine(),
            'trace'   => $this->formatTrace($e),
        ];

        if ($e->getPrevious() !== null && $depth < 10) {
            $data['previous'] = $this->formatThrowable($e->getPrevious(), $depth + 1);
        }

        return $data;
    }

    /**
     * @return list<string>
     */
    private function formatTrace(\Throwable $e): array
    {
        $lines = [];
        foreach ($e->getTrace() as $i => $frame) {
            $file     = $frame['file'] ?? 'unknown';
            $line     = $frame['line'] ?? 0;
            $class    = $frame['class'] ?? '';
            $type     = $frame['type'] ?? '';
            $function = $frame['function'];

            $lines[] = "#{$i} {$file}:{$line} {$class}{$type}{$function}()";
            if ($i >= 15) {
                $remaining = count($e->getTrace()) - 16;
                if ($remaining > 0) {
                    $lines[] = "... {$remaining} more frames";
                }
                break;
            }
        }
        return $lines;
    }
}
