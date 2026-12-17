<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\MachineOilPriority;
use App\Models\OilAudit;
use App\Models\User;

class MachineOilPriorityService
{
    /** Marking a type that is already active returns the existing row. */
    public function mark(Machine $machine, string $type, User $user): MachineOilPriority
    {
        return MachineOilPriority::active()
            ->where('machine_id', $machine->id)
            ->where('type', $type)
            ->first()
            ?? MachineOilPriority::create([
                'machine_id' => $machine->id,
                'type' => $type,
                'marked_by_user_id' => $user->id,
                'marked_by_name' => $user->name,
                'marked_at' => now(),
            ]);
    }

    public function clear(MachineOilPriority $priority, User $user): void
    {
        $priority->update([
            'cleared_at' => now(),
            'cleared_by_name' => $user->name,
            'cleared_reason' => MachineOilPriority::CLEARED_MANUAL,
        ]);
    }

    /** Any follow-up saved for the machine counts as the priority work being done. */
    public function clearForFollowUp(OilAudit $oilAudit, User $user): void
    {
        MachineOilPriority::active()
            ->where('machine_id', $oilAudit->machine_id)
            ->update([
                'cleared_at' => now(),
                'cleared_by_name' => $user->name,
                'cleared_reason' => MachineOilPriority::CLEARED_FOLLOW_UP,
                'updated_at' => now(),
            ]);
    }
}
