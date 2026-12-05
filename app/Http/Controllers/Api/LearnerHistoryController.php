<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\LearnerBadgeResource;
use App\Http\Resources\Api\LearnerHistoryModuleResource;
use App\Http\Resources\Api\LearnerProgressResource;
use App\Models\Module;
use App\Services\LearnerHistoryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\JsonResponse;

class LearnerHistoryController extends Controller
{
    public function __construct(private readonly LearnerHistoryService $history)
    {
    }

    // FR-L26, FR-L27, AC-17, AC-30: list progress for published modules only.
    public function progress(Request $request): AnonymousResourceCollection
    {
        return LearnerProgressResource::collection(
            $this->history->progress((int) $request->user()->id),
        );
    }

    // FR-L24, FR-L25, AC-29, AC-30: read only the authenticated Learner's module history.
    public function moduleHistory(Request $request, Module $module): JsonResource|JsonResponse
    {
        if (! Module::query()->published()->whereKey($module->id)->exists()) {
            return response()->json([
                'message' => 'Data yang diminta tidak ditemukan atau belum dapat diakses.',
            ], 404);
        }

        return new LearnerHistoryModuleResource(
            $this->history->moduleHistory((int) $request->user()->id, $module),
        );
    }

    // FR-L27, AB-10, AC-30: list personal badges without exposing other Learners.
    public function badges(Request $request): AnonymousResourceCollection
    {
        return LearnerBadgeResource::collection(
            $this->history->badges((int) $request->user()->id),
        );
    }
}
