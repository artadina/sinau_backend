<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CertificateResource extends JsonResource
{
    // FR-L36, AC-63: expose certificate metadata without any test scores.
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'type' => $this->type,
            'certificate_number' => $this->certificate_number,
            'learner_name' => $this->learner_name,
            'module_title' => $this->module_title,
            'issued_at' => $this->issued_at->toIso8601String(),
            'download_url' => '/api/certificates/'.$this->id.'/pdf',
        ];
    }
}
