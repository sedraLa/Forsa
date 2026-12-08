<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\JobStatus;
use App\Scopes\PublicJobScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class JobListing extends Model
{
    protected $fillable = [
        'title',
        'description',
        'city',
        'salary_min',
        'salary_max',
        'currency',
        'employment_type',
        'application_deadline',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope(new PublicJobScope());
    }

    protected function casts(): array
    {
        return [
            'employment_type'      => EmploymentType::class,
            'status'               => JobStatus::class,
            'application_deadline' => 'datetime',
            'published_at'         => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'job_skill')
            ->withTimestamps();
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function scopeForCity(Builder $query, ?string $city): Builder
    {
        return $city ? $query->where('city', 'like', '%' . $city . '%') : $query;
    }

    public function scopeForEmploymentType(Builder $query, ?string $type): Builder
    {
        return $type ? $query->where('employment_type', $type) : $query;
    }

    public function scopeForSalaryMin(Builder $query, ?int $min): Builder
    {
        return $min !== null ? $query->where('salary_min', '>=', $min) : $query;
    }

    public function scopeForSalaryMax(Builder $query, ?int $max): Builder
    {
        return $max !== null ? $query->where('salary_max', '<=', $max) : $query;
    }

    public function scopeForSkills(Builder $query, ?array $skillIds): Builder
    {
        if (empty($skillIds)) {
            return $query;
        }

        foreach ($skillIds as $skillId) {
            $query->whereHas('skills', fn(Builder $q) => $q->where('skills.id', $skillId));
        }

        return $query;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('title', 'like', '%' . $term . '%')
                ->orWhere('description', 'like', '%' . $term . '%');
        });
    }
}
