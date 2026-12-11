<?php

namespace App\Http\Requests;

use App\Models\AiMlRun;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The payload of ml/problem_predictor's `train.run()`. Checked field by field: it is
 * stored and later rendered, so a malformed run must be refused rather than half saved.
 */
class StoreMlResultRequest extends FormRequest
{
    public const MAX_ROWS = 100000;

    public const MAX_PREDICTIONS = 200000;

    /** Field specs for the two big arrays: [type, bound]. Checked in one pass, see after(). */
    private const DATASET_FIELDS = [
        'split' => ['in', ['TRAIN', 'TEST']],
        'pm_id' => ['int', 0], 'machine_id' => ['int', 0],
        'machine_type' => ['str', 255], 'pm_date' => ['date'],
        'problem_key' => ['str', 255], 'problem' => ['str', 255], 'finding' => ['str?', 255],
        'actual' => ['bool'], 'probability' => ['prob'],
        'rank' => ['int', 1], 'baseline_rank' => ['int', 1], 'statistical_rank' => ['int', 1],
    ];

    private const PREDICTION_FIELDS = [
        'machine_id' => ['int', 0], 'problem_id' => ['int', 0],
        'problem_key' => ['str', 255], 'problem' => ['str', 255],
        'finding_id' => ['int?', 0], 'finding' => ['str?', 255],
        'probability' => ['prob'], 'rank' => ['int', 1], 'baseline_rank' => ['int', 1],
        'type_hits' => ['int', 0], 'type_pm_count' => ['int', 0], 'oil_context' => ['strings', 500],
    ];

