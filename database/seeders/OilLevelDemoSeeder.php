<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Machine;
use App\Models\OilLog;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;

class OilLevelDemoSeeder extends Seeder
{
    public function run(): void
    {
        Area::firstOrCreate(
            ['name' => 'WWD'],
            ['slug' => 'wwd', 'is_active' => true]
        );

        $now = now();

        // 19 dummy machines (WWD-NDE-02..WWD-NDE-20) alongside user's WWD-NDE-01.
        $profiles = [
            2 => ['type' => 'NDE', 'mode' => 'normal', 'end' => 48.0, 'drop' => 0.4, 'mins_ago' => 1],
            3 => ['type' => 'NDE', 'mode' => 'warning', 'end' => 35.5, 'drop' => 1.1, 'mins_ago' => 1],
            4 => ['type' => 'NDB', 'mode' => 'critical', 'end' => 24.0, 'drop' => 1.4, 'mins_ago' => 1],
            5 => ['type' => 'NDE', 'mode' => 'offline', 'end' => 44.0, 'drop' => 0.5, 'mins_ago' => 18],
            6 => ['type' => 'NDE', 'mode' => 'normal', 'end' => 51.0, 'drop' => 0.3, 'mins_ago' => 2],
            7 => ['type' => 'NDB', 'mode' => 'warning', 'end' => 32.0, 'drop' => 0.9, 'mins_ago' => 1],
            8 => ['type' => 'NDE', 'mode' => 'anomaly_latest', 'end' => 42.5, 'drop' => 0.6, 'mins_ago' => 1],
            9 => ['type' => 'NDE', 'mode' => 'normal', 'end' => 46.5, 'drop' => 0.5, 'mins_ago' => 2],
            10 => ['type' => 'NDB', 'mode' => 'offline', 'end' => 33.5, 'drop' => 0.7, 'mins_ago' => 35],
            11 => ['type' => 'NDE', 'mode' => 'critical', 'end' => 26.5, 'drop' => 1.2, 'mins_ago' => 1],
            12 => ['type' => 'NDE', 'mode' => 'anomaly_mid', 'end' => 41.5, 'drop' => 0.5, 'mins_ago' => 1],
            13 => ['type' => 'NDB', 'mode' => 'normal', 'end' => 49.0, 'drop' => 0.2, 'mins_ago' => 2],
            14 => ['type' => 'NDE', 'mode' => 'warning', 'end' => 37.0, 'drop' => 0.8, 'mins_ago' => 1],
            15 => ['type' => 'NDE', 'mode' => 'anomaly_latest', 'end' => 45.0, 'drop' => 0.5, 'mins_ago' => 1],
            16 => ['type' => 'NDB', 'mode' => 'normal', 'end' => 43.0, 'drop' => 0.4, 'mins_ago' => 2],
            17 => ['type' => 'NDE', 'mode' => 'offline', 'end' => 28.0, 'drop' => 1.0, 'mins_ago' => 45],
            18 => ['type' => 'NDE', 'mode' => 'normal', 'end' => 50.5, 'drop' => 0.3, 'mins_ago' => 1],
            19 => ['type' => 'NDB', 'mode' => 'warning', 'end' => 34.0, 'drop' => 0.9, 'mins_ago' => 2],
            20 => ['type' => 'NDE', 'mode' => 'critical', 'end' => 22.5, 'drop' => 1.3, 'mins_ago' => 1],
        ];

        foreach ($profiles as $num => $cfg) {
            $machineNumber = sprintf('WWD-NDE-%02d', $num);

            $machine = Machine::firstOrCreate(
                ['machine_number' => $machineNumber],
                [
                    'area' => 'WWD',
                    'machine_type' => $cfg['type'],
                    'description' => "Mesin Demo Sensor Oli #{$num}",
                    'status' => 'ACTIVE',
                ]
            );

            if ($machine->oilLogs()->exists()) {
                continue;
            }

            $deviceId = sprintf('ESP32-WWD-%02d', $num);
            $latestTime = $now->copy()->subMinutes($cfg['mins_ago']);

            // Seed 6 valid chronological readings spaced 2 hours apart.
            for ($step = 5; $step >= 0; $step--) {
                $recordedAt = $latestTime->copy()->subHours($step * 2);
                $level = round($cfg['end'] + ($step * $cfg['drop']), 2);
                $this->insertLog($machine, $deviceId, $level, $recordedAt, false, null);

                if ($cfg['mode'] === 'anomaly_mid' && $step === 2) {
                    $anomalyAt = $recordedAt->copy()->addMinutes(2);
                    $this->insertLog(
                        $machine,
                        $deviceId,
                        0.6,
                        $anomalyAt,
                        true,
                        'Pembacaan ekstrem rendah (<= 1 cm), indikasi bak miring atau dibalik.'
                    );
                }
            }

            if ($cfg['mode'] === 'anomaly_latest') {
                $anomalyAt = $latestTime->copy()->addSeconds(30);
                $this->insertLog(
                    $machine,
                    $deviceId,
                    0.5,
                    $anomalyAt,
                    true,
                    'Pembacaan ekstrem rendah (<= 1 cm), indikasi bak miring atau dibalik.'
                );
            }
        }
    }

    private function insertLog(
        Machine $machine,
        string $deviceId,
        float $level,
        CarbonInterface $recordedAt,
        bool $isAnomaly,
        ?string $anomalyReason,
    ): void {
        $tankCapacity = 60.0;
        $rawDistance = round(max(0.0, $tankCapacity - $level), 2);

        OilLog::create([
            'machine_id' => $machine->id,
            'machine_number' => $machine->machine_number,
            'device_id' => $deviceId,
            'oil_level' => $level,
            'unit' => 'cm',
            'raw_value' => $rawDistance,
            'status' => OilLog::resolveStatus($level, 'cm'),
            'is_anomaly' => $isAnomaly,
            'anomaly_reason' => $anomalyReason,
            'recorded_at' => $recordedAt,
        ]);
    }
}
