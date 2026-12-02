<?php
declare(strict_types=1);

namespace App\Test\TestCase\Log\Formatter;

use App\Core\RequestContext;
use App\Log\Formatter\RedactingJsonFormatter;
use Cake\TestSuite\TestCase;
use RuntimeException;

class RedactingJsonFormatterTest extends TestCase
{
    protected function tearDown(): void
    {
        RequestContext::clear();
        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function formatToArray(string $message, array $context = []): array
    {
        $line = (new RedactingJsonFormatter())->format('info', $message, $context);
        $this->assertStringEndsWith("\n", $line);
        $this->assertStringNotContainsString("\n", rtrim($line, "\n"), 'one record per line');

        return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    }

    public function testRecordShapeIncludesRequestId(): void
    {
        RequestContext::setRequestId('req-abc-123');
        $record = $this->formatToArray('hello');

        $this->assertSame('info', $record['level']);
        $this->assertSame('hello', $record['message']);
        $this->assertSame('req-abc-123', $record['request_id']);
        $this->assertSame('app', $record['channel']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}/', $record['ts']);
        $this->assertArrayNotHasKey('context', $record);
    }

    public function testSensitiveKeysAreRedactedAtAnyDepth(): void
    {
        $record = $this->formatToArray('x', [
            'password' => 'p1',
            'DB_PASSWORD' => 'p2',
            'Authorization' => 'Bearer abc',
            'nested' => ['api_token' => 't', 'client_secret' => 's', 'card_number' => '4111', 'ok' => 'visible'],
            'company' => 'Acme',
        ]);
        $json = json_encode($record, JSON_THROW_ON_ERROR);

        foreach (['p1', 'p2', 'Bearer abc', '"t"', '"s"', '4111'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->assertSame('visible', $record['context']['nested']['ok']);
        $this->assertSame('Acme', $record['context']['company'], 'non-sensitive keys are kept');
    }

    public function testThrowableIsSummarised(): void
    {
        $record = $this->formatToArray('x', ['exception' => new RuntimeException('bad', 7)]);

        $this->assertSame(
            ['class' => RuntimeException::class, 'message' => 'bad', 'code' => 7],
            $record['context']['exception'],
        );
    }

    public function testScopeKeyIsDropped(): void
    {
        $record = $this->formatToArray('x', ['scope' => ['a'], 'k' => 1]);
        $this->assertSame(['k' => 1], $record['context']);
    }
}
