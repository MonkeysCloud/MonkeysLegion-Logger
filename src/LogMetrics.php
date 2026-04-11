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
 * Log volume metrics with property hooks for computed stats.
 *
 * NOVEL: Not available in Laravel or Symfony. Tracks per-level
 * log counts for observability dashboards.
 */
final class LogMetrics
{
    private int $debugCount     = 0;
    private int $infoCount      = 0;
    private int $noticeCount    = 0;
    private int $warningCount   = 0;
    private int $errorCount     = 0;
    private int $criticalCount  = 0;
    private int $alertCount     = 0;
    private int $emergencyCount = 0;

    /**
     * Total number of log records processed.
     */
    public int $totalCount {
        get => $this->debugCount + $this->infoCount + $this->noticeCount
             + $this->warningCount + $this->errorCount + $this->criticalCount
             + $this->alertCount + $this->emergencyCount;
    }

    /**
     * Ratio of error-level (>= Error) records to total.
     */
    public float $errorRate {
        get {
            $total = $this->totalCount;
            if ($total === 0) {
                return 0.0;
            }
            $errors = $this->errorCount + $this->criticalCount
                    + $this->alertCount + $this->emergencyCount;
            return round($errors / $total, 4);
        }
    }

    /**
     * Record a log event.
     */
    public function record(LogLevel $level): void
    {
        match ($level) {
            LogLevel::Debug     => $this->debugCount++,
            LogLevel::Info      => $this->infoCount++,
            LogLevel::Notice    => $this->noticeCount++,
            LogLevel::Warning   => $this->warningCount++,
            LogLevel::Error     => $this->errorCount++,
            LogLevel::Critical  => $this->criticalCount++,
            LogLevel::Alert     => $this->alertCount++,
            LogLevel::Emergency => $this->emergencyCount++,
        };
    }

    /**
     * Get count for a specific level.
     */
    public function countFor(LogLevel $level): int
    {
        return match ($level) {
            LogLevel::Debug     => $this->debugCount,
            LogLevel::Info      => $this->infoCount,
            LogLevel::Notice    => $this->noticeCount,
            LogLevel::Warning   => $this->warningCount,
            LogLevel::Error     => $this->errorCount,
            LogLevel::Critical  => $this->criticalCount,
            LogLevel::Alert     => $this->alertCount,
            LogLevel::Emergency => $this->emergencyCount,
        };
    }

    /**
     * @return array<string, int|float>
     */
    public function toArray(): array
    {
        return [
            'debug'      => $this->debugCount,
            'info'       => $this->infoCount,
            'notice'     => $this->noticeCount,
            'warning'    => $this->warningCount,
            'error'      => $this->errorCount,
            'critical'   => $this->criticalCount,
            'alert'      => $this->alertCount,
            'emergency'  => $this->emergencyCount,
            'total'      => $this->totalCount,
            'error_rate' => $this->errorRate,
        ];
    }

    /**
     * Reset all counters.
     */
    public function reset(): void
    {
        $this->debugCount = $this->infoCount = $this->noticeCount = 0;
        $this->warningCount = $this->errorCount = $this->criticalCount = 0;
        $this->alertCount = $this->emergencyCount = 0;
    }
}
