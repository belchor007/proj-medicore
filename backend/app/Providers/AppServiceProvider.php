<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-users', fn (User $user): bool => $user->role === 'admin');
        Gate::define('manage-clinic', fn (User $user): bool => $user->role === 'admin');
        Gate::define('view-appointments', fn (User $user): bool => in_array($user->role, ['admin', 'recepcao', 'medico'], true));
        Gate::define('manage-appointments', fn (User $user): bool => in_array($user->role, ['admin', 'recepcao'], true));
        Gate::define('medical-workspace', fn (User $user): bool => $user->role === 'medico');
        Gate::define('finance-workspace', fn (User $user): bool => $user->role === 'financeiro');
        Gate::define('reception-billing', fn (User $user): bool => $user->role === 'recepcao');
        Gate::define('access-patients', function (User $user): bool {
            $method = request()->method();

            return match (true) {
                in_array($method, ['GET', 'HEAD'], true) => in_array($user->role, ['admin', 'medico', 'recepcao'], true),
                in_array($method, ['POST', 'PUT', 'PATCH'], true) => in_array($user->role, ['admin', 'recepcao'], true),
                $method === 'DELETE' => $user->role === 'admin',
                default => false,
            };
        });
    }
}
