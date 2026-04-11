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
use MonkeysLegion\Logger\LogLevel;
use MonkeysLegion\Logger\LogRecord;

/**
 * ANSI-colored console output handler.
 *
 * Writes to stderr (default) or stdout with per-level color coding.
 */
final class ConsoleHandler extends AbstractHandler
{
    /** @var array<string, string> Level → ANSI color code */
    private const array COLOR_MAP = [
        'emergency' => "\033[97;41m",  // White on Red
        'alert'     => "\033[31;1m",   // Bold Red
        'critical'  => "\033[31m",     // Red
        'error'     => "\033[91m",     // Light Red
        'warning'   => "\033[33m",     // Yellow
        'notice'    => "\033[36m",     // Cyan
        'info'      => "\033[32m",     // Green
        'debug'     => "\033[90m",     // Gray
    ];

    private const string RESET = "\033[0m";

    /** @var resource */
    private readonly mixed $output;

    /** @var bool Whether the stream is a php:// wrapper */
    private readonly bool $isPhpStream;

    public function __construct(
        LogLevel $minLevel = LogLevel::Debug,
        ?FormatterInterface $formatter = null,
        private readonly bool $colorize = true,
        string $stream = 'php://stderr',
    ) {
        parent::__construct($minLevel, $formatter);

        $this->isPhpStream = str_starts_with($stream, 'php://');

        $resource = fopen($stream, 'w');
        if ($resource === false) {
            throw new \RuntimeException("Cannot open console stream: {$stream}");
        }
        $this->output = $resource;
    }

    protected function write(LogRecord $record): void
    {
        $line = $record->formatted;

        if ($this->colorize) {
            $color = self::COLOR_MAP[$record->level->value] ?? '';
            $line  = $color . $line . self::RESET;
        }

        fwrite($this->output, $line . PHP_EOL);
    }

    public function close(): void
    {
        if (!$this->isPhpStream && is_resource($this->output)) {
            fclose($this->output);
        }
    }
}
