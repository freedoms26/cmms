<?php

namespace App\Console\Commands;

use App\Services\ProblemPredictor\PredictorData;
use Illuminate\Console\Command;

class ExportProblemPredictorDataset extends Command
{
    protected $signature = 'predictor:export-dataset {path : JSON file to write}';

    protected $description = 'Write the Machine Problem Predictor training dataset to a file for local Python runs (reads only)';

    public function handle(PredictorData $data): int
    {
        $dataset = $data->dataset();
        file_put_contents($this->argument('path'), json_encode($dataset, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

        foreach ($dataset as $key => $value) {
            if (is_array($value)) {
                $this->line($key.': '.count($value));
            }
        }

        return self::SUCCESS;
    }
}
