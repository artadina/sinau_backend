<?php

namespace App\Services;

class ForumContentSanitizer
{
    // FR-L32, FR-L33, FR-L35: forum input is stored as plain text, never executable markup.
    public function sanitize(string $content): string
    {
        return trim(strip_tags($content));
    }
}
