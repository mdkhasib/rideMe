<?php

namespace App\Providers;

use App\Contracts\MapsProvider;
use App\Contracts\PaymentGateway;
use App\Contracts\SmsGateway;
use App\Services\Maps\HaversineMapsProvider;
use App\Services\Payments\FakePaymentGateway;
use App\Services\Sms\LogSmsGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Real SMS providers get a class in app/Services/Sms and a line here.
        $this->app->bind(SmsGateway::class, fn () => match (config('rideme.sms.driver')) {
            'log' => new LogSmsGateway,
            default => throw new InvalidArgumentException('Unknown SMS driver: '.config('rideme.sms.driver')),
        });

        $this->app->bind(MapsProvider::class, fn () => match (config('rideme.maps.driver')) {
            'haversine' => new HaversineMapsProvider,
            default => throw new InvalidArgumentException('Unknown maps driver: '.config('rideme.maps.driver')),
        });

        $this->app->bind(PaymentGateway::class, fn () => match (config('rideme.payments.driver')) {
            'fake' => new FakePaymentGateway,
            default => throw new InvalidArgumentException('Unknown payment driver: '.config('rideme.payments.driver')),
        });
    }

    public function boot(): void
    {
        // @taka($paisa) prints an amount stored in paisa as taka.
        Blade::directive('taka', fn (string $expression): string => "<?php echo e(\App\Support\Money::format($expression)); ?>");

        RateLimiter::for('otp', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by(
            $request->user()?->id ?: $request->ip()
        ));
    }
}
