<?php

namespace App\Casts;

use App\Enums\DatePrecision;
use App\Support\RoughDate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Casts an attribute such as `started` to a RoughDate, stored across two
 * columns: `started_on` (a date) and `started_on_precision`.
 *
 * @implements CastsAttributes<RoughDate|null, mixed>
 */
class AsRoughDate implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?RoughDate
    {
        $precision = $attributes["{$key}_on_precision"] ?? null;

        if ($precision === null) {
            return null;
        }

        $date = $attributes["{$key}_on"] ?? null;

        return RoughDate::fromStored(
            $date === null ? null : CarbonImmutable::parse($date),
            DatePrecision::from($precision),
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, string|null>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null) {
            return ["{$key}_on" => null, "{$key}_on_precision" => null];
        }

        if (! $value instanceof RoughDate) {
            throw new InvalidArgumentException("The {$key} attribute must be a RoughDate or null.");
        }

        return [
            "{$key}_on" => $value->date?->toDateString(),
            "{$key}_on_precision" => $value->precision->value,
        ];
    }
}
