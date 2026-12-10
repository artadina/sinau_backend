<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Module extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'title',
        'description',
        'cover_image',
        'learning_objectives',
        'difficulty',
        'status',
        'created_by',
        'pre_question_count',
        'post_question_count',
        'shuffle_questions',
        'active_from',
        'active_until',
        'submitted_at',
        'approved_by',
        'approved_at',
        'revision_of_id',
    ];

    protected function casts(): array
    {
        return [
            'pre_question_count' => 'integer',
            'post_question_count' => 'integer',
            'shuffle_questions' => 'boolean',
            'active_from' => 'date',
            'active_until' => 'date',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    // PS-21: Learner-facing content requires publication within the active period.
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereDate('active_from', '<=', today())
            ->whereDate('active_until', '>=', today());
    }

    // FR-A02, PS-21: share the approved active-period display across Admin module views.
    public function activePeriodLabel(): ?string
    {
        if (! in_array($this->status, ['approved', 'published', 'archived'], true)
            || $this->active_from === null
            || $this->active_until === null) {
            return null;
        }

        $fromFormat = $this->active_from->year === $this->active_until->year ? 'j M' : 'j M Y';

        return $this->active_from->locale('id')->translatedFormat($fromFormat)
            .' - '.$this->active_until->locale('id')->translatedFormat('j M Y');
    }

    // FR-A02, PS-21: describe the effective state of an approved active period.
    public function activePeriodStatus(): ?string
    {
        if ($this->activePeriodLabel() === null) {
            return null;
        }

        if ($this->status === 'archived' || $this->active_until->isBefore(today())) {
            return 'Berakhir';
        }

        if ($this->status === 'approved' || $this->active_from->isAfter(today())) {
            return 'Terjadwal';
        }

        return 'Aktif';
    }

    // FR-A03, PS-30
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class)->orderBy('sequence_order');
    }

    // FR-A10, AC-71, AC-73: popularity counts completed pre/post test attempts.
    public function testAttempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class);
    }

    // FR-A10, AC-71, AC-73: apply the same module filters on dashboard and module list.
    public function scopeApplyAdminModuleFilters(Builder $query, int $adminId, array $filters): Builder
    {
        $query
            ->when(($filters['owner'] ?? 'all') === 'mine', fn (Builder $query) => $query->where('modules.created_by', $adminId))
            ->when(($filters['owner'] ?? 'all') === 'others', fn (Builder $query) => $query->where('modules.created_by', '!=', $adminId))
            ->when($filters['search'] ?? '', fn (Builder $query, string $search) => $query->where('modules.title', 'like', "%{$search}%"))
            ->when(($filters['status'] ?? 'all') !== 'all', fn (Builder $query) => $query->where('modules.status', $filters['status']))
            ->when(
                ($filters['active_period'] ?? 'all') === 'active',
                fn (Builder $query) => $query
                    ->where('modules.status', 'published')
                    ->whereDate('modules.active_from', '<=', today())
                    ->whereDate('modules.active_until', '>=', today()),
            )
            ->when(
                ($filters['active_period'] ?? 'all') === 'ended',
                fn (Builder $query) => $query
                    ->whereIn('modules.status', ['approved', 'published', 'archived'])
                    ->whereNotNull('modules.active_from')
                    ->whereNotNull('modules.active_until')
                    ->where(fn (Builder $period) => $period
                        ->where('modules.status', 'archived')
                        ->orWhereDate('modules.active_until', '<', today())),
            );

        if (($filters['popularity'] ?? 'all') === 'most') {
            $query->orderByDesc('completed_test_count')->orderBy('modules.title');
        } elseif (($filters['popularity'] ?? 'all') === 'least') {
            $query->orderBy('completed_test_count')->orderBy('modules.title');
        }

        return $query;
    }

    // FR-A05, PS-30
    public function testQuestions(): HasMany
    {
        return $this->hasMany(TestQuestion::class);
    }

    public function questions(): HasMany
    {
        return $this->testQuestions();
    }

    // AB-12, AC-13: retain the creator identity on shared modules after Admin soft deletion.
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function revisionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revision_of_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'revision_of_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ModuleReview::class)->orderByDesc('created_at');
    }

    public function extensionRequests(): HasMany
    {
        return $this->hasMany(ModuleExtensionRequest::class)->latest();
    }

    // FR-L36, AC-63: retain module certificates through archive and downgrade transitions.
    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }
}
