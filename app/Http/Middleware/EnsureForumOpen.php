<?php

namespace App\Http\Middleware;

use App\Models\ForumPost;
use App\Models\Module;
use App\Models\TestAttempt;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureForumOpen
{
    // FR-L31, FR-L38, AB-06, EC-09, AC-32, AC-66: require pre-test and keep archived forums read-only.
    public function handle(Request $request, Closure $next): Response
    {
        $moduleRoute = $request->route('module');

        if ($moduleRoute !== null) {
            $moduleId = $moduleRoute instanceof Module ? $moduleRoute->getKey() : $moduleRoute;
        } else {
            $postRoute = $request->route('post');
            $post = $postRoute instanceof ForumPost
                ? $postRoute
                : ForumPost::query()->findOrFail($postRoute);
            $moduleId = $post->module_id;
        }

        $module = Module::query()->whereKey($moduleId)->firstOrFail();
        $archived = $module->status === 'archived';
        if (! $archived && ($module->status !== 'published'
            || ! Module::published()->whereKey($module->id)->exists())) {
            return response()->json([
                'message' => 'Forum modul ini belum tersedia untuk Learner.',
                'code' => 'forum_unavailable',
            ], 404);
        }

        $preTestCompleted = TestAttempt::query()
            ->where('user_id', $request->user()->id)
            ->where('module_id', $module->id)
            ->where('type', 'pre')
            ->whereNotNull('completed_at')
            ->exists();

        if (! $preTestCompleted) {
            return response()->json([
                'message' => 'Kerjakan pre-test dulu untuk membuka forum modul.',
                'code' => 'forum_locked',
            ], 403);
        }

        if ($archived && ! $request->isMethod('GET')) {
            return response()->json([
                'message' => 'Forum modul ini hanya dapat dibaca karena modul telah diarsipkan.',
                'code' => 'forum_read_only',
            ], 403);
        }

        return $next($request);
    }
}
