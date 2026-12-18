<?php

namespace App\Services;

use App\Models\Module;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

class LearnerModuleAccessService
{
    // FR-L40, AB-18, AC-74: keep a Learner in the first module with a started pre-test until post-test completion.
    public function activeModuleId(int $userId): ?int
    {
        $availableModules = Module::query()->published()->select('id');

        $moduleId = DB::table('test_attempts as started')
            ->where('started.user_id', $userId)
            ->where('started.type', 'pre')
            ->whereIn('started.module_id', $availableModules)
            ->whereNotExists(function ($query) use ($userId): void {
                $query->selectRaw('1')
                    ->from('test_attempts as finished_post')
                    ->whereColumn('finished_post.module_id', 'started.module_id')
                    ->where('finished_post.user_id', $userId)
                    ->where('finished_post.type', 'post')
                    ->whereNotNull('finished_post.completed_at')
                    ->whereRaw('finished_post.score >= ?', [(float) config('content.passing_grade')])
                    ->whereRaw('finished_post.id = (
                        select latest_post.id
                        from test_attempts as latest_post
                        where latest_post.user_id = finished_post.user_id
                          and latest_post.module_id = finished_post.module_id
                          and latest_post.type = "post"
                          and latest_post.completed_at is not null
                        order by latest_post.completed_at desc, latest_post.id desc
                        limit 1
                    )');
            })
            ->orderBy('started.id')
            ->value('started.module_id');

        return $moduleId === null ? null : (int) $moduleId;
    }

    // FR-L40, AB-18, AC-74: report whether another available module owns the Learner's active learning flow.
    public function isLocked(int $userId, int $moduleId): bool
    {
        $activeModuleId = $this->activeModuleId($userId);

        return $activeModuleId !== null && $activeModuleId !== $moduleId;
    }

    // FR-L40, AB-18, AC-74: reject module activity with a localized, stable API error.
    public function ensureAccessible(int $userId, int $moduleId): void
    {
        if ($this->isLocked($userId, $moduleId)) {
            throw new HttpResponseException(response()->json([
                'message' => 'Selesaikan modul yang sedang berjalan sampai post-test sebelum membuka modul lain.',
                'code' => 'module_locked',
            ], 403));
        }
    }
}
