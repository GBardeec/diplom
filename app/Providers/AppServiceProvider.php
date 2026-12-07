<?php

namespace App\Providers;

use App\Services\Parse\DataProvider\SkillsDataProvider;
use App\Services\Parse\DataProvider\VacancyDataProvider;
use App\Services\Parse\Interfaces\ParserInterface;
use App\Services\Parse\Parser;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ParserInterface::class, Parser::class);

        foreach ([SkillsDataProvider::class, VacancyDataProvider::class] as $provider) {
            $this->app->when($provider)->needs(Client::class)->give(fn () => new Client([
                'base_uri' => 'https://career.habr.com',
                'timeout' => 30,
                'connect_timeout' => 10,
                'allow_redirects' => false,
            ]));
            $this->app->singleton($provider);
        }
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);
    }
}
