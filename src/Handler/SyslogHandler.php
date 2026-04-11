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
 * Writes log records to the system log via syslog().
 */
final class SyslogHandler extends AbstractHandler
{
    private bool $opened = false;

    public function __construct(
        private readonly string $ident    = 'monkeyslegion',
        private readonly int    $facility = LOG_USER,
        LogLevel $minLevel = LogLevel::Debug,
        ?FormatterInterface $formatter = null,
    ) {
        parent::__construct($minLevel, $formatter);
    }

    protected function write(LogRecord $record): void
    {
        if (!$this->opened) {
            openlog($this->ident, LOG_PID, $this->facility);
            $this->opened = true;
        }

        syslog($record->level->syslogSeverity(), $record->formatted);
    }

    public function close(): void
    {
        if ($this->opened) {
            closelog();
            $this->opened = false;
        }
    }
}
