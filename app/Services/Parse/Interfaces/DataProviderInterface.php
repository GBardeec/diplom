<?php

namespace App\Services\Parse\Interfaces;

interface DataProviderInterface
{
    public function get(array $additionalParams = []): void;

    public function collect(array $additionalParams = []): array;

    public function persist(array $dataToSave): void;
}
