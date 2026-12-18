<?php

namespace App\Services;

use App\Models\UnitQuizAttempt;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LearnerModuleProgressService
{
    public function __construct(private readonly LearnerModuleAccessService $moduleAccess) {}

    // FR-L08, FR-L26, FR-L27, FR-L37, FR-L40, AC-74: aggregate progress and cross-module lock state.
    public function summaries(EloquentCollection $modules, int $userId): array
    {
        $moduleIds = $modules->modelKeys();
        if ($moduleIds === []) {
            return [];
        }
        $activeModuleId = $this->moduleAccess->activeModuleId($userId);

        $unitsByModule = DB::table('units')
            ->leftJoin('learner_unit_progress as progress', function ($join) use ($userId): void {
                $join->on('progress.unit_id', '=', 'units.id')
                    ->where('progress.user_id', '=', $userId);
            })
            ->whereIn('units.module_id', $moduleIds)
            ->where('units.is_active', true)
            ->orderBy('units.module_id')
            ->orderBy('units.sequence_order')
            ->get([
                'units.id',
                'units.module_id',
                'units.title',
                'units.sequence_order',
                'progress.id as progress_id',
                'progress.is_completed',
                'progress.updated_at as progress_updated_at',
            ])
            ->groupBy('module_id');

        $attemptsByModule = DB::table('test_attempts')
            ->where('user_id', $userId)
            ->whereIn('module_id', $moduleIds)
            ->whereIn('type', ['pre', 'post'])
            ->selectRaw('module_id, type, COUNT(*) as attempt_count, SUM(CASE WHEN completed_at IS NOT NULL THEN 1 ELSE 0 END) as completed_count, MAX(last_activity_at) as last_activity_at')
            ->groupBy('module_id', 'type')
            ->get()
            ->groupBy('module_id');

        $summaries = [];
        foreach ($modules as $module) {
            $moduleId = (int) $module->id;
            $units = $unitsByModule->get($moduleId, collect());
            $latestQuizAttempts = collect();
            if ($units->isNotEmpty()) {
                $latestQuizAttempts = UnitQuizAttempt::query()
                    ->whereIn('unit_id', $units->pluck('id'))
                    ->where('user_id', $userId)
                    ->orderByDesc('completed_at')
                    ->orderByDesc('id')
                    ->get(['unit_id', 'score'])
                    ->groupBy('unit_id')
                    ->map(fn ($attempts) => $attempts->first());
            }
            $units->each(function (object $unit) use ($latestQuizAttempts): void {
                $attempt = $latestQuizAttempts->get($unit->id);
                $unit->is_completed = (bool) $unit->is_completed
                    && $attempt !== null
                    && (float) $attempt->score >= (float) config('content.passing_grade');
            });
            $attempts = $attemptsByModule->get($moduleId, collect())->keyBy('type');
            $pre = $attempts->get('pre');
            $post = $attempts->get('post');
            $unitsTotal = $units->count();
            $unitsCompleted = $units->where('is_completed', true)->count();
            $preCompleted = (int) ($pre->completed_count ?? 0) > 0;
            $latestPost = DB::table('test_attempts')
                ->where('user_id', $userId)
                ->where('module_id', $moduleId)
                ->where('type', 'post')
                ->whereNotNull('completed_at')
                ->orderByDesc('completed_at')
                ->orderByDesc('id')
                ->first(['score']);
            $postCompleted = $latestPost !== null
                && (float) $latestPost->score >= (float) config('content.passing_grade');
            $postStatus = $postCompleted
                ? 'selesai'
                : ((int) ($post->attempt_count ?? 0) > 0 ? 'sedang' : 'belum');
            $postUnlocked = $unitsTotal > 0 && $unitsCompleted === $unitsTotal;
            $moduleCompleted = $postCompleted && $unitsTotal > 0 && $unitsCompleted === $unitsTotal;
            $hasPreAttempt = (int) ($pre->attempt_count ?? 0) > 0;
            $hasUnitProgress = $units->contains(fn (object $unit): bool => $unit->progress_id !== null);
            $status = $moduleCompleted
                ? 'completed'
                : ($hasPreAttempt || $hasUnitProgress ? 'in_progress' : 'not_started');
            $activityTimestamps = collect([
                $attempts->max('last_activity_at'),
                $units->max('progress_updated_at'),
            ])->filter()->sort()->values();
            $completedSteps = $unitsCompleted + (int) $preCompleted + (int) $postCompleted;
            $totalSteps = $unitsTotal + 2;
            $percentage = (int) round($completedSteps / $totalSteps * 100);
            $positionLabel = $this->positionLabel(
                $units,
                $unitsCompleted,
                $unitsTotal,
                $preCompleted,
                $postCompleted,
            );
            $steps = [[
                'type' => 'pre_test',
                'label' => 'Pre-test',
                'status' => $this->testStepStatus($pre),
                'locked' => false,
            ]];

            foreach ($units as $unit) {
                $steps[] = [
                    'type' => 'unit',
                    'unit_id' => (int) $unit->id,
                    'label' => $unit->title,
                    'status' => $unit->is_completed
                        ? 'selesai'
                        : ($unit->progress_id === null ? 'belum' : 'sedang'),
                    'locked' => ! $preCompleted,
                ];
            }

            $steps[] = [
                'type' => 'post_test',
                'label' => 'Post-test',
                'status' => $postStatus,
                'locked' => ! $postUnlocked,
            ];

            $summaries[$moduleId] = [
                'status' => $status,
                'locked' => $activeModuleId !== null && $activeModuleId !== $moduleId,
                'last_activity_at' => $activityTimestamps->last(),
                'progress_percentage' => $percentage,
                'completed_steps' => $completedSteps,
                'total_steps' => $totalSteps,
                'position_label' => $positionLabel,
                'units_completed' => $unitsCompleted,
                'units_total' => $unitsTotal,
                'pre_test_status' => $this->testStepStatus($pre),
                'post_test_status' => $postUnlocked
                    ? $postStatus
                    : 'terkunci',
                'post_test_units_remaining' => max(0, $unitsTotal - $unitsCompleted),
                'steps' => $steps,
            ];
        }

        return $summaries;
    }

    // FR-L08, FR-L26: share deterministic learner-status ordering between module and progress lists.
    public function sortModulesByLearnerStatus(EloquentCollection $modules, array $summaries): EloquentCollection
    {
        $priority = ['in_progress' => 0, 'not_started' => 1, 'completed' => 2];

        return $modules->sort(function ($left, $right) use ($summaries, $priority): int {
            $leftSummary = $summaries[(int) $left->id];
            $rightSummary = $summaries[(int) $right->id];
            $statusDifference = $priority[$leftSummary['status']] - $priority[$rightSummary['status']];
            if ($statusDifference !== 0) {
                return $statusDifference;
            }

            if ($leftSummary['status'] === 'in_progress') {
                $activityDifference = strcmp(
                    (string) $rightSummary['last_activity_at'],
                    (string) $leftSummary['last_activity_at'],
                );
                if ($activityDifference !== 0) {
                    return $activityDifference;
                }
            }

            return (int) $left->id <=> (int) $right->id;
        })->values();
    }

    private function testStepStatus(?object $attempts): string
    {
        if ((int) ($attempts->completed_count ?? 0) > 0) {
            return 'selesai';
        }

        return (int) ($attempts->attempt_count ?? 0) > 0 ? 'sedang' : 'belum';
    }

    private function positionLabel(
        Collection $units,
        int $unitsCompleted,
        int $unitsTotal,
        bool $preCompleted,
        bool $postCompleted,
    ): string {
        if (! $preCompleted) {
            return 'Menunggu pre-test';
        }

        if ($unitsCompleted < $unitsTotal) {
            $nextUnit = $units->first(fn (object $unit): bool => ! (bool) $unit->is_completed);
            $unitPosition = $nextUnit === null
                ? $unitsCompleted + 1
                : $units->search(fn (object $unit): bool => (int) $unit->id === (int) $nextUnit->id) + 1;

            return "Unit {$unitPosition} dari {$unitsTotal}";
        }

        return $postCompleted ? 'Selesai' : 'Menunggu post-test';
    }
}
