<?php

namespace App\Providers;

use App\Models\Enterprise;
use App\Models\JobVacancySubmission;
use App\Models\StudyProgram;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Inertia::setRootView('inertia-app');
        // Otorgar acceso implícito a todos los permisos para roles administrativos
        Gate::before(function ($user, $ability) {
            if ($user && (
                in_array($user->role, ['Admin', 'Administrador', 'Director']) ||
                (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['Admin', 'Administrador', 'Director']))
            )) {
                return true;
            }

            return null;
        });

        // Acceso a todos los submódulos de la Bolsa de Trabajo
        Gate::define('administrar-bolsa-trabajo', fn (User $user): bool => JobVacancySubmission::userCanManage($user));

        View::composer('*', function ($view) {
            $view->with('enterprise', Enterprise::getDefault());
        });

        View::composer('admin.components.nav-header', function ($view) {
            $view->with('headerPrograms', StudyProgram::where('is_active', true)->ordered()->with('meta')->get());
        });

        // Configuración de limitador de tasa (Rate Limiter) para login
        RateLimiter::for('login', function (Request $request) {
            $email = (string) $request->input('email');
            $throttleKey = Str::transliterate(Str::lower($email).'|'.$request->ip());

            return [
                Limit::perMinute(5)->by($throttleKey)->response(function (Request $request, array $headers) {
                    $retryAfter = $headers['Retry-After'] ?? 60;

                    return back()->withErrors([
                        'email' => __('auth.throttle', [
                            'seconds' => $retryAfter,
                            'minutes' => (int) ceil($retryAfter / 60),
                        ]),
                    ])->onlyInput('email');
                }),
                Limit::perMinute(10)->by($request->ip()),
            ];
        });

        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
    }
}
