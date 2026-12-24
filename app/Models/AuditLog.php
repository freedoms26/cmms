<?php

namespace App\Models;

use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * @property string|null $causer_name
 * @property string|null $causer_role
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $method
 * @property string|null $url
 * @property string|null $route_name
 *
 * One audit-trail entry. Append-only: nothing in the app edits or deletes
 * these rows; only `activitylog:clean` removes them once they pass the
 * retention window (config/activitylog.php).
 */
class AuditLog extends Activity
{
    public const LOG_DATA = 'data';

    public const LOG_AUTH = 'auth';

    public const LOG_IMPORT = 'import';

    public const LOG_EXPORT = 'export';

    public const LOG_BACKUP = 'backup';

    public const LOG_USER_MANAGEMENT = 'user-management';

    /** A write request that changed no audited model (bulk query, untracked table). */
    public const LOG_REQUEST = 'request';

    public const CATEGORIES = [
        self::LOG_DATA => 'Data change',
        self::LOG_AUTH => 'Sign-in',
        self::LOG_IMPORT => 'Import',
        self::LOG_EXPORT => 'Export / download',
        self::LOG_BACKUP => 'Backup',
        self::LOG_USER_MANAGEMENT => 'User management',
        self::LOG_REQUEST => 'Other request',
    ];

    /** Events that need a second look when scanning the list. */
    public const ALERT_EVENTS = ['deleted', 'login_failed', 'lockout', 'user_deleted', 'role_changed'];

    protected static function booted(): void
    {
        static::creating(function (AuditLog $log) {
            $log->fillRequestContext();
        });
    }

    public function fillRequestContext(): void
    {
        $causer = $this->causer;

        if ($causer instanceof User) {
            $this->causer_name ??= $causer->name;
            $this->causer_role ??= $causer->role;
        }

        $request = app()->bound('request') ? request() : null;

        if ($request === null || $request->route() === null) {
            return;
        }

        $this->ip_address ??= $request->ip();
        $this->user_agent ??= Str::limit((string) $request->userAgent(), 500, '');
        $this->method ??= $request->method();
        $this->url ??= $request->fullUrl();
        $this->route_name ??= $request->route()->getName();
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->log_name] ?? Str::headline((string) $this->log_name);
    }

    public function eventLabel(): string
    {
        return Str::of((string) ($this->event ?: $this->description))->replace(['_', '-'], ' ')->ucfirst()->toString();
    }

    public function isAlert(): bool
    {
        return in_array($this->event, self::ALERT_EVENTS, true);
    }

    public static function moduleLabel(?string $subjectType): ?string
    {
        if ($subjectType === null) {
            return null;
        }

        // Split on case changes but keep acronyms together: PMSchedule -> PM Schedule.
        return preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', ' ', class_basename($subjectType));
    }

    public function subjectLabel(): ?string
    {
        $module = self::moduleLabel($this->subject_type);

        return $module === null ? null : $module.' #'.$this->subject_id;
    }

    /**
     * Old/new pairs for every attribute the entry recorded, in the order
     * the model reported them. Created entries have no old value and
     * deleted entries have no new one.
     *
     * @return list<array{field: string, old: mixed, new: mixed}>
     */
    public function diff(): array
    {
        $new = (array) ($this->properties['attributes'] ?? []);
        $old = (array) ($this->properties['old'] ?? []);

        $rows = [];

        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $field) {
            $rows[] = [
                'field' => $field,
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ];
        }

        return $rows;
    }

    /** Properties that are not part of the old/new diff (import counts, filters, flash message, ...). */
    /**
     * @return array<string, mixed>
     */
    public function context(): array
    {
        return collect($this->properties ?? [])->except(['attributes', 'old'])->all();
    }

    public function summary(): string
    {
        $context = $this->context();

        if (isset($context['message']) && is_string($context['message'])) {
            return Str::limit($context['message'], 90);
        }

        $count = count($this->diff());

        if ($count > 0) {
            $fields = $count === 1 ? '1 field' : $count.' fields';

            return match ($this->event) {
                'updated' => $fields.' changed',
                'deleted' => $fields.' kept as last values',
                default => $fields.' recorded',
            };
        }

        if (isset($context['counts']) && is_array($context['counts'])) {
            /** @var array<string, array<string, int>> $counts */
            $counts = $context['counts'];

            return collect($counts)
                ->map(fn ($events, $module) => self::moduleLabel($module).': '.collect($events)->map(fn ($n, $e) => "$n $e")->implode(', '))
                ->implode('; ');
        }

        return '';
    }

    public static function formatValue(mixed $value): string
    {
        if ($value === null) {
            return '(empty)';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '(unreadable value)';
        }

        return (string) $value;
    }
}
