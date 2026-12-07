<?php

namespace Tests\Unit;

use App\Services\Parse\DataProvider\AbstractDataProvider;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ImportProbeProvider extends AbstractDataProvider
{
    protected string $endpoint = '/vacancies';
    protected int $pageDelay = 0;
    public bool $persisted = false;

    public function limit(int $pages): void
    {
        $this->maxPages = $pages;
    }

    protected function prepareData(array $item): array
    {
        return $item;
    }

    protected function save(array $dataToSave): void
    {
        $this->persisted = true;
    }
}
class ImportSecurityTest extends TestCase
{
    private function provider(array $responses): ImportProbeProvider
    {
        return new ImportProbeProvider(new Client([
            'handler' => HandlerStack::create(new MockHandler($responses)),
            'base_uri' => 'https://career.habr.com',
            'allow_redirects' => false,
        ]));
    }

    public static function malformedResponses(): array
    {
        return [
            'invalid JSON' => ['{'],
            'missing list' => ['{}'],
            'null list' => ['{"list":null}'],
            'string list' => ['{"list":"error"}'],
            'non-list array' => ['{"list":{"a":{}}}'],
            'invalid record' => ['{"list":["bad"]}'],
        ];
    }

    #[DataProvider('malformedResponses')]
    public function test_malformed_api_response_does_not_reach_persistence(string $body): void
    {
        $provider = $this->provider([new Response(200, [], $body)]);
        try {
            $provider->get();
            $this->fail('Malformed response accepted');
        } catch (\JsonException|\UnexpectedValueException $error) {
            $this->assertFalse($provider->persisted);
        }
    }

    public function test_redirect_is_rejected_without_persisting_data(): void
    {
        $provider = $this->provider([new Response(302, ['Location' => 'http://127.0.0.1/private'])]);
        $this->expectException(\RuntimeException::class);
        try {
            $provider->get();
        } finally {
            $this->assertFalse($provider->persisted);
        }
    }

    public function test_pagination_is_bounded(): void
    {
        $provider = $this->provider([new Response(200, [], '{"list":[{"id":1}]}')]);
        $provider->limit(1);
        $this->expectException(\RuntimeException::class);
        ob_start();
        try {
            $provider->get();
        } finally {
            ob_end_clean();
            $this->assertFalse($provider->persisted);
        }
    }

    public function test_failed_later_page_does_not_save_partial_data(): void
    {
        $provider = $this->provider([new Response(200, [], '{"list":[{"id":1}]}'),new Response(200, [], '{')]);
        $this->expectException(\JsonException::class);
        ob_start();
        try {
            $provider->get();
        } finally {
            ob_end_clean();
            $this->assertFalse($provider->persisted);
        }
    }

    public function test_valid_empty_list_is_a_successful_end_of_import(): void
    {
        $this->assertSame([], $this->provider([new Response(200, [], '{"list":[]}')])->collect());
    }
}
