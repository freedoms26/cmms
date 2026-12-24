<?php

namespace App\Models\Concerns;

use App\Support\Audit\AuditContext;
use App\Support\Audit\MaskSecretsPipe;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Records create/update/delete of the model in the audit trail with old and
 * new values. Secret columns show up as changed but their value is masked
 * (MaskSecretsPipe).
 *
 * A model can leave columns out with `protected array $auditExclude`.
 */
trait Auditable
{
    use LogsActivity {
        shouldLogEvent as protected spatieShouldLogEvent;
    }


    protected static function bootAuditable(): void
    {
        // Models boot again after clearBootedModels() (every test); add the pipe once.
        foreach (static::$changesPipes as $pipe) {
            if ($pipe instanceof MaskSecretsPipe) {
                return;
            }
        }

        static::addLogChange(new MaskSecretsPipe);
    }

    public function getActivitylogOptions(): LogOptions
    {
        $exclude = array_merge(
            ['created_at', 'updated_at'],
            property_exists($this, 'auditExclude') ? $this->auditExclude : [],
        );

        return LogOptions::defaults()
            ->useLogName('data')
            ->logFillable()
            ->logExcept($exclude)
            ->logOnlyDirty()
            ->dontLogIfAttributesChangedOnly($exclude)
            ->dontSubmitEmptyLogs();
    }

    protected function shouldLogEvent(string $eventName): bool
    {
        if (! $this->spatieShouldLogEvent($eventName)) {
            return false;
        }

        $context = app(AuditContext::class);

        if ($context->isAggregating()) {
            $context->count(static::class, $eventName);

            return false;
        }

        return true;
    }
}
