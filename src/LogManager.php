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

use MonkeysLegion\Logger\Formatter\FormatterInterface;
use MonkeysLegion\Logger\Formatter\JsonFormatter;
use MonkeysLegion\Logger\Formatter\LineFormatter;
use MonkeysLegion\Logger\Handler\BufferHandler;
use MonkeysLegion\Logger\Handler\ConsoleHandler;
use MonkeysLegion\Logger\Handler\DeduplicationHandler;
use MonkeysLegion\Logger\Handler\ErrorLogHandler;
use MonkeysLegion\Logger\Handler\FingersCrossedHandler;
use MonkeysLegion\Logger\Handler\GroupHandler;
use MonkeysLegion\Logger\Handler\HandlerInterface;
use MonkeysLegion\Logger\Handler\NullHandler;
use MonkeysLegion\Logger\Handler\RotatingFileHandler;
use MonkeysLegion\Logger\Handler\SamplingHandler;
use MonkeysLegion\Logger\Handler\StreamHandler;
use MonkeysLegion\Logger\Handler\SyslogHandler;
use MonkeysLegion\Logger\Processor\ProcessorInterface;

/**
 * Central logger manager — resolves named channels from config.
 *
 * DI-first, zero magic, PHP 8.4 native.
 */
final class LogManager
{
    /** @var array<string, LoggerInterface> Resolved channel cache */
    private array $channels = [];

    /** @var array<string, callable> Custom driver factories */
    private array $customDrivers = [];

    private string $_defaultChannel;

    public string $defaultChannel {
        get => $this->_defaultChannel;
        set => $this->_defaultChannel = $value;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly array $config = [],
    ) {
        $default = $this->config['default'] ?? 'stack';
        $this->_defaultChannel = is_string($default) ? $default : 'stack';
    }

    /**
     * Get or create a logger for the given channel.
     *
     * Never throws for an unconfigured channel: falls back to the default
     * channel when configured, otherwise creates an on-demand logger writing
     * to `php://stderr` so log output stays observable (containers/CLI).
     */
    public function channel(?string $name = null): LoggerInterface
    {
        $name ??= $this->_defaultChannel;

        if (isset($this->channels[$name])) {
            return $this->channels[$name];
        }

        $channelsConfig = $this->config['channels'] ?? [];

        if (is_array($channelsConfig) && isset($channelsConfig[$name]) && is_array($channelsConfig[$name])) {
            $logger = $this->resolve($name, $channelsConfig[$name]);
            $this->channels[$name] = $logger;

            return $logger;
        }

        return $this->resolveFallback($name);
    }

    /**
     * Alias for channel().
     */
    public function driver(?string $name = null): LoggerInterface
    {
        return $this->channel($name);
    }

    /**
     * Register a custom driver factory.
     *
     * @param callable(array<string, mixed>): HandlerInterface $factory
     */
    public function extend(string $driver, callable $factory): void
    {
        $this->customDrivers[$driver] = $factory;
    }

    /**
     * Get the default channel name.
     */
    public function getDefaultChannel(): string
    {
        return $this->_defaultChannel;
    }

    /**
     * Set the default channel name.
     */
    public function setDefaultChannel(string $name): void
    {
        $this->_defaultChannel = $name;
    }

    /**
     * Clear all cached channel instances.
     */
    public function purge(): void
    {
        foreach ($this->channels as $logger) {
            $logger->close();
        }
        $this->channels = [];
    }

    /**
     * Forget a specific channel.
     */
    public function forgetChannel(string $name): void
    {
        if (isset($this->channels[$name])) {
            $this->channels[$name]->close();
            unset($this->channels[$name]);
        }
    }

    // ── Resolution ────────────────────────────────────────────

    /**
     * Resolve a channel that is not (or only partially) configured.
     *
     * Falls back to the configured default channel when available; otherwise
     * creates an on-demand logger writing to `php://stderr`. Both results are
     * cached so repeated lookups return the same instance.
     */
    private function resolveFallback(string $requestedName): LoggerInterface
    {
        $defaultName     = $this->_defaultChannel;
        $channelsConfig  = $this->config['channels'] ?? [];

        if ($requestedName !== $defaultName
            && is_array($channelsConfig)
            && isset($channelsConfig[$defaultName])
            && is_array($channelsConfig[$defaultName])
        ) {
            if (!isset($this->channels[$defaultName])) {
                $this->channels[$defaultName] = $this->resolve($defaultName, $channelsConfig[$defaultName]);
            }

            return $this->channels[$defaultName];
        }

        if (!isset($this->channels[$requestedName])) {
            $this->channels[$requestedName] = new Logger(
                handlers:    [new StreamHandler('php://stderr', LogLevel::Debug, useLocking: false)],
                channelName: $requestedName,
            );
        }

        return $this->channels[$requestedName];
    }

