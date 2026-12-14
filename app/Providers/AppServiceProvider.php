<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Admin\Domain\Authorization\Ability;
use App\Modules\Catalog\Domain\Services\ProductHtmlSanitizer;
use App\Modules\Commerce\Domain\Models\CommerceSettingMemo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Configuration du sanitizer construite une seule fois par requête.
        $this->app->singleton(ProductHtmlSanitizer::class);

        // Paramètres commerce mémorisés le temps d'une requête (réinitialisés entre requêtes/jobs).
        $this->app->scoped(CommerceSettingMemo::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Builder::defaultStringLength(191);

        // PERF-01 : hors production, tout chargement paresseux (N+1) lève une exception —
        // les tests et le développement local révèlent ainsi les requêtes en boucle.
        Model::preventLazyLoading(! $this->app->isProduction());

        // SEC-04 : login back-office limité par couple email+IP, par IP et par email.
        RateLimiter::for('admin-login', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(5)->by('pair:'.$email.'|'.$request->ip()),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
                Limit::perHour(50)->by('email:'.$email),
            ];
        });

        // Mot de passe oublié du back-office : envois et essais de jeton bornés.
        RateLimiter::for('admin-password', function (Request $request): array {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(5)->by('ip:'.$request->ip()),
                Limit::perHour(10)->by('email:'.$email),
            ];
        });

        // TRK-01 : beacon public limité par IP.
        RateLimiter::for('behavior-beacon', fn (Request $request) => Limit::perMinute(
            (int) config('behavior.beacon.per_minute', 60)
        )->by('beacon:'.$request->ip()));

        // SEC-02 : une Gate par capacité du back-office (matrice dans Role::abilities()).
        foreach (Ability::cases() as $ability) {
            Gate::define($ability->value, fn (User $user): bool => $user->hasAbility($ability));
        }
    }
}
