<?php

namespace App\Services;

use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\UserBadge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LearnerHistoryService
{
    public function __construct(
        private readonly AdminResultsService $adminResults,
        private readonly LearnerModuleProgressService $moduleProgress,
    ) {}

    // FR-L26, FR-L27, FR-L37, FR-L40, AC-17, AC-30, AC-65, AC-74: aggregate the Learner's published-module state.
    public function progress(int $userId): array
    {
        $modules = Module::query()->published()->orderBy('id')->get(['id', 'title']);
        if ($modules->isEmpty()) {
            return [];
        }

        $moduleIds = collect($modules->modelKeys());
        $progressByModule = $this->moduleProgress->summaries($modules, $userId);
        $modules = $this->moduleProgress->sortModulesByLearnerStatus($modules, $progressByModule);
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
            $progressByModule,
            $attemptCounts,
            $unfinishedAttempts,
            $preAttempts,
            $postAttempts,
            $badges,
        ): array {
            $moduleId = (int) $module->id;
            $progress = $progressByModule[$moduleId];
            $unitsTotal = $progress['units_total'];
            $unitsCompleted = $progress['units_completed'];
            $unitsRemaining = max(0, $unitsTotal - $unitsCompleted);
            $unfinishedForModule = $unfinishedAttempts->get($moduleId, collect());
            $preAttempt = $preAttempts->get($moduleId);
            $postAttempt = $postAttempts->get($moduleId);
            $badge = $badges->get($moduleId);
            $postPassed = $postAttempt !== null
                && (float) $postAttempt->score >= (float) config('content.passing_grade');

            return [
                'module' => ['id' => $moduleId, 'title' => $module->title],
                'status' => $progress['status'],
                'locked' => $progress['locked'],
                'last_activity_at' => $progress['last_activity_at'],
                'progress_percent' => $progress['progress_percentage'],
                'progress' => [
                    'completed_steps' => $progress['completed_steps'],
                    'total_steps' => $progress['total_steps'],
                    'position_label' => $progress['position_label'],
                    'steps' => $progress['steps'],
                ],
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
                        : ($postPassed
                            ? 'completed'
                            : ($unfinishedForModule->contains(fn (TestAttempt $attempt): bool => $attempt->type === 'post')
                                ? 'in_progress'
                                : ($postAttempt !== null ? 'in_progress' : 'not_started'))),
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
