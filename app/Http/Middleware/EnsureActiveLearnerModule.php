<?php

namespace App\Http\Middleware;

use App\Models\ForumPost;
use App\Models\Module;
use App\Models\TestAttempt;
use App\Models\Unit;
use App\Services\LearnerModuleAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveLearnerModule
{
    // FR-L40, AB-18, AC-74: block activity endpoints for modules outside the Learner's active module.
    public function __construct(private readonly LearnerModuleAccessService $moduleAccess) {}

    public function handle(Request $request, Closure $next): Response
    {
        $moduleId = $this->moduleId($request);
        if ($moduleId === null) {
            return $next($request);
        }

        $this->moduleAccess->ensureAccessible((int) $request->user()->id, $moduleId);

        return $next($request);
    }

    // FR-L40, AB-18, AC-74: resolve module ownership for module-, unit-, attempt-, and post-scoped routes.
    private function moduleId(Request $request): ?int
    {
        $module = $request->route('module');
        if ($module !== null) {
            return (int) ($module instanceof Module ? $module->getKey() : $module);
        }

        $unit = $request->route('unit');
        if ($unit !== null) {
            $unitModel = $unit instanceof Unit ? $unit : Unit::query()->findOrFail($unit);

            return (int) $unitModel->module_id;
        }

        $attempt = $request->route('attempt');
        if ($attempt !== null) {
            $attemptModel = $attempt instanceof TestAttempt
                ? $attempt
                : TestAttempt::query()->findOrFail($attempt);

            if ((int) $attemptModel->user_id !== (int) $request->user()->id) {
                return null;
            }

            return (int) $attemptModel->module_id;
        }

        $post = $request->route('post');
        if ($post !== null) {
            $postModel = $post instanceof ForumPost ? $post : ForumPost::query()->findOrFail($post);

            return (int) $postModel->module_id;
        }

        return null;
    }
}
