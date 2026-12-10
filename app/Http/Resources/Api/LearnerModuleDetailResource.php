<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearnerModuleDetailResource extends JsonResource
{
    // FR-L09, FR-L37, FR-L39, AB-03, AC-65, AC-68: return step states and reading download metadata.
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'learning_objectives' => $this->learning_objectives,
            'progress_percentage' => (int) $this->progress_percentage,
            'progress' => [
                'completed_steps' => (int) $this->progress_summary['completed_steps'],
                'total_steps' => (int) $this->progress_summary['total_steps'],
                'position_label' => $this->progress_summary['position_label'],
                'steps' => $this->progress_summary['steps'],
            ],
            'can_download_all' => (bool) $this->can_download_all,
            'content_updated_at' => $this->content_updated_at?->toIso8601String(),
            'pre_test' => ['status' => $this->pre_test_status],
            'post_test' => ['status' => $this->post_test_status],
            'units' => LearnerModuleUnitResource::collection($this->units)
                ->resolve($request),
        ];
    }
}
