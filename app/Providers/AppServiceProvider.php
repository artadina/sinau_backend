<?php

namespace App\Providers;

use App\Models\ForumReport;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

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
        // FR-L04: password reset links always use the configured application host.
        ResetPassword::createUrlUsing(static function (User $user, string $token): string {
            $path = route('password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], false);

            return rtrim((string) config('app.url'), '/').$path;
        });

        // FR-A15: keep the sidebar badge accurate on every Admin page.
        View::composer('layouts.admin', function (ViewInstance $view): void {
            $view->with(
                'pendingForumReports',
                ForumReport::query()->where('status', 'pending')->count(),
            );
        });

        // FR-L01, FR-L03, FR-L04, FR-L35, FR-L39: apply configured per-user limits to write routes.
        foreach ([
            'api-login' => [5, 'Terlalu banyak percobaan login. Silakan coba lagi beberapa saat.'],
            'api-register' => [5, 'Terlalu banyak percobaan. Silakan coba lagi beberapa saat.'],
            'api-forgot-password' => [3, 'Terlalu banyak permintaan reset password. Silakan coba lagi beberapa saat.'],
            'api-forum-topics' => [
                (int) config('forum.rate_limits.topics_per_minute'),
                'Terlalu banyak membuat topik. Silakan coba lagi beberapa saat.',
            ],
            'api-forum-replies' => [
                (int) config('forum.rate_limits.replies_per_minute'),
                'Terlalu banyak mengirim balasan. Silakan coba lagi beberapa saat.',
            ],
            'api-forum-reports' => [
                (int) config('forum.rate_limits.reports_per_minute'),
                'Terlalu banyak mengirim laporan. Silakan coba lagi beberapa saat.',
            ],
            'api-unit-reading-download' => [
                (int) config('reading_downloads.rate_limits.unit_per_minute'),
                'Terlalu banyak mengunduh bacaan unit. Silakan coba lagi beberapa saat.',
            ],
            'api-module-reading-download' => [
                (int) config('reading_downloads.rate_limits.module_per_minute'),
                'Terlalu banyak mengunduh bacaan modul. Silakan coba lagi beberapa saat.',
            ],
            'api-certificate-verify' => [10, 'Terlalu banyak verifikasi sertifikat. Silakan coba lagi beberapa saat.'],
        ] as $name => [$perMinute, $message]) {
            RateLimiter::for($name, static function (Request $request) use ($name, $perMinute, $message): Limit {
                return Limit::perMinute($perMinute)
                    ->by(str_starts_with($name, 'api-forum-')
                        || in_array($name, [
                            'api-unit-reading-download',
                            'api-module-reading-download',
                        ], true)
                        ? 'user:'.$request->user()->id
                        : $request->ip())
                    ->response(static fn (Request $request, array $headers): JsonResponse => response()->json(
                        ['message' => $message],
                        429,
                        $headers,
                    ));
            });
        }
    }
}