    /**
     * @param array<string, mixed> $config
     */
    private function resolve(string $channelName, array $config): LoggerInterface
    {
        $driver = $this->str($config, 'driver', 'null');

        $handler = match ($driver) {
            'single', 'stream' => $this->createStreamHandler($config),
            'daily'            => $this->createRotatingHandler($config),
            'syslog'           => $this->createSyslogHandler($config),
            'errorlog'         => $this->createErrorLogHandler($config),
            'console'          => $this->createConsoleHandler($config),
            'null'             => new NullHandler(),
            'stack'            => $this->createGroupHandler($config),
            'buffer'           => $this->createBufferHandler($config, $channelName),
            'fingers_crossed'  => $this->createFingersCrossedHandler($config, $channelName),
            'deduplication'    => $this->createDeduplicationHandler($config, $channelName),
            'sampling'         => $this->createSamplingHandler($config, $channelName),
            default            => $this->createCustomHandler($driver, $config),
        };

        $processors = $this->resolveProcessors($config);

        return new Logger(
            handlers:    [$handler],
            processors:  $processors,
            channelName: $channelName,
        );
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createStreamHandler(array $config): StreamHandler
    {
        $path      = $this->str($config, 'path', 'logs/app.log');
        $minLevel  = LogLevel::fromPsr3($this->str($config, 'level', 'debug'));
        $formatter = $this->resolveFormatter($config);

        return new StreamHandler($path, $minLevel, $formatter);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createRotatingHandler(array $config): RotatingFileHandler
    {
        $path       = $this->str($config, 'path', 'logs/app.log');
        $minLevel   = LogLevel::fromPsr3($this->str($config, 'level', 'debug'));
        $maxFiles   = $this->int($config, 'max_files', 14);
        $formatter  = $this->resolveFormatter($config);
        $dateFormat = isset($config['date_format']) && is_string($config['date_format'])
            ? $config['date_format']
            : 'Y-m-d';

        return new RotatingFileHandler($path, $minLevel, $formatter, $maxFiles, $dateFormat);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createSyslogHandler(array $config): SyslogHandler
    {
        $ident    = $this->str($config, 'ident', 'monkeyslegion');
        $facility = $this->int($config, 'facility', LOG_USER);
        $minLevel = LogLevel::fromPsr3($this->str($config, 'level', 'debug'));

        return new SyslogHandler($ident, $facility, $minLevel);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createErrorLogHandler(array $config): ErrorLogHandler
    {
        $messageType = $this->int($config, 'message_type', 0);
        $destination = isset($config['destination']) ? (string) $config['destination'] : null;
        $minLevel    = LogLevel::fromPsr3($this->str($config, 'level', 'debug'));

        return new ErrorLogHandler($messageType, $destination, $minLevel);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createConsoleHandler(array $config): ConsoleHandler
    {
        $minLevel = LogLevel::fromPsr3($this->str($config, 'level', 'debug'));
        $colorize = ($config['colorize'] ?? true) === true;

        return new ConsoleHandler($minLevel, null, $colorize);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createGroupHandler(array $config): GroupHandler
    {
        $channelNames = $config['channels'] ?? [];
        if (!is_array($channelNames)) {
            throw new \InvalidArgumentException('Group handler channels configuration must be an array.');
        }

        $handlers       = [];
        $channelsConfig = $this->config['channels'] ?? [];

        if (!is_array($channelsConfig)) {
            throw new \InvalidArgumentException('Logger channels configuration must be an array.');
        }

        foreach ($channelNames as $name) {
            if (!is_string($name)) {
                throw new \InvalidArgumentException('Group handler channel references must be strings.');
            }
            if (!array_key_exists($name, $channelsConfig)) {
                throw new \InvalidArgumentException(sprintf('Group handler references undefined channel "%s".', $name));
            }
            if (!is_array($channelsConfig[$name])) {
                throw new \InvalidArgumentException(sprintf('Group handler channel "%s" must be configured as an array.', $name));
            }
            $handlers[] = $this->createHandlerFromConfig($channelsConfig[$name]);
        }

        return new GroupHandler($handlers);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createBufferHandler(array $config, string $channelName): BufferHandler
    {
        $innerName  = $this->str($config, 'handler', 'null');
        $innerConfig = ($this->config['channels'] ?? [])[$innerName] ?? ['driver' => 'null'];
        $innerHandler = $this->createHandlerFromConfig(is_array($innerConfig) ? $innerConfig : ['driver' => 'null']);
        $limit = $this->int($config, 'buffer_limit', 0);

        return new BufferHandler($innerHandler, $limit);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createFingersCrossedHandler(array $config, string $channelName): FingersCrossedHandler
    {
        $innerName  = $this->str($config, 'handler', 'null');
        $innerConfig = ($this->config['channels'] ?? [])[$innerName] ?? ['driver' => 'null'];
        $innerHandler = $this->createHandlerFromConfig(is_array($innerConfig) ? $innerConfig : ['driver' => 'null']);
        $activationLevel = LogLevel::fromPsr3($this->str($config, 'activation_level', 'error'));

        return new FingersCrossedHandler($innerHandler, $activationLevel);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createDeduplicationHandler(array $config, string $channelName): DeduplicationHandler
    {
        $innerName  = $this->str($config, 'handler', 'null');
        $innerConfig = ($this->config['channels'] ?? [])[$innerName] ?? ['driver' => 'null'];
        $innerHandler = $this->createHandlerFromConfig(is_array($innerConfig) ? $innerConfig : ['driver' => 'null']);
        $window = $this->int($config, 'dedup_window', 60);

        return new DeduplicationHandler($innerHandler, $window);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createSamplingHandler(array $config, string $channelName): SamplingHandler
    {
        $innerName  = $this->str($config, 'handler', 'null');
        $innerConfig = ($this->config['channels'] ?? [])[$innerName] ?? ['driver' => 'null'];
        $innerHandler = $this->createHandlerFromConfig(is_array($innerConfig) ? $innerConfig : ['driver' => 'null']);
        $rate = (float) ($config['sample_rate'] ?? 0.1);

        return new SamplingHandler($innerHandler, $rate);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createHandlerFromConfig(array $config): HandlerInterface
    {
        $driver = $this->str($config, 'driver', 'null');

        return match ($driver) {
            'single', 'stream' => $this->createStreamHandler($config),
            'daily'            => $this->createRotatingHandler($config),
            'syslog'           => $this->createSyslogHandler($config),
            'errorlog'         => $this->createErrorLogHandler($config),
            'console'          => $this->createConsoleHandler($config),
            'null'             => new NullHandler(),
            default            => $this->createCustomHandler($driver, $config),
        };
    }

    /**
     * @param array<string, mixed> $config
     */
    private function createCustomHandler(string $driver, array $config): HandlerInterface
    {
        if (!isset($this->customDrivers[$driver])) {
            throw new \InvalidArgumentException("Unsupported logger driver: {$driver}");
        }

        return ($this->customDrivers[$driver])($config);
    }

    // ── Formatter / Processor Resolution ──────────────────────

    /**
     * @param array<string, mixed> $config
     */
    private function resolveFormatter(array $config): ?FormatterInterface
    {
        $type = $this->str($config, 'formatter', '');

        $format = isset($config['format']) && is_string($config['format'])
            ? $config['format']
            : null;

        return match ($type) {
            'json' => new JsonFormatter(
                prettyPrint: ($config['json_pretty_print'] ?? false) === true,
            ),
            'line' => $format !== null
                ? new LineFormatter(format: $format)
                : new LineFormatter(),
            default => null,
        };
    }

    /**
     * @param array<string, mixed> $config
     * @return list<ProcessorInterface>
     */
    private function resolveProcessors(array $config): array
    {
        $processorsConfig = $config['processors'] ?? [];
        if (!is_array($processorsConfig)) {
            return [];
        }

        $processors = [];
        foreach ($processorsConfig as $item) {
            $className = is_string($item) ? $item : ($item['class'] ?? null);
            if ($className !== null && is_string($className) && class_exists($className)) {
                if (!is_subclass_of($className, ProcessorInterface::class)) {
                    trigger_error(
                        "Logger processor '{$className}' does not implement ProcessorInterface, skipping.",
                        E_USER_NOTICE,
                    );
                    continue;
                }
                $instance = new $className();
                $processors[] = $instance;
            }
        }

        return $processors;
    }

    // ── Helpers ───────────────────────────────────────────────

    /**
     * @param array<string, mixed> $config
     */
    private function str(array $config, string $key, string $default): string
    {
        $value = $config[$key] ?? $default;
        return is_string($value) ? $value : $default;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function int(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? $default;
        return is_int($value) ? $value : $default;
    }
}
