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

namespace MonkeysLegion\Logger\Processor;

use MonkeysLegion\Logger\LogRecord;

/**
 * NOVEL: Automatic sensitive data redaction in context.
 *
 * Scans context arrays for keys matching common sensitive field names
 * (password, token, secret, credit_card, ssn, etc.) and replaces their
 * values with a redaction marker. Essential for GDPR/PCI compliance.
 */
final class RedactProcessor implements ProcessorInterface
{
    /** @var list<string> */
    private readonly array $sensitiveKeys;

    private readonly string $replacement;

    /**
     * @param list<string> $sensitiveKeys  Keys to redact (case-insensitive match).
     * @param string       $replacement    Replacement string.
     */
    public function __construct(
        array $sensitiveKeys = [],
        string $replacement  = '********',
    ) {
        $this->sensitiveKeys = $sensitiveKeys !== []
            ? array_map('strtolower', $sensitiveKeys)
            : [
                'password', 'passwd', 'pass',
                'token', 'access_token', 'refresh_token', 'api_key', 'apikey',
                'secret', 'client_secret',
                'credit_card', 'creditcard', 'card_number', 'cvv', 'cvc',
                'ssn', 'social_security',
                'authorization', 'auth',
                'private_key', 'privatekey',
            ];

        $this->replacement = $replacement;
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $redactedContext = $this->redactArray($record->context);
        $redactedExtra = $this->redactArray($record->extra);
        $redactedMessage = $this->redactMessage($record->message);

        return new LogRecord(
            level:     $record->level,
            message:   $redactedMessage,
            context:   $redactedContext,
            extra:     $redactedExtra,
            channel:   $record->channel,
            timestamp: $record->timestamp,
            formatted: $record->formatted,
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function redactArray(array $data, int $depth = 0): array
    {
        if ($depth > 20) {
            return $data;
        }

        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->isSensitive($key)) {
                $result[$key] = $this->replacement;
            } elseif (is_array($value)) {
                $result[$key] = $this->redactArray($value, $depth + 1);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function isSensitive(string $key): bool
    {
        $lower = strtolower($key);

        foreach ($this->sensitiveKeys as $sensitive) {
            if ($lower === $sensitive) {
                return true;
            }

            // Match as a word segment bounded by separators (_, -, .)
            // e.g., "user_password" matches "password" but "compass" does not match "pass"
            $pattern = '/(?:^|[_\-\.])' . preg_quote($sensitive, '/') . '(?:$|[_\-\.])/';
            if (preg_match($pattern, $lower) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Redact sensitive patterns from log messages.
     *
     * Detects patterns like "key=value" or "key: value" where key
     * matches a sensitive field name.
     */
    private function redactMessage(string $message): string
    {
        foreach ($this->sensitiveKeys as $sensitive) {
            // Match patterns: key=value, key: value, key="value", key='value'
            // Values are bounded by whitespace, quotes, commas, semicolons, or end of string
            $quoted = preg_quote($sensitive, '/');
            $pattern = '/\b(' . $quoted . ')\s*[=:]\s*(?:"([^"]*)"|\'([^\']*)\'|(\S+))/i';
            $message = preg_replace($pattern, '$1=' . $this->replacement, $message) ?? $message;
        }

        return $message;
    }
}
