<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRecommendationReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();
        foreach (['skills', 'grade_answers'] as $field) {
            if (isset($input[$field]) && is_array($input[$field])) {
                $input[$field] = array_map($this->normalizeInteger(...), $input[$field]);
            }
        }
        $this->merge($input);
    }

    private function normalizeInteger(mixed $value): mixed
    {
        if (is_string($value) && filter_var($value, FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }

        return $value;
    }

    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || !$this->filled('group_id') || !$this->filled('category_id')) {
                return;
            }
            if (!\App\Models\VacancyCategory::whereKey($this->input('category_id'))->where('group_id', $this->input('group_id'))->exists()) {
                $validator->errors()->add('category_id', 'Выбранная профессия не относится к указанному направлению.');
            }
        }];
    }

    public function rules(): array
    {
        return [
            'commercial_experience' => ['required', 'in:none,up_to_year,one_to_three,three_plus'],
            'completed_project' => ['required', 'boolean'],
            'grade_answers' => ['required', 'array', 'list', 'size:5'],
            'grade_answers.*' => ['required', 'integer:strict', 'between:0,3'],
            'skills' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'skills.*' => ['integer:strict', 'distinct', 'exists:skills,id'],
            'group_id' => ['nullable', 'integer', 'exists:vacancy_groups,id'],
            'category_id' => ['nullable', 'integer', 'exists:vacancy_categories,id'],
            'qualification_id' => ['nullable', 'integer', 'exists:qualifications,id'],
        ];
    }
}
