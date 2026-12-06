<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MaxQuestionImages implements ValidationRule
{
    // FR-A05, FR-A11, AC-62: each question-text field may contain at most five images.
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match_all('/<img\b/i', $value) > 5) {
            $fail(':attribute maksimal berisi 5 gambar.');
        }
    }
}
