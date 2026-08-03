<?php

declare(strict_types=1);

namespace MonkeysLegion\Logger\Tests;

use MonkeysLegion\Logger\Formatter\JsonFormatter;
use MonkeysLegion\Logger\Formatter\LineFormatter;
use MonkeysLegion\Logger\Handler\BufferHandler;
use MonkeysLegion\Logger\Handler\ConsoleHandler;
use MonkeysLegion\Logger\Handler\DeduplicationHandler;
use MonkeysLegion\Logger\Handler\ErrorLogHandler;
use MonkeysLegion\Logger\Handler\FingersCrossedHandler;
use MonkeysLegion\Logger\Handler\GroupHandler;
use MonkeysLegion\Logger\Handler\NullHandler;
use MonkeysLegion\Logger\Handler\RotatingFileHandler;
use MonkeysLegion\Logger\Handler\SamplingHandler;
use MonkeysLegion\Logger\Handler\StreamHandler;
use MonkeysLegion\Logger\Handler\SyslogHandler;
use MonkeysLegion\Logger\Logger;
use MonkeysLegion\Logger\LoggerInterface;
use MonkeysLegion\Logger\LogLevel;
use MonkeysLegion\Logger\LogManager;
use MonkeysLegion\Logger\LogMetrics;
use MonkeysLegion\Logger\LogRecord;
use MonkeysLegion\Logger\Processor\EnvironmentProcessor;
use MonkeysLegion\Logger\Processor\IntrospectionProcessor;
use MonkeysLegion\Logger\Processor\MemoryProcessor;
use MonkeysLegion\Logger\Processor\RedactProcessor;
use MonkeysLegion\Logger\Processor\TimestampProcessor;
use MonkeysLegion\Logger\Processor\UidProcessor;
use PHPUnit\Framework\TestCase;

/**
 * MonkeysLegion Logger v2 — Comprehensive Test Suite
 *
 * @covers \MonkeysLegion\Logger
 */
