<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use App\Support\Audit\AuditContext;
use App\Support\Audit\AuditLogger;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\Activitylog\Facades\LogBatch;
use Symfony\Component\HttpFoundation\Response;

/**
 * Request-level part of the audit trail, so no controller has to remember it:
 *
 * - every write request runs inside one batch, so all entries one click
 *   produced share a batch_uuid;
 * - an import route is recorded as one entry with per-model totals instead
 *   of one row per imported record;
 * - export, download and PDF routes are recorded with their filters;
 * - backup actions are recorded with their outcome;
 * - a write request that changed no audited model (bulk query builder
 *   update, untracked table) still leaves a "request" entry, so nothing a
 *   user does is invisible.
 */
class AuditRequest
{
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** Paths whose writes are recorded elsewhere or are UI chatter. */
    private const IGNORED_PATHS = ['livewire*', 'logout', 'login', 'two-factor-challenge', 'up'];

    public function __construct(private AuditContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is(...self::IGNORED_PATHS)) {
            return $next($request);
        }

        $user = $request->user();
        $user = $user instanceof Model ? $user : null;
        $category = $this->category($request);
        $isWrite = in_array($request->method(), self::WRITE_METHODS, true);

        if (! $isWrite && $category !== AuditLog::LOG_EXPORT) {
            return $next($request);
        }

        if (! $isWrite) {
            $response = $next($request);

            if ($user !== null && $response->getStatusCode() < 400) {
                $this->logExport($request, $response, $user);
            }

            return $response;
        }

        LogBatch::startBatch();
        $batch = LogBatch::getUuid();

        if ($category === AuditLog::LOG_IMPORT) {
            $this->context->startAggregating();
        }

        try {
            $response = $next($request);
        } finally {
            $counts = $category === AuditLog::LOG_IMPORT ? $this->context->stopAggregating() : [];
        }

        try {
            if ($user !== null && $response->getStatusCode() < 400 && ! $this->flashed($request, 'errors')) {
                match ($category) {
                    AuditLog::LOG_IMPORT => $this->logImport($request, $user, $counts),
                    AuditLog::LOG_BACKUP => $this->logOperation($request, $user, AuditLog::LOG_BACKUP),
                    default => $this->logUntrackedWrite($request, $user, $batch),
                };
            }
        } finally {
            LogBatch::endBatch();
        }

        return $response;
    }

    private function category(Request $request): ?string
    {
        $name = (string) $request->route()?->getName();

        if ($name === '') {
            return null;
        }

        if (str_starts_with($name, 'backup.') && $request->isMethod('POST')) {
            return AuditLog::LOG_BACKUP;
        }

        if ($request->isMethod('POST') && Str::endsWith($name, ['.import', 'import'])) {
            return AuditLog::LOG_IMPORT;
        }

        if ($request->isMethod('GET') && preg_match('/(export|download|pdf)/', $name)) {
            return AuditLog::LOG_EXPORT;
        }

        return null;
    }

    /**
     * @param  array<class-string, array<string, int>>  $counts
     */
    private function logImport(Request $request, Model $user, array $counts): void
    {
        $files = collect($request->allFiles())
            ->flatten()
            ->map(fn ($file) => $file->getClientOriginalName())
            ->values()
            ->all();

        AuditLogger::log(
            AuditLog::LOG_IMPORT,
            'imported',
            $this->routeLabel($request),
            array_filter([
                'files' => $files,
                'counts' => $counts,
                'result' => $this->importResult($request),
                'message' => $this->flashMessage($request),
                'input' => AuditLogger::sanitizeInput($request->except(array_keys($request->allFiles()))),
            ], fn ($v) => $v !== [] && $v !== null),
            causer: $user,
        );
    }

    private function logExport(Request $request, Response $response, Model $user): void
    {
        $disposition = (string) $response->headers->get('Content-Disposition');
        preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $match);

        $category = str_starts_with((string) $request->route()->getName(), 'backup.')
            ? AuditLog::LOG_BACKUP
            : AuditLog::LOG_EXPORT;

        AuditLogger::log(
            $category,
            'downloaded',
            $this->routeLabel($request),
            array_filter([
                'file' => isset($match[1]) ? rawurldecode($match[1]) : null,
                'filters' => AuditLogger::sanitizeInput($request->query()),
                'parameters' => $this->routeParameters($request),
            ], fn ($v) => $v !== [] && $v !== null),
            causer: $user,
        );
    }

    private function logOperation(Request $request, Model $user, string $logName): void
    {
        AuditLogger::log(
            $logName,
            Str::afterLast((string) $request->route()->getName(), '.'),
            $this->routeLabel($request),
            array_filter([
                'message' => $this->flashMessage($request),
                'input' => AuditLogger::sanitizeInput($request->all()),
            ], fn ($v) => $v !== [] && $v !== null),
            causer: $user,
        );
    }

    private function logUntrackedWrite(Request $request, Model $user, ?string $batch): void
    {
        if ($batch !== null && AuditLog::query()->where('batch_uuid', $batch)->exists()) {
            return;
        }

        AuditLogger::log(
            AuditLog::LOG_REQUEST,
            strtolower($request->method()),
            $this->routeLabel($request),
            array_filter([
                'message' => $this->flashMessage($request),
                'parameters' => $this->routeParameters($request),
                'input' => AuditLogger::sanitizeInput($request->all()),
            ], fn ($v) => $v !== [] && $v !== null),
            causer: $user,
        );
    }

    /** "pm-schedules.bulk-update" -> "Pm schedules bulk update" */
    private function routeLabel(Request $request): string
    {
        $name = (string) ($request->route()?->getName() ?: $request->path());

        return Str::of($name)->replace(['.', '-', '_'], ' ')->squish()->ucfirst()->toString();
    }

    /**
     * @return array<string, scalar>
     */
    private function routeParameters(Request $request): array
    {
        return collect($request->route()?->parameters() ?? [])
            ->map(fn ($value) => is_object($value) && method_exists($value, 'getKey') ? $value->getKey() : $value)
            ->filter(fn ($value) => is_scalar($value))
            ->all();
    }

    /** Flashed by this request, not left over from the previous one. */
    private function flashed(Request $request, string $key): bool
    {
        return $request->hasSession()
            && in_array($key, (array) $request->session()->get('_flash.new', []), true);
    }

    private function flashMessage(Request $request): ?string
    {
        foreach (['error', 'warning', 'success', 'status'] as $key) {
            if (! $this->flashed($request, $key)) {
                continue;
            }

            $value = $request->session()->get($key);

            if (is_string($value) && $value !== '') {
                return Str::limit($value, 500);
            }
        }

        return null;
    }

    /**
     * Numbers out of the "<module>_import_result" flash the import pages already show.
     *
     * @return array<string, scalar|null>
     */
    private function importResult(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $result = [];

        foreach ((array) $request->session()->get('_flash.new', []) as $key) {
            $value = $request->session()->get($key);

            if (! is_string($key) || ! str_ends_with($key, '_import_result') || ! is_array($value)) {
                continue;
            }

            foreach ($value as $field => $item) {
                $result[$field] = is_array($item) ? count($item) : $item;
            }
        }

        return array_filter($result, fn ($v) => is_scalar($v) || $v === null);
    }
}
