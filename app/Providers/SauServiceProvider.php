<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ReviewGateway;
use App\Infrastructure\Sau\HttpReviewGateway;
use App\Infrastructure\Sau\SauErrorMapper;
use App\Infrastructure\Sau\SauResponseMapper;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

final class SauServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ReviewGateway::class, function (Application $app): ReviewGateway {
            /** @var \Illuminate\Config\Repository $config */
            $config = $app->make(Repository::class);
            $standIn = $config->get('services.sau.gateway');

            // Browser tests replace the review platform. Refused in production, whatever the setting.
            if (is_string($standIn) && is_a($standIn, ReviewGateway::class, true) && ! $app->isProduction()) {
                return $app->make($standIn);
            }

            return new HttpReviewGateway(
                http: $app->make(Factory::class),
                responses: new SauResponseMapper,
                errors: new SauErrorMapper,
                baseUrl: (string) ($config->get('services.sau.base_url') ?? ''),
                apiKey: (string) ($config->get('services.sau.key') ?? ''),
                timeoutSeconds: $config->integer('services.sau.timeout'),
            );
        });
    }
}
