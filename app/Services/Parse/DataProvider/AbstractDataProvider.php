<?php

namespace App\Services\Parse\DataProvider;

use App\Services\Parse\Interfaces\DataProviderInterface;
use Exception;
use GuzzleHttp\Client as GuzzleClient;

abstract class AbstractDataProvider implements DataProviderInterface
{
    protected string $endpoint;
    protected int $batchSize = 500;
    protected int $maxPages = 1000;
    protected int $pageDelay = 2;
    protected int $maxRetries = 3;
    protected int $retryDelay = 5;

    public function __construct(protected GuzzleClient $client)
    {
    }

    public function get(array $additionalParams = []): void
    {
        $this->persist($this->collect($additionalParams));
    }

    public function collect(array $additionalParams = []): array
    {
        $page = 1;
        $preparedData = [];

        while (true) {
            if ($page > $this->maxPages) {
                throw new \RuntimeException('External API pagination limit exceeded.');
            }
            $queryParams = array_merge([
                'page' => $page,
                'per_page' => 100,
            ], $additionalParams);

            $response = $this->client->get($this->endpoint, [
                'query' => $queryParams,
            ]);

            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException('Unexpected external API status.');
            }
            $responseBody = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($responseBody) || !isset($responseBody['list']) || !is_array($responseBody['list']) || !array_is_list($responseBody['list'])) {
                throw new \UnexpectedValueException('Invalid external API list.');
            }
            $data = $responseBody['list'];

            if (empty($data)) {
                break;
            }

            foreach ($data as $item) {
                if (!is_array($item)) {
                    throw new \UnexpectedValueException('Invalid external API record.');
                }
                $preparedData[] = $this->prepareData($item);
            }

            $page++;
            echo "Processed page {$page}, total records: " . ($page * 100) . "\n";
            sleep($this->pageDelay);
        }

        return $preparedData;
    }

    public function persist(array $dataToSave): void
    {
        foreach (array_chunk($dataToSave, $this->batchSize) as $batch) {
            $this->saveWithRetry($batch);
        }

        echo "Import completed!\n";
    }

    protected function saveWithRetry(array $dataToSave, int $attempt = 1): void
    {
        try {
            $this->save($dataToSave);
        } catch (Exception $e) {
            if ($attempt >= $this->maxRetries) {
                throw new Exception("Failed to save after {$this->maxRetries} attempts: " . $e->getMessage());
            }

            sleep($this->retryDelay * $attempt);
            $this->saveWithRetry($dataToSave, $attempt + 1);
        }
    }

    abstract protected function prepareData(array $item): array;

    abstract protected function save(array $dataToSave): void;
}
