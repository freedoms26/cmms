<?php

namespace App\Support\Audit;

use Closure;
use Spatie\Activitylog\Contracts\LoggablePipe;
use Spatie\Activitylog\EventLogBag;

/**
 * Keeps the fact that a secret column changed (the row stays in the diff)
 * but replaces its value, so a password hash never reaches the trail.
 */
class MaskSecretsPipe implements LoggablePipe
{
    public const MASK = '[hidden]';

    /** Never stored as a value in the trail, whatever the model. */
    public const SECRET_COLUMNS = [
        'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'api_key', 'api_token',
    ];

    public function handle(EventLogBag $event, Closure $next): EventLogBag
    {
        foreach (['attributes', 'old'] as $side) {
            foreach (self::SECRET_COLUMNS as $column) {
                if (array_key_exists($column, $event->changes[$side] ?? [])) {
                    $event->changes[$side][$column] = self::MASK;
                }
            }
        }

        return $next($event);
    }
}
