<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LearnerModuleUnitResource extends JsonResource
{
    // FR-L09, FR-L39, AC-14, AC-68: list active-unit state and authorized reading download capability.
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'sequence_order' => $this->sequence_order,
            'status' => $this->learner_status,
            'can_download' => (bool) ($this->can_download ?? false),
        ];
    }
}
