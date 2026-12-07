<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class MarketDataUnavailableException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => 'Данные рынка пока недоступны. Повторите попытку после обновления вакансий.'], 503);
    }
}
