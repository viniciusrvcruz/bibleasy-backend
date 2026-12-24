<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Support\Interfaces\SupportServiceInterface;
use App\Services\Support\OlieFlowSupportService;
use App\Services\VerseImage\Adapters\YouVersionVerseImageAdapter;
use App\Services\VerseImage\Interfaces\VerseImageProviderInterface;
use App\Support\ChapterRateLimit;
use App\Support\VerseImageRateLimit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SupportServiceInterface::class, OlieFlowSupportService::class);
        $this->app->bind(VerseImageProviderInterface::class, YouVersionVerseImageAdapter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! app()->isProduction());

        JsonResource::withoutWrapping();

        ChapterRateLimit::register();
        VerseImageRateLimit::register();
    }
}