final class LoggerV2Test extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/ml-logger-test-' . uniqid();
        mkdir($this->tempDir, 0o755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = scandir($dir);
        if ($items === false) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }

    // ── LogLevel Enum ─────────────────────────────────────────

    public function testLogLevelPriority(): void
    {
        $this->assertSame(0, LogLevel::Debug->priority());
        $this->assertSame(7, LogLevel::Emergency->priority());
        $this->assertTrue(LogLevel::Emergency->priority() > LogLevel::Debug->priority());
    }

    public function testLogLevelIsError(): void
    {
        $this->assertFalse(LogLevel::Debug->isError());
        $this->assertFalse(LogLevel::Info->isError());
        $this->assertFalse(LogLevel::Warning->isError());
        $this->assertTrue(LogLevel::Error->isError());
        $this->assertTrue(LogLevel::Critical->isError());
        $this->assertTrue(LogLevel::Emergency->isError());
    }

    public function testLogLevelLabel(): void
    {
        $this->assertSame('DEBUG', LogLevel::Debug->label());
        $this->assertSame('EMERGENCY', LogLevel::Emergency->label());
    }

    public function testLogLevelSyslogSeverity(): void
    {
        $this->assertSame(LOG_DEBUG, LogLevel::Debug->syslogSeverity());
        $this->assertSame(LOG_EMERG, LogLevel::Emergency->syslogSeverity());
    }

    public function testLogLevelMeetsThreshold(): void
    {
        $this->assertTrue(LogLevel::Error->meetsThreshold(LogLevel::Warning));
        $this->assertTrue(LogLevel::Warning->meetsThreshold(LogLevel::Warning));
        $this->assertFalse(LogLevel::Info->meetsThreshold(LogLevel::Warning));
    }

    public function testLogLevelFromPsr3(): void
    {
        $this->assertSame(LogLevel::Debug, LogLevel::fromPsr3('debug'));
        $this->assertSame(LogLevel::Debug, LogLevel::fromPsr3('trace'));
        $this->assertSame(LogLevel::Critical, LogLevel::fromPsr3('fatal'));
        $this->assertSame(LogLevel::Emergency, LogLevel::fromPsr3('panic'));
    }

    public function testLogLevelFromPsr3Unknown(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        LogLevel::fromPsr3('unknown_level');
    }

    public function testLogLevelCases(): void
    {
        $this->assertCount(8, LogLevel::cases());
    }

    // ── LogRecord ─────────────────────────────────────────────

    public function testLogRecordCreation(): void
    {
        $record = new LogRecord(
            level:   LogLevel::Info,
            message: 'Test message',
            context: ['key' => 'value'],
            channel: 'test',
        );

        $this->assertSame(LogLevel::Info, $record->level);
        $this->assertSame('Test message', $record->message);
        $this->assertSame(['key' => 'value'], $record->context);
        $this->assertSame('test', $record->channel);
        $this->assertGreaterThan(0, $record->timestamp);
    }

    public function testLogRecordAge(): void
    {
        $record = new LogRecord(
            level:     LogLevel::Debug,
            message:   'test',
            timestamp: microtime(true) - 1.0,
        );

        $this->assertGreaterThanOrEqual(1.0, $record->age);
    }

    public function testLogRecordDatetime(): void
    {
        $record = new LogRecord(level: LogLevel::Info, message: 'test');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $record->datetime);
    }

    public function testLogRecordWithContext(): void
    {
        $original = new LogRecord(level: LogLevel::Info, message: 'test', context: ['a' => 1]);
        $modified = $original->withContext(['b' => 2]);

        $this->assertSame(['a' => 1], $original->context); // Immutable
        $this->assertSame(['a' => 1, 'b' => 2], $modified->context);
    }

    public function testLogRecordWithExtra(): void
    {
        $original = new LogRecord(level: LogLevel::Info, message: 'test');
        $modified = $original->withExtra(['uid' => 'abc']);

        $this->assertSame([], $original->extra);
        $this->assertSame(['uid' => 'abc'], $modified->extra);
    }

    public function testLogRecordWithFormatted(): void
    {
        $record = new LogRecord(level: LogLevel::Info, message: 'test');
        $formatted = $record->withFormatted('formatted output');

        $this->assertSame('', $record->formatted);
        $this->assertSame('formatted output', $formatted->formatted);
    }

    public function testLogRecordToArray(): void
    {
        $record = new LogRecord(level: LogLevel::Error, message: 'fail', channel: 'api');
        $arr = $record->toArray();

        $this->assertSame('error', $arr['level']);
        $this->assertSame('fail', $arr['message']);
        $this->assertSame('api', $arr['channel']);
        $this->assertArrayHasKey('datetime', $arr);
    }

    public function testLogRecordToJson(): void
    {
        $record = new LogRecord(level: LogLevel::Info, message: 'json test');
        $json = $record->toJson();

        $decoded = json_decode($json, true);
        $this->assertSame('info', $decoded['level']);
    }

    // ── LogMetrics ────────────────────────────────────────────

    public function testLogMetricsRecord(): void
    {
        $metrics = new LogMetrics();
        $metrics->record(LogLevel::Error);
        $metrics->record(LogLevel::Error);
        $metrics->record(LogLevel::Info);

        $this->assertSame(3, $metrics->totalCount);
        $this->assertSame(2, $metrics->countFor(LogLevel::Error));
        $this->assertSame(1, $metrics->countFor(LogLevel::Info));
    }

    public function testLogMetricsErrorRate(): void
    {
        $metrics = new LogMetrics();
        $this->assertSame(0.0, $metrics->errorRate);

        $metrics->record(LogLevel::Info);
        $metrics->record(LogLevel::Info);
        $metrics->record(LogLevel::Error);
        $metrics->record(LogLevel::Critical);

        $this->assertSame(0.5, $metrics->errorRate);
    }

    public function testLogMetricsToArray(): void
    {
        $metrics = new LogMetrics();
        $metrics->record(LogLevel::Debug);
        $arr = $metrics->toArray();

        $this->assertSame(1, $arr['debug']);
        $this->assertSame(1, $arr['total']);
        $this->assertArrayHasKey('error_rate', $arr);
    }

    public function testLogMetricsReset(): void
    {
        $metrics = new LogMetrics();
        $metrics->record(LogLevel::Error);
        $metrics->reset();

        $this->assertSame(0, $metrics->totalCount);
    }

    // ── LineFormatter ─────────────────────────────────────────

    public function testLineFormatterDefault(): void
    {
        $formatter = new LineFormatter();
        $record = new LogRecord(level: LogLevel::Info, message: 'Hello world', channel: 'app');

        $output = $formatter->format($record);

        $this->assertStringContainsString('INFO', $output);
        $this->assertStringContainsString('Hello world', $output);
        $this->assertStringContainsString('[app]', $output);
    }

    public function testLineFormatterInterpolation(): void
    {
        $formatter = new LineFormatter(format: '{message}');
        $record = new LogRecord(
            level:   LogLevel::Info,
            message: 'User {name} logged in',
            context: ['name' => 'Jorge'],
        );

        $output = $formatter->format($record);
        $this->assertStringContainsString('User Jorge logged in', $output);
    }

    public function testLineFormatterContext(): void
    {
        $formatter = new LineFormatter(format: '{level}: {message} {context}');
        $record = new LogRecord(
            level:   LogLevel::Error,
            message: 'Failed',
            context: ['code' => 500],
        );

        $output = $formatter->format($record);
        $this->assertStringContainsString('"code":500', $output);
    }

    public function testLineFormatterBatch(): void
    {
        $formatter = new LineFormatter(format: '{message}');
        $records = [
            new LogRecord(level: LogLevel::Info, message: 'line1'),
            new LogRecord(level: LogLevel::Info, message: 'line2'),
        ];

        $output = $formatter->formatBatch($records);
        $this->assertStringContainsString('line1', $output);
        $this->assertStringContainsString('line2', $output);
    }

    // ── JsonFormatter ─────────────────────────────────────────

    public function testJsonFormatterBasic(): void
    {
        $formatter = new JsonFormatter();
        $record = new LogRecord(level: LogLevel::Warning, message: 'json test', channel: 'api');

        $output = $formatter->format($record);
        $decoded = json_decode($output, true);

        $this->assertSame('warning', $decoded['level']);
        $this->assertSame('json test', $decoded['message']);
        $this->assertSame('api', $decoded['channel']);
    }

    public function testJsonFormatterPrettyPrint(): void
    {
        $formatter = new JsonFormatter(prettyPrint: true);
        $record = new LogRecord(level: LogLevel::Info, message: 'pretty');

        $output = $formatter->format($record);
        $this->assertStringContainsString("\n", $output); // Pretty print has newlines
    }

    public function testJsonFormatterException(): void
    {
        $formatter = new JsonFormatter();
        $exception = new \RuntimeException('Something broke', 42);
        $record = new LogRecord(
            level:   LogLevel::Error,
            message: 'Exception occurred',
            context: ['exception' => $exception],
        );

        $output = $formatter->format($record);
        $decoded = json_decode($output, true);

        $this->assertSame('RuntimeException', $decoded['context']['exception']['class']);
        $this->assertSame('Something broke', $decoded['context']['exception']['message']);
        $this->assertSame(42, $decoded['context']['exception']['code']);
    }

    public function testJsonFormatterBatch(): void
    {
        $formatter = new JsonFormatter();
        $records = [
            new LogRecord(level: LogLevel::Info, message: 'first'),
            new LogRecord(level: LogLevel::Info, message: 'second'),
        ];

        $output = $formatter->formatBatch($records);
        $lines = explode(PHP_EOL, $output);
        $this->assertCount(2, $lines);
    }

    // ── UidProcessor ──────────────────────────────────────────

    public function testUidProcessor(): void
    {
        $processor = new UidProcessor();
        $record = new LogRecord(level: LogLevel::Info, message: 'test');

        $result = $processor($record);
        $this->assertArrayHasKey('uid', $result->extra);
        $this->assertNotEmpty($result->extra['uid']);
    }

    public function testUidProcessorConsistency(): void
    {
        $processor = new UidProcessor();
        $r1 = $processor(new LogRecord(level: LogLevel::Info, message: 'a'));
        $r2 = $processor(new LogRecord(level: LogLevel::Info, message: 'b'));

        $this->assertSame($r1->extra['uid'], $r2->extra['uid']); // Same request = same UID
    }

    public function testUidProcessorGetUid(): void
    {
        $processor = new UidProcessor(8);
        $this->assertSame(8, strlen($processor->getUid()));
    }

    // ── MemoryProcessor ───────────────────────────────────────

    public function testMemoryProcessor(): void
    {
        $processor = new MemoryProcessor();
        $record = new LogRecord(level: LogLevel::Info, message: 'test');

        $result = $processor($record);
        $this->assertArrayHasKey('memory_usage', $result->extra);
        $this->assertArrayHasKey('memory_peak', $result->extra);
        $this->assertStringContainsString('MB', $result->extra['memory_usage']);
    }

    public function testMemoryProcessorRawBytes(): void
    {
        $processor = new MemoryProcessor(formatBytes: false);
        $record = new LogRecord(level: LogLevel::Info, message: 'test');

        $result = $processor($record);
        $this->assertIsInt($result->extra['memory_usage']);
    }

    // ── IntrospectionProcessor ────────────────────────────────

    public function testIntrospectionProcessor(): void
    {
        $processor = new IntrospectionProcessor();
        $record = new LogRecord(level: LogLevel::Info, message: 'test');

        $result = $processor($record);
        $this->assertArrayHasKey('file', $result->extra);
        $this->assertArrayHasKey('line', $result->extra);
    }

    // ── TimestampProcessor ────────────────────────────────────

    public function testTimestampProcessor(): void
    {
        $processor = new TimestampProcessor();
        $record = new LogRecord(level: LogLevel::Info, message: 'test');

        $result = $processor($record);
        $this->assertArrayHasKey('timestamp_hr', $result->extra);
        $this->assertMatchesRegularExpression('/\d{4}-\d{2}-\d{2}T/', $result->extra['timestamp_hr']);
    }

    // ── RedactProcessor ───────────────────────────────────────

    public function testRedactProcessor(): void
    {
        $processor = new RedactProcessor();
        $record = new LogRecord(
            level:   LogLevel::Info,
            message: 'Login attempt',
            context: [
                'username' => 'jorge',
                'password' => 'secret123',
                'api_key'  => 'sk-1234',
            ],
        );

        $result = $processor($record);
        $this->assertSame('jorge', $result->context['username']);
        $this->assertSame('********', $result->context['password']);
        $this->assertSame('********', $result->context['api_key']);
    }

    public function testRedactProcessorNested(): void
    {
        $processor = new RedactProcessor();
        $record = new LogRecord(
            level:   LogLevel::Info,
            message: 'test',
            context: ['user' => ['email' => 'a@b.com', 'password' => 'secret']],
        );

        $result = $processor($record);
        $this->assertSame('a@b.com', $result->context['user']['email']);
        $this->assertSame('********', $result->context['user']['password']);
    }

    public function testRedactProcessorCustomKeys(): void
    {
        $processor = new RedactProcessor(sensitiveKeys: ['email']);
        $record = new LogRecord(
            level:   LogLevel::Info,
            message: 'test',
            context: ['email' => 'jorge@test.com', 'name' => 'Jorge'],
        );

        $result = $processor($record);
        $this->assertSame('********', $result->context['email']);
        $this->assertSame('Jorge', $result->context['name']);
    }

    // ── EnvironmentProcessor ──────────────────────────────────

    public function testEnvironmentProcessor(): void
    {
        $processor = new EnvironmentProcessor();
        $record = new LogRecord(level: LogLevel::Info, message: 'test');

        $result = $processor($record);
        $this->assertArrayHasKey('hostname', $result->extra);
        $this->assertArrayHasKey('php_version', $result->extra);
        $this->assertArrayHasKey('sapi', $result->extra);
        $this->assertArrayHasKey('pid', $result->extra);
    }

    // ── NullHandler ───────────────────────────────────────────

    public function testNullHandler(): void
    {
        $handler = new NullHandler();
        $record = new LogRecord(level: LogLevel::Emergency, message: 'critical');

        $this->assertTrue($handler->handle($record));
        $this->assertTrue($handler->handles(LogLevel::Debug));
    }

    // ── StreamHandler ─────────────────────────────────────────

    public function testStreamHandlerWritesFile(): void
    {
        $path = $this->tempDir . '/stream.log';
        $handler = new StreamHandler($path);

        $record = new LogRecord(level: LogLevel::Info, message: 'Stream test');
        $handler->handle($record);
        $handler->close();

        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertStringContainsString('Stream test', $content);
    }

    public function testStreamHandlerCreatesDirectory(): void
    {
        $path = $this->tempDir . '/sub/deep/stream.log';
        $handler = new StreamHandler($path);

        $record = new LogRecord(level: LogLevel::Error, message: 'Deep dir');
        $handler->handle($record);
        $handler->close();

        $this->assertFileExists($path);
    }

    public function testStreamHandlerLevelFiltering(): void
    {
        $path = $this->tempDir . '/filtered.log';
        $handler = new StreamHandler($path, LogLevel::Error);

        $handler->handle(new LogRecord(level: LogLevel::Debug, message: 'ignored'));
        $handler->handle(new LogRecord(level: LogLevel::Error, message: 'logged'));
        $handler->close();

        $content = file_get_contents($path);
        $this->assertStringNotContainsString('ignored', $content);
        $this->assertStringContainsString('logged', $content);
    }

    // ── RotatingFileHandler ───────────────────────────────────

    public function testRotatingFileHandlerCreatesDaily(): void
    {
        $path = $this->tempDir . '/app.log';
        $handler = new RotatingFileHandler($path);

        $handler->handle(new LogRecord(level: LogLevel::Info, message: 'Rotating'));
        $handler->close();

        $expectedPath = $handler->getCurrentPath();
        $this->assertFileExists($expectedPath);
        $this->assertStringContainsString(date('Y-m-d'), basename($expectedPath));
    }

    // ── SyslogHandler ─────────────────────────────────────────

    public function testSyslogHandlerCreation(): void
    {
        $handler = new SyslogHandler('test-app', LOG_USER, LogLevel::Warning);
        $this->assertFalse($handler->handles(LogLevel::Debug));
        $this->assertTrue($handler->handles(LogLevel::Error));
        $handler->close();
    }

    // ── ErrorLogHandler ───────────────────────────────────────

    public function testErrorLogHandlerCreation(): void
    {
        $handler = new ErrorLogHandler();
        $this->assertTrue($handler->handles(LogLevel::Debug));
    }

    // ── ConsoleHandler ────────────────────────────────────────

    public function testConsoleHandlerCreation(): void
    {
        $path = $this->tempDir . '/console.txt';
        $handler = new ConsoleHandler(stream: $path);

        $handler->handle(new LogRecord(level: LogLevel::Warning, message: 'Console test'));
        $handler->close();

        // Verify output was written (to file used as stream)
        $content = file_get_contents($path);
        $this->assertStringContainsString('Console test', $content);
    }

    public function testConsoleHandlerColorized(): void
    {
        $path = $this->tempDir . '/color.txt';
        $handler = new ConsoleHandler(colorize: true, stream: $path);

        $handler->handle(new LogRecord(level: LogLevel::Error, message: 'Red'));
        $handler->close();

        $content = file_get_contents($path);
        $this->assertStringContainsString("\033[", $content); // ANSI escape
    }

    // ── BufferHandler ─────────────────────────────────────────

    public function testBufferHandlerBuffers(): void
    {
        $inner = new NullHandler();
        $buffer = new BufferHandler($inner, bufferLimit: 10);

        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'a'));
        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'b'));

        $this->assertSame(2, $buffer->count);
    }

    public function testBufferHandlerFlush(): void
    {
        $path = $this->tempDir . '/buffered.log';
        $inner = new StreamHandler($path);
        $buffer = new BufferHandler($inner);

        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'buffered'));

        // File shouldn't exist yet
        $this->assertFileDoesNotExist($path);

        $buffer->close(); // Flush on close

        $this->assertFileExists($path);
        $content = file_get_contents($path);
        $this->assertStringContainsString('buffered', $content);
    }

    public function testBufferHandlerOverflowFlush(): void
    {
        $inner = new NullHandler();
        $buffer = new BufferHandler($inner, bufferLimit: 2, flushOnOverflow: true);

        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'a'));
        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'b'));
        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'c'));

        // Exceeded limit (3 > 2), flush should have occurred
        $this->assertSame(0, $buffer->count);
    }

    public function testBufferHandlerOverflowDiscard(): void
    {
        $inner = new NullHandler();
        $buffer = new BufferHandler($inner, bufferLimit: 2, flushOnOverflow: false);

        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'a'));
        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'b'));
        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'c'));

        // Exceeded limit (3 > 2), oldest discarded, count = 2
        $this->assertSame(2, $buffer->count);
    }

    public function testBufferHandlerClear(): void
    {
        $buffer = new BufferHandler(new NullHandler());
        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'x'));
        $buffer->clear();
        $this->assertSame(0, $buffer->count);
    }

    // ── FingersCrossedHandler ─────────────────────────────────

    public function testFingersCrossedHandlerBuffers(): void
    {
        $path = $this->tempDir . '/fc.log';
        $inner = new StreamHandler($path);
        $fc = new FingersCrossedHandler($inner, LogLevel::Error);

        $fc->handle(new LogRecord(level: LogLevel::Debug, message: 'debug msg'));
        $fc->handle(new LogRecord(level: LogLevel::Info, message: 'info msg'));

        $this->assertFalse($fc->isActivated);
        $this->assertFileDoesNotExist($path);
    }

    public function testFingersCrossedHandlerActivates(): void
    {
        $path = $this->tempDir . '/fc-active.log';
        $inner = new StreamHandler($path);
        $fc = new FingersCrossedHandler($inner, LogLevel::Error);

        $fc->handle(new LogRecord(level: LogLevel::Debug, message: 'debug context'));
        $fc->handle(new LogRecord(level: LogLevel::Info, message: 'info context'));
        $fc->handle(new LogRecord(level: LogLevel::Error, message: 'ERROR'));

        $this->assertTrue($fc->isActivated);

        $content = file_get_contents($path);
        $this->assertStringContainsString('debug context', $content);
        $this->assertStringContainsString('info context', $content);
        $this->assertStringContainsString('ERROR', $content);
    }

    public function testFingersCrossedHandlerPassthroughAfterActivation(): void
    {
        $path = $this->tempDir . '/fc-after.log';
        $inner = new StreamHandler($path);
        $fc = new FingersCrossedHandler($inner, LogLevel::Error);

        $fc->handle(new LogRecord(level: LogLevel::Error, message: 'trigger'));
        $fc->handle(new LogRecord(level: LogLevel::Debug, message: 'after'));

        $content = file_get_contents($path);
        $this->assertStringContainsString('after', $content);
    }

    public function testFingersCrossedHandlerReset(): void
    {
        $fc = new FingersCrossedHandler(new NullHandler(), LogLevel::Error);
        $fc->handle(new LogRecord(level: LogLevel::Error, message: 'trigger'));
        $this->assertTrue($fc->isActivated);

        $fc->reset();
        $this->assertFalse($fc->isActivated);
    }

    // ── DeduplicationHandler ──────────────────────────────────

    public function testDeduplicationHandlerSuppresses(): void
    {
        $path = $this->tempDir . '/dedup.log';
        $inner = new StreamHandler($path);
        $dedup = new DeduplicationHandler($inner, 60);

        // Same message twice
        $dedup->handle(new LogRecord(level: LogLevel::Error, message: 'Same error'));
        $dedup->handle(new LogRecord(level: LogLevel::Error, message: 'Same error'));
        $inner->close();

        $content = file_get_contents($path);
        $this->assertSame(1, substr_count($content, 'Same error'));
    }

    public function testDeduplicationHandlerAllowsDifferent(): void
    {
        $path = $this->tempDir . '/dedup2.log';
        $inner = new StreamHandler($path);
        $dedup = new DeduplicationHandler($inner, 60);

        $dedup->handle(new LogRecord(level: LogLevel::Error, message: 'Error A'));
        $dedup->handle(new LogRecord(level: LogLevel::Error, message: 'Error B'));
        $inner->close();

        $content = file_get_contents($path);
        $this->assertStringContainsString('Error A', $content);
        $this->assertStringContainsString('Error B', $content);
    }

    // ── GroupHandler ──────────────────────────────────────────

    public function testGroupHandlerDispatchesToAll(): void
    {
        $path1 = $this->tempDir . '/group1.log';
        $path2 = $this->tempDir . '/group2.log';

        $group = new GroupHandler([
            new StreamHandler($path1),
            new StreamHandler($path2),
        ]);

        $group->handle(new LogRecord(level: LogLevel::Info, message: 'Broadcasted'));
        $group->close();

        $this->assertStringContainsString('Broadcasted', file_get_contents($path1));
        $this->assertStringContainsString('Broadcasted', file_get_contents($path2));
    }

    public function testGroupHandlerCount(): void
    {
        $group = new GroupHandler([new NullHandler(), new NullHandler()]);
        $this->assertSame(2, $group->count);
    }

    // ── SamplingHandler ───────────────────────────────────────

    public function testSamplingHandlerAlwaysPassesErrors(): void
    {
        $path = $this->tempDir . '/sampling.log';
        $inner = new StreamHandler($path);
        $sampler = new SamplingHandler($inner, sampleRate: 0.0); // 0% sample

        // Errors should always pass through
        $sampler->handle(new LogRecord(level: LogLevel::Error, message: 'error always'));
        $inner->close();

        $content = file_get_contents($path);
        $this->assertStringContainsString('error always', $content);
    }

    public function testSamplingHandlerInvalidRate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new SamplingHandler(new NullHandler(), sampleRate: 1.5);
    }

    public function testSamplingHandlerFullRate(): void
    {
        $path = $this->tempDir . '/sampling-full.log';
        $inner = new StreamHandler($path);
        $sampler = new SamplingHandler($inner, sampleRate: 1.0); // 100%

        $sampler->handle(new LogRecord(level: LogLevel::Info, message: 'sampled'));
        $inner->close();

        $content = file_get_contents($path);
        $this->assertStringContainsString('sampled', $content);
    }

    // ── Logger ────────────────────────────────────────────────

    public function testLoggerPsr3Interface(): void
    {
        $logger = new Logger([new NullHandler()], [], 'test');
        $this->assertInstanceOf(\Psr\Log\LoggerInterface::class, $logger);
        $this->assertInstanceOf(LoggerInterface::class, $logger);
    }

    public function testLoggerChannel(): void
    {
        $logger = new Logger([], [], 'api');
        $this->assertSame('api', $logger->channel());
    }

    public function testLoggerWritesToFile(): void
    {
        $path = $this->tempDir . '/logger.log';
        $handler = new StreamHandler($path);
        $logger = new Logger([$handler]);

        $logger->info('Test info');
        $logger->error('Test error');
        $logger->close();

        $content = file_get_contents($path);
        $this->assertStringContainsString('Test info', $content);
        $this->assertStringContainsString('Test error', $content);
    }

    public function testLoggerAllLevels(): void
    {
        $path = $this->tempDir . '/all-levels.log';
        $handler = new StreamHandler($path);
        $logger = new Logger([$handler]);

        $logger->emergency('emerg');
        $logger->alert('alert');
        $logger->critical('crit');
        $logger->error('err');
        $logger->warning('warn');
        $logger->notice('notice');
        $logger->info('info');
        $logger->debug('debug');
        $logger->close();

        $content = file_get_contents($path);
        $this->assertSame(8, substr_count($content, PHP_EOL));
    }

    public function testLoggerLogMethod(): void
    {
        $path = $this->tempDir . '/log-method.log';
        $handler = new StreamHandler($path);
        $logger = new Logger([$handler]);

        $logger->log('error', 'via log()');
        $logger->log(LogLevel::Warning, 'via enum');
        $logger->close();

        $content = file_get_contents($path);
        $this->assertStringContainsString('via log()', $content);
        $this->assertStringContainsString('via enum', $content);
    }

    public function testLoggerContextStacking(): void
    {
        $path = $this->tempDir . '/ctx-stack.log';
        $handler = new StreamHandler($path, formatter: new JsonFormatter());
        $logger = new Logger([$handler]);

        $logger->pushContext(['request_id' => 'abc']);
        $logger->info('With context');

        $popped = $logger->popContext();
        $this->assertSame(['request_id' => 'abc'], $popped);

        $logger->info('Without context');
        $logger->close();

        $content = file_get_contents($path);
        $lines = array_filter(explode(PHP_EOL, $content));

        $first = json_decode($lines[0], true);
        $this->assertSame('abc', $first['context']['request_id']);

        $second = json_decode($lines[1], true);
        $this->assertArrayNotHasKey('context', $second);
    }

    public function testLoggerWithContext(): void
    {
        $path = $this->tempDir . '/with-ctx.log';
        $handler = new StreamHandler($path, formatter: new JsonFormatter());
        $original = new Logger([$handler], [], 'app', ['env' => 'test']);

        $scoped = $original->withContext(['user_id' => 42]);

        $scoped->info('Scoped log');
        $original->close();

        $content = file_get_contents($path);
        $decoded = json_decode(trim($content), true);

        $this->assertSame('test', $decoded['context']['env']);
        $this->assertSame(42, $decoded['context']['user_id']);
    }

    public function testLoggerMetrics(): void
    {
        $logger = new Logger([new NullHandler()]);

        $logger->info('a');
        $logger->error('b');
        $logger->error('c');

        $metrics = $logger->getMetrics();
        $this->assertSame(3, $metrics->totalCount);
        $this->assertSame(2, $metrics->countFor(LogLevel::Error));
    }

    public function testLoggerProcessorPipeline(): void
    {
        $path = $this->tempDir . '/proc.log';
        $handler = new StreamHandler($path, formatter: new JsonFormatter());
        $logger = new Logger([$handler], [new UidProcessor()]);

        $logger->info('With UID');
        $logger->close();

        $content = file_get_contents($path);
        $decoded = json_decode(trim($content), true);
        $this->assertArrayHasKey('uid', $decoded['extra']);
    }

    public function testLoggerExceptionContext(): void
    {
        $path = $this->tempDir . '/exception.log';
        $handler = new StreamHandler($path, formatter: new JsonFormatter());
        $logger = new Logger([$handler]);

        $exception = new \RuntimeException('Test exception', 500);
        $logger->error('Failed', ['exception' => $exception]);
        $logger->close();

        $content = file_get_contents($path);
        $decoded = json_decode(trim($content), true);

        $this->assertSame('RuntimeException', $decoded['context']['exception']['class']);
        $this->assertSame(500, $decoded['context']['exception']['code']);
    }

    public function testLoggerNeverThrows(): void
    {
        // Handler that always throws
        $badHandler = new class implements \MonkeysLegion\Logger\Handler\HandlerInterface {
            public function handle(LogRecord $record): bool
            {
                throw new \RuntimeException('Handler failure');
            }
            public function handles(LogLevel $level): bool { return true; }
            public function handleBatch(array $records): void {}
            public function close(): void {}
        };

        $logger = new Logger([$badHandler]);

        // Should not throw
        $logger->error('Should not crash');
        $this->assertTrue(true);
    }

    public function testLoggerPopContextEmpty(): void
    {
        $logger = new Logger([new NullHandler()]);
        $popped = $logger->popContext();
        $this->assertSame([], $popped);
    }

    // ── LogManager ────────────────────────────────────────────

    public function testLogManagerStreamChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'file',
            'channels' => [
                'file' => [
                    'driver' => 'single',
                    'path'   => $this->tempDir . '/managed.log',
                    'level'  => 'debug',
                ],
            ],
        ]);

        $logger = $manager->channel();
        $this->assertInstanceOf(LoggerInterface::class, $logger);

        $logger->info('Managed log');
        $logger->close();

        $content = file_get_contents($this->tempDir . '/managed.log');
        $this->assertStringContainsString('Managed log', $content);
    }

    public function testLogManagerDailyChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'daily',
            'channels' => [
                'daily' => [
                    'driver'    => 'daily',
                    'path'      => $this->tempDir . '/daily.log',
                    'level'     => 'debug',
                    'max_files' => 7,
                ],
            ],
        ]);

        $logger = $manager->channel();
        $logger->info('Daily entry');
        $logger->close();

        // Check a dated file exists
        $files = glob($this->tempDir . '/daily-*.log');
        $this->assertNotEmpty($files);
    }

    public function testLogManagerNullChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'void',
            'channels' => [
                'void' => ['driver' => 'null'],
            ],
        ]);

        $logger = $manager->channel();
        $logger->info('Dropped');
        $this->assertInstanceOf(LoggerInterface::class, $logger);
    }

    public function testLogManagerCachesInstances(): void
    {
        $manager = new LogManager([
            'default'  => 'mem',
            'channels' => ['mem' => ['driver' => 'null']],
        ]);

        $this->assertSame($manager->channel(), $manager->channel());
    }

    public function testLogManagerDriverAlias(): void
    {
        $manager = new LogManager([
            'default'  => 'x',
            'channels' => ['x' => ['driver' => 'null']],
        ]);

        $this->assertSame($manager->channel(), $manager->driver());
    }

    public function testLogManagerUnknownChannel(): void
    {
        // No channels configured at all — must not throw; creates on-demand logger.
        $manager = new LogManager(['channels' => []]);
        $logger  = $manager->channel('nope');

        $this->assertInstanceOf(LoggerInterface::class, $logger);
        $this->assertSame('nope', $logger->channel());
    }

    public function testLogManagerFallsBackToDefaultChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'fallback',
            'channels' => [
                'fallback' => ['driver' => 'null'],
            ],
        ]);

        $logger = $manager->channel('nope');

        $this->assertInstanceOf(LoggerInterface::class, $logger);
        $this->assertSame('fallback', $logger->channel()); // falls back to default
        $this->assertSame($manager->channel(), $logger);   // same instance as default
    }

    public function testLogManagerFallbackCachesInstances(): void
    {
        $manager = new LogManager(['channels' => []]);

        $this->assertSame($manager->channel('nope'), $manager->channel('nope'));
        $this->assertSame($manager->channel(), $manager->channel());
    }

    public function testLogManagerFrameworkScenario(): void
    {
        // Framework LoggerProvider scenario: only 'default' set, no channels config.
        $manager = new LogManager(['default' => 'app']);

        $logger = $manager->channel();
        $this->assertInstanceOf(LoggerInterface::class, $logger);
        $this->assertSame('app', $logger->channel());
    }

    public function testLogManagerUnknownDriver(): void
    {
        $manager = new LogManager([
            'channels' => ['bad' => ['driver' => 'unknown_driver']],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $manager->channel('bad');
    }

    public function testLogManagerExtend(): void
    {
        $manager = new LogManager([
            'default'  => 'custom',
            'channels' => ['custom' => ['driver' => 'my-driver']],
        ]);

        $manager->extend('my-driver', fn(array $config) => new NullHandler());

        $logger = $manager->channel();
        $this->assertInstanceOf(LoggerInterface::class, $logger);
    }

    public function testLogManagerDefaultChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'first',
            'channels' => [
                'first'  => ['driver' => 'null'],
                'second' => ['driver' => 'null'],
            ],
        ]);

        $this->assertSame('first', $manager->getDefaultChannel());

        $manager->setDefaultChannel('second');
        $this->assertSame('second', $manager->getDefaultChannel());
    }

    public function testLogManagerPurge(): void
    {
        $manager = new LogManager([
            'default'  => 'mem',
            'channels' => ['mem' => ['driver' => 'null']],
        ]);

        $first = $manager->channel();
        $manager->purge();
        $second = $manager->channel();

        $this->assertNotSame($first, $second);
    }

    public function testLogManagerForgetChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'mem',
            'channels' => ['mem' => ['driver' => 'null']],
        ]);

        $first = $manager->channel('mem');
        $manager->forgetChannel('mem');
        $second = $manager->channel('mem');

        $this->assertNotSame($first, $second);
    }

    public function testLogManagerStackChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'stack',
            'channels' => [
                'stack' => [
                    'driver'   => 'stack',
                    'channels' => ['file1', 'file2'],
                ],
                'file1' => [
                    'driver' => 'single',
                    'path'   => $this->tempDir . '/stack1.log',
                ],
                'file2' => [
                    'driver' => 'single',
                    'path'   => $this->tempDir . '/stack2.log',
                ],
            ],
        ]);

        $logger = $manager->channel();
        $logger->info('Stack broadcast');
        $logger->close();

        $this->assertStringContainsString('Stack broadcast', file_get_contents($this->tempDir . '/stack1.log'));
        $this->assertStringContainsString('Stack broadcast', file_get_contents($this->tempDir . '/stack2.log'));
    }

    public function testLogManagerJsonFormatter(): void
    {
        $manager = new LogManager([
            'default'  => 'json',
            'channels' => [
                'json' => [
                    'driver'    => 'single',
                    'path'      => $this->tempDir . '/json.log',
                    'formatter' => 'json',
                ],
            ],
        ]);

        $logger = $manager->channel();
        $logger->info('JSON formatted');
        $logger->close();

        $content = trim(file_get_contents($this->tempDir . '/json.log'));
        $decoded = json_decode($content, true);
        $this->assertSame('info', $decoded['level']);
    }

    public function testLogManagerBufferChannel(): void
    {
        $manager = new LogManager([
            'default'  => 'buf',
            'channels' => [
                'buf'  => [
                    'driver'       => 'buffer',
                    'handler'      => 'file',
                    'buffer_limit' => 0,
                ],
                'file' => [
                    'driver' => 'single',
                    'path'   => $this->tempDir . '/buf.log',
                ],
            ],
        ]);

        $logger = $manager->channel();
        $logger->info('Buffered entry');
        $logger->close(); // Should flush

        $content = file_get_contents($this->tempDir . '/buf.log');
        $this->assertStringContainsString('Buffered entry', $content);
    }

    public function testLogManagerPropertyHook(): void
    {
        $manager = new LogManager([
            'default'  => 'x',
            'channels' => ['x' => ['driver' => 'null']],
        ]);

        $this->assertSame('x', $manager->defaultChannel);
        $manager->defaultChannel = 'y';
        $this->assertSame('y', $manager->defaultChannel);
    }

    // ── Handler with custom formatter ─────────────────────────

    public function testHandlerCustomFormatter(): void
    {
        $path = $this->tempDir . '/custom-fmt.log';
        $handler = new StreamHandler($path);
        $handler->setFormatter(new LineFormatter(format: '{level}|{message}'));

        $handler->handle(new LogRecord(level: LogLevel::Error, message: 'hello'));
        $handler->close();

        $content = trim(file_get_contents($path));
        $this->assertSame('ERROR|hello', $content);
    }

    public function testHandlerPushProcessor(): void
    {
        $path = $this->tempDir . '/proc-handler.log';
        $handler = new StreamHandler($path, formatter: new JsonFormatter());
        $handler->pushProcessor(new UidProcessor());

        $handler->handle(new LogRecord(level: LogLevel::Info, message: 'proc'));
        $handler->close();

        $content = file_get_contents($path);
        $decoded = json_decode(trim($content), true);
        $this->assertArrayHasKey('uid', $decoded['extra']);
    }

    // ── Edge Cases ────────────────────────────────────────────

    public function testLoggerEmptyMessage(): void
    {
        $path = $this->tempDir . '/empty.log';
        $handler = new StreamHandler($path);
        $logger = new Logger([$handler]);

        $logger->info('');
        $logger->close();

        $this->assertFileExists($path);
    }

    public function testLoggerStringableMessage(): void
    {
        $stringable = new class implements \Stringable {
            public function __toString(): string { return 'StringableMsg'; }
        };

        $path = $this->tempDir . '/stringable.log';
        $handler = new StreamHandler($path);
        $logger = new Logger([$handler]);

        $logger->info($stringable);
        $logger->close();

        $content = file_get_contents($path);
        $this->assertStringContainsString('StringableMsg', $content);
    }

    public function testLogManagerProcessorsConfig(): void
    {
        $manager = new LogManager([
            'default'  => 'proc',
            'channels' => [
                'proc' => [
                    'driver'     => 'single',
                    'path'       => $this->tempDir . '/proc-conf.log',
                    'formatter'  => 'json',
                    'processors' => [
                        UidProcessor::class,
                    ],
                ],
            ],
        ]);

        $logger = $manager->channel();
        $logger->info('With processor');
        $logger->close();

        $content = file_get_contents($this->tempDir . '/proc-conf.log');
        $decoded = json_decode(trim($content), true);
        $this->assertArrayHasKey('uid', $decoded['extra']);
    }

    // ── RedactProcessor Extra Field Redaction ─────────────────

    public function testRedactProcessorRedactsExtraFields(): void
    {
        $processor = new RedactProcessor();
        $record = new LogRecord(
            level:   LogLevel::Info,
            message: 'test',
            extra:   ['token' => 'abc123', 'hostname' => 'server1'],
        );

        $result = $processor($record);
        $this->assertSame('********', $result->extra['token']);
        $this->assertSame('server1', $result->extra['hostname']);
    }

    public function testRedactProcessorRedactsMessageSensitiveData(): void
    {
        $processor = new RedactProcessor();
        $record = new LogRecord(
            level:   LogLevel::Info,
            message: 'User login with password=secret123 and token=abc-xyz',
        );

        $result = $processor($record);
        $this->assertStringNotContainsString('secret123', $result->message);
        $this->assertStringNotContainsString('abc-xyz', $result->message);
        $this->assertStringContainsString('password=********', $result->message);
        $this->assertStringContainsString('token=********', $result->message);
    }

    // ── LogRecord Datetime Microsecond Precision ──────────────

    public function testLogRecordDatetimeMicrosecondPrecision(): void
    {
        $record = new LogRecord(
            level:     LogLevel::Info,
            message:   'test',
            timestamp: 1700000000.123456,
        );

        $datetime = $record->datetime;
        // Should contain microsecond component
        $this->assertMatchesRegularExpression('/\.\d{6}/', $datetime);
    }

    // ── BufferHandler Shutdown Flush Parameter ────────────────

    public function testBufferHandlerAcceptsShutdownParam(): void
    {
        // Ensure backward compatibility: flushOnShutdown defaults to true
        $buffer = new BufferHandler(new NullHandler(), flushOnShutdown: false);
        $buffer->handle(new LogRecord(level: LogLevel::Info, message: 'test'));
        $this->assertSame(1, $buffer->count);
    }

    // ── LogManager Processor Validation ───────────────────────

    public function testLogManagerRejectsNonProcessorClass(): void
    {
        $manager = new LogManager([
            'default'  => 'test',
            'channels' => [
                'test' => [
                    'driver'     => 'single',
                    'path'       => $this->tempDir . '/reject-proc.log',
                    'formatter'  => 'json',
                    'processors' => [
                        \stdClass::class, // Not a ProcessorInterface
                    ],
                ],
            ],
        ]);

        // Suppress the E_USER_NOTICE triggered for invalid processor class
        $logger = @$manager->channel();
        $logger->info('Should work without the invalid processor');
        $logger->close();

        $content = file_get_contents($this->tempDir . '/reject-proc.log');
        $decoded = json_decode(trim($content), true);
        // Should not have any extra data from processors
        $this->assertArrayNotHasKey('extra', $decoded);
    }

    // ── Exception Depth Limit ─────────────────────────────────

    public function testLoggerExceptionDepthLimit(): void
    {
        // Create a chain of exceptions deeper than 10
        $exception = new \RuntimeException('base');
        for ($i = 0; $i < 15; $i++) {
            $exception = new \RuntimeException("level {$i}", 0, $exception);
        }

        $path = $this->tempDir . '/depth.log';
        $handler = new StreamHandler($path);
        $logger = new Logger(handlers: [$handler]);

        // Should not cause stack overflow
        $logger->error('Deep exception', ['exception' => $exception]);
        $logger->close();

        $this->assertFileExists($path);
    }
}
