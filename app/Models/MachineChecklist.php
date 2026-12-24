<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;

class MachineChecklist extends Model
{
    use Auditable;

    /** Action columns of a PM checklist, in display order. */
    public const ACTIONS = [
        'clean' => 'Clean',
        'check' => 'Check',
        'lubrication' => 'Lubrication',
        'replace' => 'Replace',
    ];

    protected $fillable = [
        'machine_type',
        'section',
        'checklist_item',
        'section_order',
        'item_order',
        'maintenance_type',

    ];

    /** Replace is always offered; it is required only on replace items. */
    public function appliesAction(string $field): bool
    {
        return match ($field) {
            'clean' => $this->maintenance_type == 'clean',
            'check' => $this->maintenance_type != 'replace',
            'lubrication' => $this->maintenance_type == 'lubrication',
            'replace' => true,
            default => false,
        };
    }

    public function isReplaceItem(): bool
    {
        return $this->maintenance_type == 'replace';
    }
}
