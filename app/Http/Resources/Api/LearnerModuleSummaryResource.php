<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearnerModuleSummaryResource extends JsonResource
{
    // FR-L08, FR-L37, FR-L40, FR-L41, FR-L42, AC-14, AC-65, AC-74, AC-75, AC-76: expose creator, progress, lock, and popularity.
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'creator_name' => $this->creator?->display_name,
            'cover' => $this->cover_image === null
                ? null
                : '/storage/'.ltrim($this->cover_image, '/'),
            'active_unit_count' => (int) $this->active_unit_count,
            'estimated_duration' => (int) ($this->estimated_duration ?? 0),
            'status' => $this->learner_status,
            'locked' => (bool) $this->progress_summary['locked'],
            'learner_count' => (int) $this->progress_summary['learner_count'],
            'popularity_rank' => (int) $this->progress_summary['popularity_rank'],
            'progress_percentage' => (int) $this->progress_percentage,
            'progress' => [
                'completed_steps' => (int) $this->progress_summary['completed_steps'],
                'total_steps' => (int) $this->progress_summary['total_steps'],
                'position_label' => $this->progress_summary['position_label'],
            ],
        ];
    }
}
