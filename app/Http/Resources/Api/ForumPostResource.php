<?php

namespace App\Http\Resources\Api;

use App\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ForumPostResource extends JsonResource
{
    // FR-L34, AC-33: expose display names and the Pengajar marker without private author data.
    public function toArray(Request $request): array
    {
        $author = $this->author;
        $authorDeleted = $author === null || $author->trashed();

        return [
            'id' => $this->id,
            'content' => $this->content,
            'author' => [
                'name' => $authorDeleted ? 'Pengguna dihapus' : $author->name,
                'is_teacher' => ! $authorDeleted && $author->role === Role::Admin->value,
            ],
            'unit' => $this->whenLoaded('unit', fn (): ?array => $this->unit === null
                ? null
                : ['id' => $this->unit->id, 'title' => $this->unit->title]),
            'created_at' => $this->created_at,
        ];
    }
}
