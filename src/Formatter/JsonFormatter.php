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

namespace MonkeysLegion\Logger\Formatter;

use MonkeysLegion\Logger\LogRecord;

/**
 * Structured JSON formatter for ELK/Datadog/CloudWatch.
 *
 * Outputs one JSON object per line (JSON Lines format).
 */
final class JsonFormatter implements FormatterInterface
{
    public function __construct(
        private readonly bool $prettyPrint       = false,
        private readonly bool $includeStacktrace = true,
    ) {}

    public function format(LogRecord $record): string
    {
        $data = [
            'datetime' => $record->datetime,
            'channel'  => $record->channel,
            'level'    => $record->level->value,
            'message'  => $record->message,
        ];

        if ($record->context !== []) {
            $data['context'] = $this->normalizeContext($record->context);
        }

        if ($record->extra !== []) {
            $data['extra'] = $record->extra;
        }

        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;
        if ($this->prettyPrint) {
            $flags |= JSON_PRETTY_PRINT;
        }

        return json_encode($data, $flags);
    }

    public function formatBatch(array $records): string
    {
        $lines = [];
        foreach ($records as $record) {
            $lines[] = $this->format($record);
        }
        return implode(PHP_EOL, $lines);
    }

    /**
     * Normalize context for JSON serialization.
     *
     * @return array<string, mixed>
     */
    private function normalizeContext(array $context): array
    {
        $normalized = [];

        foreach ($context as $key => $value) {
            if ($value instanceof \Throwable) {
                $normalized[$key] = $this->normalizeException($value);
            } elseif (is_object($value)) {
                $normalized[$key] = $value instanceof \Stringable
                    ? (string) $value
                    : $value::class . '@' . spl_object_id($value);
            } elseif (is_resource($value)) {
                $normalized[$key] = sprintf('resource(%s)', get_resource_type($value));
            } else {
                $normalized[$key] = $value;
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeException(\Throwable $e, int $depth = 0): array
    {
        $data = [
            'class'   => $e::class,
            'message' => $e->getMessage(),
            'code'    => $e->getCode(),
            'file'    => $e->getFile() . ':' . $e->getLine(),
        ];

        if ($this->includeStacktrace) {
            $data['trace'] = $this->formatTrace($e);
        }

        if ($e->getPrevious() !== null && $depth < 10) {
            $data['previous'] = $this->normalizeException($e->getPrevious(), $depth + 1);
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
                $lines[] = '... ' . (count($e->getTrace()) - 16) . ' more frames';
                break;
            }
        }
        return $lines;
    }
}
