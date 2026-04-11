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

use MonkeysLegion\Logger\Formatter\FormatterInterface;
use MonkeysLegion\Logger\Formatter\LineFormatter;
use MonkeysLegion\Logger\LogLevel;
use MonkeysLegion\Logger\LogRecord;
use MonkeysLegion\Logger\Processor\ProcessorInterface;

/**
 * Base handler with level filtering, formatter, and processor pipeline.
 */
abstract class AbstractHandler implements HandlerInterface
{
    /** @var list<ProcessorInterface> */
    private array $processors = [];

    private FormatterInterface $formatter;

    public function __construct(
        private readonly LogLevel $minLevel = LogLevel::Debug,
        ?FormatterInterface $formatter = null,
    ) {
        $this->formatter = $formatter ?? new LineFormatter();
    }

    public function handles(LogLevel $level): bool
    {
        return $level->meetsThreshold($this->minLevel);
    }

    public function handle(LogRecord $record): bool
    {
        if (!$this->handles($record->level)) {
            return false;
        }

        // Run processors
        foreach ($this->processors as $processor) {
            $record = $processor($record);
        }

        // Format
        $record = $record->withFormatted($this->formatter->format($record));

        // Write
        $this->write($record);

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
        // Default no-op; subclasses override for resource cleanup.
    }

    /**
     * Add a processor to this handler.
     */
    public function pushProcessor(ProcessorInterface $processor): static
    {
        $this->processors[] = $processor;
        return $this;
    }

    /**
     * Set the formatter.
     */
    public function setFormatter(FormatterInterface $formatter): static
    {
        $this->formatter = $formatter;
        return $this;
    }

    public function getFormatter(): FormatterInterface
    {
        return $this->formatter;
    }

    public function getMinLevel(): LogLevel
    {
        return $this->minLevel;
    }

    /**
     * Write the formatted log record to the destination.
     */
    abstract protected function write(LogRecord $record): void;
}
