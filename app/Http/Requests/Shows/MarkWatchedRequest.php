<?php

namespace App\Http\Requests\Shows;

use App\Enums\DatePrecision;
use App\Support\RoughDate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * When something was watched: on a day, in a month, in a year, or at an
 * unknown time. The date is given as 2019-06-12, 2019-06 or 2019 to match
 * the precision, and can't be in the future.
 */
class MarkWatchedRequest extends FormRequest
{
    /**
     * The earliest year that can be given, to catch typos such as 201.
     */
    private const int EARLIEST_YEAR = 1900;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $today = self::latestToday();

        return [
            'precision' => ['required', Rule::enum(DatePrecision::class)],
            'date' => match ($this->precision()) {
                DatePrecision::Day => [
                    'required', 'date_format:Y-m-d',
                    'after_or_equal:'.self::EARLIEST_YEAR.'-01-01',
                    'before_or_equal:'.$today->format('Y-m-d'),
                ],
                DatePrecision::Month => [
                    'required', 'date_format:Y-m',
                    'after_or_equal:'.self::EARLIEST_YEAR.'-01',
                    'before_or_equal:'.$today->format('Y-m'),
                ],
                DatePrecision::Year => [
                    'required', 'integer', 'between:'.self::EARLIEST_YEAR.','.$today->year,
                ],
                default => ['nullable'],
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => __('Choose when you watched it.'),
            'date.date_format' => __('That isn\'t a valid date.'),
            'date.integer' => __('That isn\'t a valid year.'),
            'date.before_or_equal' => __('That date is in the future.'),
            'date.after_or_equal' => __('That date is too long ago.'),
            'date.between' => __('Choose a year from :min to :max.'),
        ];
    }

    /**
     * The validated date as a rough date.
     */
    public function roughDate(): RoughDate
    {
        $date = (string) $this->validated('date');

        return match ($this->precision()) {
            DatePrecision::Day => RoughDate::day(...array_map(intval(...), explode('-', $date))),
            DatePrecision::Month => RoughDate::month(...array_map(intval(...), explode('-', $date))),
            DatePrecision::Year => RoughDate::year((int) $date),
            default => RoughDate::unknown(),
        };
    }

    private function precision(): ?DatePrecision
    {
        return DatePrecision::tryFrom((string) $this->input('precision'));
    }

    /**
     * Today where it is latest, in UTC+14. The browser sends its own today,
     * which may already be tomorrow in UTC, and this allows it without
     * allowing any date that hasn't yet begun somewhere.
     */
    private static function latestToday(): CarbonImmutable
    {
        return CarbonImmutable::now('Pacific/Kiritimati');
    }
}
