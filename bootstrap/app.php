<?php

use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\EnsureMlApiToken;
use App\Http\Middleware\EnsureUserHasArea;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\VerifyEsp32ApiKey;
use App\Support\DatabaseUnavailable;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth' => Authenticate::class,
            'role' => RoleMiddleware::class,
            'area' => EnsureUserHasArea::class,
            'ml.token' => EnsureMlApiToken::class,
            'esp32.auth' => VerifyEsp32ApiKey::class,
        ]);

        // Audit trail for write requests, imports, exports and backups
        // (app/Http/Middleware/AuditRequest.php). Model changes themselves
        // are recorded by the Auditable trait.
        $middleware->web(append: [AuditRequest::class]);

        // Authorize by role before route-model binding resolves, so a
        // forbidden role (e.g. view-only SUPERVISOR) gets 403 on a write
        // URL regardless of whether the target record exists.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: RoleMiddleware::class,
        );
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Flips OPEN/IN_PROGRESS PM schedules to MISSED once their due_date
        // passes, even if nobody opens that PM's checklist — see
        // app/Console/Commands/MarkOverduePmSchedulesMissed.php. Needs the
        // server cron to actually call `php artisan schedule:run` every
        // minute, same as any Laravel scheduler.
        $schedule->command('pm-schedules:mark-overdue-missed')->dailyAt('00:05');

        // Same idea as the sweep above, for the Kedisiplinan PIC admin items
        // — see app/Console/Commands/MarkOverduePicDisciplineEntriesBreached.php.
        $schedule->command('pic-discipline:mark-overdue-breached')->dailyAt('00:10');

        // Daily check; database is created weekly and source code every two
        // weeks (config/backup.php), then copied to Google Drive when set up.
        $schedule->command('backup:scheduled')
            ->dailyAt(config('backup.schedule_time', '02:00'))
            ->timezone(config('app.timezone'))
            ->withoutOverlapping(120)
            ->when(fn () => (bool) config('backup.schedule_enabled'));

        // Audit Log retention: entries older than
        // activitylog.delete_records_older_than_days (365) are removed.
        $schedule->command('activitylog:clean --force')->dailyAt('01:30');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // The database host refusing connections is an infrastructure
        // hiccup, not a code bug, so it always gets the plain-language page,
        // even with APP_DEBUG on. The full exception still goes to the log.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! DatabaseUnavailable::matches($e)) {
                return null;
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Database sedang tidak bisa dihubungi. Coba lagi dalam 1 menit.',
                ], 503, ['Retry-After' => '60']);
            }

            return response()->view('errors.database', [
                'isRead' => $request->isMethod('GET') || $request->isMethod('HEAD'),
                'code' => DatabaseUnavailable::code($e),
                'time' => now(),
            ], 503, ['Retry-After' => '60']);
        });

        // Production never shows the debug page, even if APP_DEBUG was left
        // on in the server's .env.
        $exceptions->render(function (Throwable $e, Request $request) {
            // Callbacks run before Laravel's own handling of validation
            // redirects, login redirects and abort() responses, so those
            // must pass through untouched.
            if (! app()->isProduction()
                || $e instanceof HttpExceptionInterface
                || $e instanceof HttpResponseException
                || $e instanceof AuthenticationException
                || $e instanceof ValidationException
                || $request->is('api/*')
                || $request->expectsJson()) {
                return null;
            }

            return response()->view('errors.500', ['time' => now()], 500);
        });
    })->create();
