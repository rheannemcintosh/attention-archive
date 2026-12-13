<?php

namespace App\Http\Requests\Shows;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * When a whole show was watched, and whether its specials were watched too.
 */
class MarkShowWatchedRequest extends MarkWatchedRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'include_specials' => ['boolean'],
        ];
    }
}
