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
 * Template-based line formatter.
 *
 * Placeholders: {datetime}, {channel}, {level}, {message}, {context}, {extra}
 */
final class LineFormatter implements FormatterInterface
{
    private const string DEFAULT_FORMAT = '[{datetime}] [{channel}] {level}: {message} {context} {extra}';
    private const string DEFAULT_DATE_FORMAT = 'Y-m-d H:i:s.u';

    public function __construct(
        private readonly string $format     = self::DEFAULT_FORMAT,
        private readonly string $dateFormat = self::DEFAULT_DATE_FORMAT,
        private readonly bool   $allowInlineLineBreaks = false,
    ) {}

    public function format(LogRecord $record): string
    {
        $output = $this->format;

        $datetime = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $record->timestamp));
        $dateStr  = $datetime !== false
            ? $datetime->format($this->dateFormat)
            : date($this->dateFormat);

        $output = str_replace('{datetime}', $dateStr, $output);
        $output = str_replace('{channel}', $record->channel, $output);
        $output = str_replace('{level}', $record->level->label(), $output);
        $output = str_replace('{message}', $this->interpolateMessage($record->message, $record->context), $output);

        $contextStr = $record->context !== [] ? $this->stringify($record->context) : '';
        $extraStr   = $record->extra !== [] ? $this->stringify($record->extra) : '';

        $output = str_replace('{context}', $contextStr, $output);
        $output = str_replace('{extra}', $extraStr, $output);

        // Clean up trailing whitespace from empty placeholders
        $output = rtrim($output);

        if (!$this->allowInlineLineBreaks) {
            $output = str_replace(["\r\n", "\r", "\n"], ' ', $output);
        }

        return $output;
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
     * PSR-3 placeholder interpolation: {key} → value.
     */
    private function interpolateMessage(string $message, array $context): string
    {
        $replacements = [];
        foreach ($context as $key => $value) {
            if (is_string($key) && (is_scalar($value) || $value instanceof \Stringable)) {
                $replacements['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replacements);
    }

    /**
     * Convert array to a compact string representation.
     */
    private function stringify(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[]';
    }
}
