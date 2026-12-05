<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearnerBadgeResource extends JsonResource
{
    // FR-L27, AB-10: serialize the canonical personal badge shape.
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'module' => [
                'id' => (int) $this->module->id,
                'title' => $this->module->title,
            ],
            'earned_at' => $this->earned_at->toIso8601String(),
        ];
    }
}
