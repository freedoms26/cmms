<?php

namespace App\Support\Audit;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes manual audit entries (sign-in, import, export, backup, user
 * management). A failure to write the entry is logged and swallowed: the
 * audit trail must never break the action the user was doing.
 */
class AuditLogger
{
    /** Request keys whose values never reach the audit trail. */
    public const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'current_password', 'new_password',
        'token', 'remember', 'remember_token', 'api_key', 'secret',
        'two_factor_secret', 'two_factor_recovery_codes', 'code', 'recovery_code',
    ];

    /**
     * @param  array<string, mixed>  $properties
     */
    public static function log(
        string $logName,
        string $event,
        string $description,
        array $properties = [],
        ?Model $subject = null,
        ?Model $causer = null,
    ): ?AuditLog {
        try {
            $logger = activity($logName)
                ->event($event)
                ->withProperties($properties);

            if ($subject !== null) {
                $logger->performedOn($subject);
            }

            if ($causer !== null) {
                $logger->causedBy($causer);
            }

            /** @var AuditLog|null */
            return $logger->log($description);
        } catch (Throwable $e) {
            Log::error('Audit log write failed', [
                'log_name' => $logName,
                'event' => $event,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Request input with secrets masked, uploaded files reduced to their
     * name and size, and long values cut so one entry stays small.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<array-key, mixed>
     */
    public static function sanitizeInput(array $input, int $depth = 0): array
    {
        $clean = [];

        foreach ($input as $key => $value) {
            // Form plumbing, not something the user entered.
            if (in_array($key, ['_token', '_method'], true)) {
                continue;
            }

            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[hidden]';

                continue;
            }

            if ($value instanceof UploadedFile) {
                $clean[$key] = ['file' => $value->getClientOriginalName(), 'size' => $value->getSize()];
            } elseif (is_array($value)) {
                $clean[$key] = $depth >= 2
                    ? '['.count($value).' items]'
                    : self::sanitizeInput(array_slice($value, 0, 50, true), $depth + 1);
            } elseif (is_string($value) && mb_strlen($value) > 300) {
                $clean[$key] = mb_substr($value, 0, 300).'…';
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