    private const MAX_REPORTED_ERRORS = 20;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Laravel's wildcard rules take longer than PHP's time limit on ten thousand rows, so the
     * two big arrays are checked here with the same constraints in a single pass.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('status') !== AiMlRun::TRAINED || $validator->errors()->isNotEmpty()) {
                return;
            }

            $errors = [
                ...$this->checkRows((array) $this->input('dataset_rows'), self::DATASET_FIELDS, 'dataset_rows'),
                ...$this->checkRows((array) $this->input('predictions'), self::PREDICTION_FIELDS, 'predictions'),
            ];

            foreach (array_slice($errors, 0, self::MAX_REPORTED_ERRORS, true) as $key => $message) {
                $validator->errors()->add($key, $message);
            }
        }];
    }

    /** @return array<string, string> */
    private function checkRows(array $rows, array $fields, string $name): array
    {
        $errors = [];

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $errors["$name.$index"] = "$name.$index must be an object.";

                continue;
            }

            foreach ($fields as $field => $spec) {
                if (! array_key_exists($field, $row) || ! $this->fits($row[$field], $spec)) {
                    $errors["$name.$index.$field"] = "The $name.$index.$field field is missing or invalid.";
                }
            }

            if (count($errors) >= self::MAX_REPORTED_ERRORS) {
                break;
            }
        }

        return $errors;
    }

    private function fits(mixed $value, array $spec): bool
    {
        [$type, $bound] = [$spec[0], $spec[1] ?? null];

        if (str_ends_with($type, '?') && $value === null) {
            return true;
        }

        return match (rtrim($type, '?')) {
            'int' => is_int($value) && $value >= $bound,
            'str' => is_string($value) && mb_strlen($value) <= $bound,
            'bool' => is_bool($value),
            'in' => in_array($value, $bound, true),
            'prob' => (is_int($value) || is_float($value)) && $value >= 0 && $value <= 1,
            'date' => is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]),
            'strings' => is_array($value) && array_is_list($value) && ! array_filter($value, fn ($item) => ! is_string($item) || mb_strlen($item) > $bound),
            default => false,
        };
    }

    /**
     * Laravel keeps only keys that have a rule. Every key the Model and Prediction views read
     * must therefore be listed here, or it is silently dropped before it is stored.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $trained = fn () => $this->input('status') === AiMlRun::TRAINED;
        $when = fn (string ...$rules) => [Rule::requiredIf($trained), ...$rules];
        // May be null (a ratio with no denominator) but the key must always be sent.
        $metric = ['exclude_unless:status,'.AiMlRun::TRAINED, 'present', 'nullable', 'numeric'];

        $rules = [
            'status' => ['required', Rule::in([AiMlRun::TRAINED, AiMlRun::INSUFFICIENT])],
            'algorithm_version' => ['required', 'string', 'max:40'],
            'dataset_generated_on' => ['required', 'date'],
            'finished_pm_count' => ['required', 'integer', 'min:0'],
            'reason' => ['nullable', 'string', 'max:500', Rule::requiredIf(fn () => ! $trained())],
            'readiness' => ['present', 'array'],
            'readiness.*.type' => ['required', 'string', 'max:255'],
            'readiness.*.pm_count' => ['required', 'integer', 'min:0'],
            'readiness.*.required' => ['required', 'integer', 'min:1'],
            'readiness.*.eligible' => ['required', 'boolean'],
            'readiness.*.machines' => ['required', 'integer', 'min:0'],

            'champion' => $when('string', 'max:60'),
            'split' => $when('array'),
            'split.cutoff' => $when('date'),
            'candidates' => $when('array', 'min:1'),
            'candidates.*.name' => ['required', 'string', 'max:60'],
            'candidates.*.params' => ['present', 'array'],
            'candidates.*.cv_average_precision' => ['required', 'numeric'],
            'candidates.*.cv' => ['required', 'array'],
            'candidates.*.chosen' => ['required', 'boolean'],
            'cv' => $when('array'),
            'cv.folds' => $when('integer', 'min:1'),
            'cv.baseline_average_precision' => $when('numeric'),
            'metrics' => $when('array'),
            'gate' => $when('array'),
            'gate.released' => $when('boolean'),
            'gate.checks' => $when('array', 'min:1'),
            'gate.checks.*.key' => ['required', 'string', 'max:40'],
            'gate.checks.*.passed' => ['required', 'boolean'],
            'gate.checks.*.value' => ['present', 'nullable', 'numeric'],
            'gate.checks.*.required' => ['present', 'nullable', 'numeric'],
            'vs_statistical' => $when('array'),
            'importance' => $when('array'),
            'importance.*.feature' => ['required', 'string', 'max:80'],
            'importance.*.drop' => ['required', 'numeric'],

            'dataset_rows' => $when('array', 'max:'.self::MAX_ROWS),
            'predictions' => $when('array', 'max:'.self::MAX_PREDICTIONS),
        ];

        foreach (['train', 'test'] as $name) {
            $rules["split.$name"] = $when('array');
            $rules["split.$name.pms"] = $when('integer', 'min:1');
            $rules["split.$name.rows"] = $when('integer', 'min:1');
            $rules["split.$name.from"] = $when('date');
            $rules["split.$name.to"] = $when('date');

            foreach (['model', 'baseline', 'statistical'] as $who) {
                $rules["metrics.$name.$who"] = $when('array');
                foreach (['recall_at_5', 'precision_at_5', 'pm_hit_rate', 'pair_recall_at_5', 'average_precision'] as $field) {
                    $rules["metrics.$name.$who.$field"] = $metric;
                }
                foreach (['pms', 'hits', 'actual', 'predicted', 'pair_hits', 'actual_pairs', 'pms_with_hit', 'pms_with_problem'] as $field) {
                    $rules["metrics.$name.$who.$field"] = $when('integer', 'min:0');
                }
            }
            $rules["metrics.$name.model.confusion"] = $when('array');
            foreach (['true_negative', 'false_positive', 'false_negative', 'true_positive'] as $cell) {
                $rules["metrics.$name.model.confusion.$cell"] = $when('integer', 'min:0');
            }
            $rules["metrics.$name.model.accuracy"] = $when('numeric');
            $rules["metrics.$name.model.always_no_accuracy"] = $when('numeric');
        }

        foreach (['recall_model', 'recall_other', 'average_precision_model', 'average_precision_other'] as $field) {
            $rules["vs_statistical.$field"] = $metric;
        }
        $rules['vs_statistical.win_share'] = $when('numeric', 'between:0,1');
        $rules['vs_statistical.model_ahead'] = $when('boolean');

        return $rules;
    }
}
