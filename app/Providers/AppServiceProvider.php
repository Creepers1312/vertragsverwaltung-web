<?php

namespace App\Providers;

use App\Support\Benutzerquelle;
use App\Support\Geraete;
use App\Support\Protokoll;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        Password::defaults(fn () => Password::min(10));

        // Links in E-Mails und auf der Kommandozeile immer mit der eingestellten Adresse
        URL::forceRootUrl(config('app.url'));
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Nur eingetragenen Reverse Proxys wird die Absenderadresse geglaubt
        if ($proxys = config('app.trusted_proxies')) {
            TrustProxies::at(array_map('trim', explode(',', $proxys)));
        }

        Auth::provider('geraete', fn ($app, array $config) => new Benutzerquelle($app['hash'], $config['model']));
        Event::listen(fn (Logout|CurrentDeviceLogout $e) => Geraete::vergessen());
        Event::listen(fn (NotificationSent $e) => Protokoll::mailVerschickt($e->notification::class));
        Event::listen(fn (JobFailed $e) => Protokoll::aufgabeGescheitert($e->job->resolveName()));

        RateLimiter::for('zugang', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('sicherung', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id));
        RateLimiter::for('mailserver', fn (Request $request) => Limit::perMinute(10)->by($request->user()->id));
    }
}
