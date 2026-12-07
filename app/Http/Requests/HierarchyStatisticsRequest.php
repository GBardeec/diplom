<?php

namespace App\Http\Requests;

use App\Models\VacancyCategory;
use Illuminate\Foundation\Http\FormRequest;

class HierarchyStatisticsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        VacancyCategory::findOrFail((int) $this->route('categoryId'));
    }

    public function rules(): array
    {
        return ['month' => ['nullable', 'date_format:Y-m'], 'grade_id' => ['nullable', 'integer', 'exists:qualifications,id']];
    }
}
