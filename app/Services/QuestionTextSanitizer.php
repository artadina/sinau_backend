<?php

namespace App\Services;

class QuestionTextSanitizer
{
    // FR-A05, FR-A11: store question content as plain text while preserving line breaks and literal comparisons.
    public function sanitize(?string $text): string
    {
        $text = html_entity_decode($text ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/<(?:br|\/p|\/div|\/li|\/h[1-6]|\/(?:ul|ol))\b[^>]*>/i', "\n", $text) ?? $text;

        return trim(strip_tags($text));
    }
}
