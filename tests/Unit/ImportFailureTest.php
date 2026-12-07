<?php

namespace Tests\Unit;

use App\Services\Parse\DataProvider\AbstractDataProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RetryProbeProvider extends AbstractDataProvider
{
    protected string $endpoint = '/vacancies';
    protected int $retryDelay = 0;
    protected int $pageDelay = 0;
    public int $attempts = 0;
    public int $failures = 0;
    public bool $saved = false;

    protected function prepareData(array $item): array
    {
        return $item;
    }

    protected function save(array $dataToSave): void
    {
        $this->attempts++;
        if ($this->attempts <= $this->failures) {
            throw new \RuntimeException('simulated transient storage error');
        }
        $this->saved = true;
    }
}
class ImportFailureTest extends TestCase
{
    private function provider(array $responses): RetryProbeProvider
    {
        return new RetryProbeProvider(new Client(['handler' => HandlerStack::create(new MockHandler($responses)),'base_uri' => 'https://career.habr.com','http_errors' => false,'allow_redirects' => false]));
    }

    public static function errorStatuses(): array
    {
        return array_combine(array_map('strval', [204,301,302,307,400,401,403,404,429,500,502,503]), array_map(fn ($status) => [$status], [204,301,302,307,400,401,403,404,429,500,502,503]));
    }

    #[DataProvider('errorStatuses')]
    public function test_non_success_status_does_not_save_data(int $status): void
    {
        $provider = $this->provider([new Response($status, [], '{"list":[{"id":1}]}')]);
        $this->expectException(\RuntimeException::class);
        try {
            $provider->get();
        } finally {
            $this->assertFalse($provider->saved);
            $this->assertSame(0, $provider->attempts);
        }
    }

    public function test_connection_failure_does_not_save_data(): void
    {
        $provider = $this->provider([new ConnectException('simulated timeout', new Request('GET', 'https://career.habr.com/vacancies'))]);
        $this->expectException(ConnectException::class);
        try {
            $provider->get();
        } finally {
            $this->assertFalse($provider->saved);
        }
    }

    public function test_invalid_utf8_response_does_not_save_data(): void
    {
        $provider = $this->provider([new Response(200, [], "{\"list\":[{\"id\":\"\xFF\"}]}")]);
        $this->expectException(\JsonException::class);
        try {
            $provider->get();
        } finally {
            $this->assertFalse($provider->saved);
        }
    }

    public function test_excessively_nested_json_does_not_save_data(): void
    {
        $provider = $this->provider([new Response(200, [], str_repeat('[', 600) . '0' . str_repeat(']', 600))]);
        $this->expectException(\JsonException::class);
        try {
            $provider->get();
        } finally {
            $this->assertFalse($provider->saved);
        }
    }

    public function test_transient_storage_failure_is_retried_to_success(): void
    {
        $provider = $this->provider([]);
        $provider->failures = 2;
        ob_start();
        try {
            $provider->persist([['id' => 1]]);
        } finally {
            ob_end_clean();
        }
        $this->assertSame(3, $provider->attempts);
        $this->assertTrue($provider->saved);
    }

    public function test_permanent_failure_stops_after_three_attempts(): void
    {
        $provider = $this->provider([]);
        $provider->failures = 100;
        try {
            $provider->persist([['id' => 1]]);
            $this->fail('Failure swallowed');
        } catch (\Exception $error) {
            $this->assertStringContainsString('3 attempts', $error->getMessage());
        }
        $this->assertSame(3, $provider->attempts);
        $this->assertFalse($provider->saved);
    }

    public function test_pagination_advances_until_empty_page_without_losing_records(): void
    {
        $provider = $this->provider([new Response(200, [], '{"list":[{"id":1}]}'),new Response(200, [], '{"list":[{"id":2}]}'),new Response(200, [], '{"list":[]}')]);
        ob_start();
        try {
            $items = $provider->collect();
        } finally {
            ob_end_clean();
        }
        $this->assertSame([['id' => 1],['id' => 2]], $items);
        $this->assertFalse($provider->saved);
    }
}
