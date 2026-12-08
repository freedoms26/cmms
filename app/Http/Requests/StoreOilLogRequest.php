<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOilLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $area = (string) config('oil_monitoring.area', 'WWD');

        return [
            'machine_number' => [
                'required',
                'string',
                'max:255',
                Rule::exists('machines', 'machine_number')->where('area', $area),
            ],
            'device_id' => ['nullable', 'string', 'max:100'],
            'oil_level' => ['required', 'numeric', 'min:0', 'max:100000'],
            'raw_value' => ['nullable', 'numeric', 'min:-10000', 'max:100000'],
            'unit' => ['nullable', 'string', Rule::in(['L', 'cm', 'mm', '%'])],
            'recorded_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'machine_number.exists' => 'Machine number is not registered in the WWD area.',
        ];
    }
}
