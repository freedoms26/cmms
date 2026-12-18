<?php

namespace App\Support;

use App\Models\OilAudit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * The Week filter of the Oil Audit Report. A week runs Monday to Sunday
 * (same convention as the "Audited This Week" card) and is identified by
 * its Monday as 'Y-m-d'. Weeks come from oil_audits.audit_date, the plain
 * business date written by OilAuditCreateService.
 */
class AuditWeeks
{
    /**
     * Keep only real Mondays in 'Y-m-d' form; anything else from the URL is dropped.
     *
     * @return array<int, string>
     */
    public static function parse(mixed $input): array
    {
        return collect((array) $input)
            ->filter(function ($value) {
                if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    return false;
                }
                $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Jakarta');

                return $date && $date->format('Y-m-d') === $value && $date->isMonday();
            })
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Narrow $query to rows whose $column falls inside any of $weeks.
     * $dateTime: true for a timestamp column (whole days are spelled out),
     * false for a plain date column such as audit_date.
     *
     * @param  array<int, string>  $weeks
     */
    public static function apply(Builder $query, string $column, array $weeks, bool $dateTime = false): Builder
    {
        if (empty($weeks)) {
            return $query;
        }

        return $query->where(function ($wq) use ($column, $weeks, $dateTime) {
            foreach ($weeks as $monday) {
                $start = CarbonImmutable::parse($monday, 'Asia/Jakarta');
                $end = $start->addDays(6);
                $wq->orWhereBetween($column, $dateTime
                    ? [$start->startOfDay()->toDateTimeString(), $end->endOfDay()->toDateTimeString()]
                    : [$start->toDateString(), $end->toDateString()]);
            }
        });
    }

    /**
     * Weeks that actually have an audit in Oil Audit scope between $from and
     * $to (both optional), newest first, as [monday => label].
     *
     * @return array<string, string>
     */
    public static function options(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        return OilAudit::query()
            ->where('area', OilAudit::AREA)
            ->whereIn('machine_type', OilAudit::machineTypes())
            ->whereNotNull('audit_date')
            ->when($from, fn ($q) => $q->where('audit_date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->where('audit_date', '<=', $to->toDateString()))
            ->distinct()
            ->pluck('audit_date')
            ->map(fn ($date) => CarbonImmutable::parse($date, 'Asia/Jakarta')->startOfWeek())
            ->unique(fn (CarbonImmutable $monday) => $monday->toDateString())
            ->sortByDesc(fn (CarbonImmutable $monday) => $monday->toDateString())
            ->mapWithKeys(fn (CarbonImmutable $monday) => [$monday->toDateString() => self::label($monday)])
            ->all();
    }

    /**
     * "W44 · 26 Oct - 01 Nov 2026" (ISO week number).
     */
    public static function label(CarbonImmutable $monday): string
    {
        return 'W'.str_pad((string) $monday->isoWeek(), 2, '0', STR_PAD_LEFT).' · '.$monday->format('d M').' - '.$monday->addDays(6)->format('d M Y');
    }
}
