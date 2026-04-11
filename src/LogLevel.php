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

/**
 * Type-safe log level enum with priority and classification.
 *
 * Replaces PSR-3 string constants with a PHP 8.4 backed enum.
 * Priority is ascending: Debug=0 → Emergency=7.
 */
enum LogLevel: string
{
    case Debug     = 'debug';
    case Info      = 'info';
    case Notice    = 'notice';
    case Warning   = 'warning';
    case Error     = 'error';
    case Critical  = 'critical';
    case Alert     = 'alert';
    case Emergency = 'emergency';

    /**
     * Numeric priority (higher = more severe).
     */
    public function priority(): int
    {
        return match ($this) {
            self::Debug     => 0,
            self::Info      => 1,
            self::Notice    => 2,
            self::Warning   => 3,
            self::Error     => 4,
            self::Critical  => 5,
            self::Alert     => 6,
            self::Emergency => 7,
        };
    }

    /**
     * Whether this level represents an error condition (>= Error).
     */
    public function isError(): bool
    {
        return $this->priority() >= self::Error->priority();
    }

    /**
     * Uppercase label for display.
     */
    public function label(): string
    {
        return strtoupper($this->value);
    }

    /**
     * Syslog severity mapping (RFC 5424).
     */
    public function syslogSeverity(): int
    {
        return match ($this) {
            self::Emergency => LOG_EMERG,
            self::Alert     => LOG_ALERT,
            self::Critical  => LOG_CRIT,
            self::Error     => LOG_ERR,
            self::Warning   => LOG_WARNING,
            self::Notice    => LOG_NOTICE,
            self::Info      => LOG_INFO,
            self::Debug     => LOG_DEBUG,
        };
    }

    /**
     * Whether this level meets the given minimum threshold.
     */
    public function meetsThreshold(self $minLevel): bool
    {
        return $this->priority() >= $minLevel->priority();
    }

    /**
     * Parse a PSR-3 string level into the enum.
     *
     * @throws \InvalidArgumentException On unknown level.
     */
    public static function fromPsr3(string $level): self
    {
        return match (strtolower($level)) {
            'debug', 'trace'                    => self::Debug,
            'info', 'information'               => self::Info,
            'notice', 'note'                    => self::Notice,
            'warning', 'warn'                   => self::Warning,
            'error', 'err'                      => self::Error,
            'critical', 'crit', 'fatal'         => self::Critical,
            'alert'                             => self::Alert,
            'emergency', 'emerg', 'panic'       => self::Emergency,
            default => throw new \InvalidArgumentException("Unknown log level: {$level}"),
        };
    }
}
