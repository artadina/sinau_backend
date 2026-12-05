<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearnerHistoryModuleResource extends JsonResource
{
    // FR-L24, FR-L25, AC-29: serialize full completed history and comparison values.
    public function toArray(Request $request): array
    {
        $attempts = array_map(fn (array $attempt): array => [
            'id' => (int) $attempt['id'],
            'type' => $attempt['type'],
            'score' => round((float) $attempt['score'], 2),
            'completed_at' => $attempt['completed_at']->toIso8601String(),
            'used_for_comparison' => (bool) $attempt['used_for_comparison'],
        ], $this->resource['attempts']);
        $badge = $this->resource['badge'];

        return [
            'module' => $this->resource['module'],
            'attempts' => $attempts,
            'comparison' => [
                'pre_score' => $this->score($this->resource['comparison']['pre_score']),
                'post_score' => $this->score($this->resource['comparison']['post_score']),
                'score_difference' => $this->score($this->resource['comparison']['score_difference']),
                'pre_attempt_id' => $this->resource['comparison']['pre_attempt_id'],
                'post_attempt_id' => $this->resource['comparison']['post_attempt_id'],
            ],
            'units' => $this->resource['units'],
            'badge' => $badge === null
                ? null
                : (new LearnerBadgeResource($badge))->resolve($request),
        ];
    }

    private function score(?float $score): ?float
    {
        return $score === null ? null : round($score, 2);
    }
}
