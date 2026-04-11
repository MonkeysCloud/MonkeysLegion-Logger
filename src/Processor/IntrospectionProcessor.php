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
 * Adds the call site (file, line, class, function) of the log invocation.
 */
final class IntrospectionProcessor implements ProcessorInterface
{
    /** @var list<string> Classes to skip in backtrace */
    private readonly array $skipClasses;

    /**
     * @param int          $skipStackFrames Additional frames to skip.
     * @param list<string> $skipClasses     Fully-qualified class names to skip.
     */
    public function __construct(
        private readonly int $skipStackFrames = 0,
        array $skipClasses = [],
    ) {
        $this->skipClasses = [
            'MonkeysLegion\Logger\\Processor\\IntrospectionProcessor',
            'MonkeysLegion\Logger\\Logger',
            'MonkeysLegion\Logger\\Handler\\AbstractHandler',
            ...$skipClasses,
        ];
    }

    public function __invoke(LogRecord $record): LogRecord
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

        $frame = $this->findCallerFrame($trace);

        return $record->withExtra([
            'file'     => $frame['file'] ?? 'unknown',
            'line'     => $frame['line'] ?? 0,
            'class'    => $frame['class'] ?? '',
            'function' => $frame['function'] ?? '',
        ]);
    }

    /**
     * Walk the stack trace and find the first frame not from the logger.
     *
     * @param list<array<string, mixed>> $trace
     * @return array<string, mixed>
     */
    private function findCallerFrame(array $trace): array
    {
        $skip = $this->skipStackFrames;

        foreach ($trace as $frame) {
            $class = $frame['class'] ?? '';

            // Skip logger internals
            $isSkipped = false;
            foreach ($this->skipClasses as $skipClass) {
                if ($class === $skipClass || str_starts_with($class, $skipClass . '\\')) {
                    $isSkipped = true;
                    break;
                }
            }

            if ($isSkipped) {
                continue;
            }

            if ($skip > 0) {
                $skip--;
                continue;
            }

            return $frame;
        }

        return $trace[0] ?? [];
    }
}
