<?php

namespace App\Http\Requests\Shows;

use App\Enums\MediaStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Whether a show was started, finished or dropped, and when.
 */
class MarkShowStatusRequest extends MarkWatchedRequest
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
            'status' => ['required', Rule::enum(MediaStatus::class)->except([MediaStatus::Planned])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'date.required' => __('Choose a date.'),
        ];
    }

    public function status(): MediaStatus
    {
        return MediaStatus::from($this->validated('status'));
    }
}
