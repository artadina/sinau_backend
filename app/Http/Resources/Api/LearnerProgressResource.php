<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearnerProgressResource extends JsonResource
{
    // FR-L26, FR-L27, FR-L37, FR-L40, AC-17, AC-65, AC-74: serialize progress, lock, and score values.
    public function toArray(Request $request): array
    {
        $badge = $this->resource['badge'];

        return [
            'module' => $this->resource['module'],
            'status' => $this->resource['status'],
            'locked' => (bool) $this->resource['locked'],
            'progress_percent' => (int) $this->resource['progress_percent'],
            'progress' => $this->resource['progress'],
            'units_completed' => (int) $this->resource['units_completed'],
            'units_total' => (int) $this->resource['units_total'],
            'pre_test' => $this->resource['pre_test'],
            'post_test' => $this->resource['post_test'],
            'pre_score' => $this->resource['pre_score'] === null
                ? null
                : round((float) $this->resource['pre_score'], 2),
            'post_score' => $this->resource['post_score'] === null
                ? null
                : round((float) $this->resource['post_score'], 2),
            'score_difference' => $this->resource['score_difference'] === null
                ? null
                : round((float) $this->resource['score_difference'], 2),
            'attempt_count' => (int) $this->resource['attempt_count'],
            'badge' => $badge === null
                ? null
                : (new LearnerBadgeResource($badge))->resolve($request),
        ];
    }
}
