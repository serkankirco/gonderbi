<?php

namespace App\Providers;

use Anthropic\Client;
use App\Domain\Supply\Ai\CategorySuggester;
use App\Domain\Supply\Ai\ClaudeCategorySuggester;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CategorySuggester::class, fn () => new ClaudeCategorySuggester(
            new Client(
                apiKey: config('services.anthropic.key'),
                requestOptions: ['transporter' => new GuzzleClient(['timeout' => 300.0]), 'maxRetries' => 2],
            ),
            config('services.anthropic.model'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
