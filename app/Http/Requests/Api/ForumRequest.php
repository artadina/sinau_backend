<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

abstract class ForumRequest extends FormRequest
{
    // FR-L32, FR-L33, FR-L35: normalize outer whitespace before validation.
    protected function trimText(string $key): void
    {
        $value = $this->input($key);

        if (is_string($value)) {
            $trimmed = preg_replace('/^\s+|\s+$/u', '', $value);
            $this->merge([$key => $trimmed ?? trim($value)]);
        }
    }

    // AB-16: return field validation errors in friendly Indonesian.
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422));
    }
}
