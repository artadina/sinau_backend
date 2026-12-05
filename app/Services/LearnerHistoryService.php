<?php

namespace App\Services;

use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\UserBadge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LearnerHistoryService
{
    public function __construct(private readonly AdminResultsService $adminResults)
    {
    }

    // FR-L26, FR-L27, AC-17, AC-30: aggregate only the authenticated Learner's published-module state.
    public function progress(int $userId): array
    {
        $modules = Module::query()->published()->orderBy('title')->get(['id', 'title']);
        if ($modules->isEmpty()) {
            return [];
        }

        $moduleIds = $modules->pluck('id');
        $activeUnitCounts = DB::table('units')
            ->whereIn('module_id', $moduleIds)
            ->where('is_active', true)
            ->select('module_id', DB::raw('COUNT(*) as units_total'))
            ->groupBy('module_id')
            ->pluck('units_total', 'module_id');
        $completedUnitCounts = DB::table('learner_unit_progress')
            ->join('units', 'units.id', '=', 'learner_unit_progress.unit_id')
            ->where('learner_unit_progress.user_id', $userId)
            ->where('learner_unit_progress.is_completed', true)
            ->where('units.is_active', true)
            ->whereIn('units.module_id', $moduleIds)
            ->select('units.module_id', DB::raw('COUNT(*) as units_completed'))
            ->groupBy('units.module_id')
            ->pluck('units_completed', 'units.module_id');
        $attemptCounts = TestAttempt::query()
            ->where('user_id', $userId)
            ->whereIn('module_id', $moduleIds)
            ->whereNotNull('completed_at')
            ->select('module_id', DB::raw('COUNT(*) as attempt_count'))
            ->groupBy('module_id')
            ->pluck('attempt_count', 'module_id');
        $unfinishedAttempts = TestAttempt::query()
            ->where('user_id', $userId)
            ->whereIn('module_id', $moduleIds)
            ->whereNull('completed_at')
            ->get(['module_id', 'type'])
            ->groupBy('module_id');
        $preAttempts = $this->latestAttempts('pre', $userId, $moduleIds);
        $postAttempts = $this->latestAttempts('post', $userId, $moduleIds);
        $badges = UserBadge::query()
            ->with('module:id,title')
            ->where('user_id', $userId)
            ->whereIn('module_id', $moduleIds)
            ->get()
            ->keyBy('module_id');

        return $modules->map(function (Module $module) use (
            $activeUnitCounts,
            $completedUnitCounts,
            $attemptCounts,
            $unfinishedAttempts,
            $preAttempts,
            $postAttempts,
            $badges,
        ): array {
            $moduleId = (int) $module->id;
            $unitsTotal = (int) ($activeUnitCounts[$moduleId] ?? 0);
            $unitsCompleted = (int) ($completedUnitCounts[$moduleId] ?? 0);
            $unitsRemaining = max(0, $unitsTotal - $unitsCompleted);
            $unfinishedForModule = $unfinishedAttempts->get($moduleId, collect());
            $preAttempt = $preAttempts->get($moduleId);
            $postAttempt = $postAttempts->get($moduleId);
            $badge = $badges->get($moduleId);

            return [
                'module' => ['id' => $moduleId, 'title' => $module->title],
                'progress_percent' => $unitsTotal === 0
                    ? 0
                    : (int) round($unitsCompleted / $unitsTotal * 100),
                'units_completed' => $unitsCompleted,
                'units_total' => $unitsTotal,
                'pre_test' => [
                    'status' => $preAttempt !== null
                        ? 'completed'
                        : ($unfinishedForModule->contains(fn (TestAttempt $attempt): bool => $attempt->type === 'pre')
                            ? 'in_progress'
                            : 'not_started'),
                ],
                'post_test' => [
                    'status' => $unitsRemaining > 0
                        ? 'locked'
                        : ($postAttempt !== null
                            ? 'completed'
                            : ($unfinishedForModule->contains(fn (TestAttempt $attempt): bool => $attempt->type === 'post')
                                ? 'in_progress'
                                : 'not_started')),
                    'units_remaining' => $unitsRemaining > 0 ? $unitsRemaining : 0,
                ],
                'pre_score' => $preAttempt === null ? null : round((float) $preAttempt->score, 2),
                'post_score' => $postAttempt === null ? null : round((float) $postAttempt->score, 2),
                'score_difference' => $preAttempt === null || $postAttempt === null
                    ? null
                    : round((float) $postAttempt->score - (float) $preAttempt->score, 2),
                'attempt_count' => (int) ($attemptCounts[$moduleId] ?? 0),
                'badge' => $badge,
            ];
        })->all();
    }

    // FR-L24, FR-L25, AC-28–AC-30: return every completed attempt and the Admin-selected comparison pair.
    public function moduleHistory(int $userId, Module $module): array
    {
        $units = $module->units()
            ->where('is_active', true)
            ->orderBy('sequence_order')
            ->get(['id', 'title']);
        $unitProgress = DB::table('learner_unit_progress')
            ->where('user_id', $userId)
            ->whereIn('unit_id', $units->pluck('id'))
            ->get(['unit_id', 'is_completed'])
            ->keyBy('unit_id');
        $preAttempt = $this->latestAttempts('pre', $userId, collect([$module->id]))->get($module->id);
        $postAttempt = $this->latestAttempts('post', $userId, collect([$module->id]))->get($module->id);
        $preAttemptId = $preAttempt === null ? null : (int) $preAttempt->id;
        $postAttemptId = $postAttempt === null ? null : (int) $postAttempt->id;
        $attempts = TestAttempt::query()
            ->where('user_id', $userId)
            ->where('module_id', $module->id)
            ->whereNotNull('completed_at')
            ->orderByDesc('completed_at')
            ->orderByDesc('id')
            ->get(['id', 'type', 'score', 'completed_at']);
        $badge = UserBadge::query()
            ->with('module:id,title')
            ->where('user_id', $userId)
            ->where('module_id', $module->id)
            ->first();

        return [
            'module' => ['id' => (int) $module->id, 'title' => $module->title],
            'attempts' => $attempts->map(fn (TestAttempt $attempt): array => [
                'id' => (int) $attempt->id,
                'type' => $attempt->type,
                'score' => round((float) $attempt->score, 2),
                'completed_at' => $attempt->completed_at,
                'used_for_comparison' => (int) $attempt->id === $preAttemptId
                    || (int) $attempt->id === $postAttemptId,
            ])->all(),
            'comparison' => [
                'pre_score' => $preAttempt === null ? null : round((float) $preAttempt->score, 2),
                'post_score' => $postAttempt === null ? null : round((float) $postAttempt->score, 2),
                'score_difference' => $preAttempt === null || $postAttempt === null
                    ? null
                    : round((float) $postAttempt->score - (float) $preAttempt->score, 2),
                'pre_attempt_id' => $preAttemptId,
                'post_attempt_id' => $postAttemptId,
            ],
            'units' => $units->map(function ($unit) use ($unitProgress): array {
                $progress = $unitProgress->get($unit->id);

                return [
                    'id' => (int) $unit->id,
                    'title' => $unit->title,
                    'status' => $progress === null
                        ? 'not_started'
                        : ($progress->is_completed ? 'completed' : 'in_progress'),
                ];
            })->all(),
            'badge' => $badge,
        ];
    }

    // FR-L27, AC-30: expose only the authenticated Learner's badges.
    public function badges(int $userId): Collection
    {
        return UserBadge::query()
            ->with('module:id,title')
            ->where('user_id', $userId)
            ->orderByDesc('earned_at')
            ->orderByDesc('id')
            ->get();
    }

    private function latestAttempts(string $type, int $userId, Collection $moduleIds): Collection
    {
        return $this->adminResults->latestCompletedAttemptsQuery($type, ['user_id' => $userId])
            ->whereIn('attempts.module_id', $moduleIds)
            ->get()
            ->keyBy('module_id');
    }
}
