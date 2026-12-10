<?php

namespace App\Providers;

use Anthropic\Client;
use App\Domain\Catalog\Ai\ClaudeContentRewriter;
use App\Domain\Catalog\Ai\ContentRewriter;
use App\Domain\Catalog\Search\DatabaseProductSearch;
use App\Domain\Catalog\Search\MeiliProductSearch;
use App\Domain\Catalog\Search\ProductSearch;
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
        $this->app->bind(ProductSearch::class, fn ($app) => config('scout.driver') === 'meilisearch'
            ? new MeiliProductSearch($app->make(\Meilisearch\Client::class))
            : new DatabaseProductSearch);
        $this->app->bind(Client::class, fn () => new Client(
            apiKey: config('services.anthropic.key'),
            requestOptions: ['transporter' => new GuzzleClient(['timeout' => 300.0]), 'maxRetries' => 2],
        ));
        $this->app->bind(CategorySuggester::class, fn ($app) => new ClaudeCategorySuggester(
            $app->make(Client::class),
            config('services.anthropic.model'),
        ));
        $this->app->bind(ContentRewriter::class, fn ($app) => new ClaudeContentRewriter($app->make(Client::class)));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
