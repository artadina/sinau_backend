<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class ForumTopicResource extends JsonResource
{
    // FR-L31, FR-L34: summarize topics and include their reply counts.
    public function toArray(Request $request): array
    {
        $post = ForumPostResource::make($this)->resolve($request);

        return [
            'id' => $this->id,
            'module_id' => $this->module_id,
            'author' => $post['author'],
            'content_preview' => Str::length($post['content']) > 160
                ? Str::substr($post['content'], 0, 157).'...'
                : $post['content'],
            'unit' => $post['unit'],
            'reply_count' => (int) $this->replies_count,
            'created_at' => $this->created_at,
        ];
    }
}
