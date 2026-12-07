<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VacancyCategory extends Model
{
    protected $fillable = [
        'group_id',
        'external_id',
        'title',
        'alias',
        'description',
        'parent_id',
        'level',
        'market_level',
        'market_salary_median',
        'market_salary_sample_size',
        'sort_order',
    ];

    protected $casts = [
        'external_id' => 'integer',
        'level' => 'integer',
        'market_level' => 'integer',
        'market_salary_median' => 'integer',
        'market_salary_sample_size' => 'integer',
        'sort_order' => 'integer',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(VacancyCategory::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(VacancyCategory::class, 'parent_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(VacancyGroup::class, 'group_id');
    }

    public function descendants(): HasMany
    {
        return $this->children()->with('descendants');
    }

    public function ancestors(): BelongsTo
    {
        return $this->parent()->with('ancestors');
    }

    public function vacancies(): BelongsToMany
    {
        return $this->belongsToMany(Vacancy::class, 'vacancy_category_vacancy')
            ->withTimestamps();
    }
}
