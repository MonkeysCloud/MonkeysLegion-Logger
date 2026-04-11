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
 * Immutable log record value object.
 *
 * Uses PHP 8.4 asymmetric visibility for safe public access and
 * property hooks for computed `age`.
 */
final class LogRecord
{
    public private(set) float $timestamp;

    /** @var string|null Cached ISO-8601 datetime string */
    private ?string $datetimeCache = null;

    public function __construct(
        public private(set) LogLevel $level,
        public private(set) string   $message,
        /** @var array<string, mixed> */
        public private(set) array    $context = [],
        /** @var array<string, mixed> */
        public private(set) array    $extra   = [],
        public private(set) string   $channel = 'app',
        ?float                       $timestamp = null,
        public private(set) string   $formatted = '',
    ) {
        $this->timestamp = $timestamp ?? microtime(true);
    }

    /**
     * Seconds since this record was created.
     */
    public float $age {
        get => microtime(true) - $this->timestamp;
    }

    /**
     * ISO-8601 timestamp string with microsecond precision.
     */
    public string $datetime {
        get {
            if ($this->datetimeCache !== null) {
                return $this->datetimeCache;
            }
            $dt = \DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $this->timestamp));
            $this->datetimeCache = $dt !== false
                ? $dt->format('Y-m-d\TH:i:s.uP')
                : date('Y-m-d\TH:i:sP', (int) $this->timestamp);
            return $this->datetimeCache;
        }
    }

    /**
     * Create a new record with additional context merged.
     */
    public function withContext(array $context): self
    {
        return new self(
            level:     $this->level,
            message:   $this->message,
            context:   [...$this->context, ...$context],
            extra:     $this->extra,
            channel:   $this->channel,
            timestamp: $this->timestamp,
            formatted: $this->formatted,
        );
    }

    /**
     * Create a new record with additional extra data merged.
     */
    public function withExtra(array $extra): self
    {
        return new self(
            level:     $this->level,
            message:   $this->message,
            context:   $this->context,
            extra:     [...$this->extra, ...$extra],
            channel:   $this->channel,
            timestamp: $this->timestamp,
            formatted: $this->formatted,
        );
    }

    /**
     * Create a new record with formatted output set.
     */
    public function withFormatted(string $formatted): self
    {
        return new self(
            level:     $this->level,
            message:   $this->message,
            context:   $this->context,
            extra:     $this->extra,
            channel:   $this->channel,
            timestamp: $this->timestamp,
            formatted: $formatted,
        );
    }

    /**
     * Export to array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'level'     => $this->level->value,
            'message'   => $this->message,
            'context'   => $this->context,
            'extra'     => $this->extra,
            'channel'   => $this->channel,
            'timestamp' => $this->timestamp,
            'datetime'  => $this->datetime,
        ];
    }

    /**
     * Export to JSON.
     */
    public function toJson(int $flags = 0): string
    {
        return json_encode($this->toArray(), $flags | JSON_THROW_ON_ERROR);
    }
}
