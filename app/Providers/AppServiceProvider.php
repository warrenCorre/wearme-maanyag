<?php

namespace App\Providers;

use App\Models\Product;
use App\Observers\ProductInventoryObserver;
use App\Services\GeminiClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeGeminiClient;

class AppServiceProvider extends ServiceProvider
{
    public const ASSISTANT_LIMIT_MESSAGE = 'You are sending questions faster than I can answer. Please wait a minute, then ask again.';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (! config('services.gemini.demo_fake', false)) {
            return;
        }

        if (! $this->app->environment('local') || ! class_exists(FakeGeminiClient::class)) {
            throw new LogicException('The local Assistant demo fake cannot be started. No provider request was made.');
        }

        $this->app->bind(GeminiClient::class, FakeGeminiClient::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Product::observe(ProductInventoryObserver::class);

        Password::defaults(function (): Password {
            $rule = Password::min(10)->letters()->numbers();

            return $this->app->isProduction() ? $rule->uncompromised() : $rule;
        });

        RateLimiter::for('assistant', function (Request $request): array {
            $key = 'assistant:'.($request->user()?->id ?: $request->ip());
            $tooMany = function (Request $request, array $headers): Response {
                if ($request->expectsJson()) {
                    return response()->json([
                        'result' => ['status' => 'unavailable', 'message' => self::ASSISTANT_LIMIT_MESSAGE],
                    ], 429, $headers);
                }

                return response()->view('errors.429', [], 429, $headers);
            };

            return [
                Limit::perMinute((int) config('assistant.questions_per_minute', 10))->by($key.':minute')->response($tooMany),
                Limit::perDay((int) config('assistant.questions_per_day', 200))->by($key.':day')->response($tooMany),
            ];
        });
    }
}
