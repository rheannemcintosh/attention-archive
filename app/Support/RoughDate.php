<?php

namespace App\Support;

use App\Enums\DatePrecision;
use Carbon\CarbonImmutable;

/**
 * A date that may be known to the day, the month, the year, or not at all.
 *
 * A date known only to the month or year is held as the first day of that
 * period, so June 2019 is 2019-06-01 with month precision. An unknown date
 * has no date at all.
 */
final readonly class RoughDate
{
    private function __construct(
        public ?CarbonImmutable $date,
        public DatePrecision $precision,
    ) {}

    public static function day(int $year, int $month, int $day): self
    {
        return new self(CarbonImmutable::create($year, $month, $day), DatePrecision::Day);
    }

    public static function month(int $year, int $month): self
    {
        return new self(CarbonImmutable::create($year, $month, 1), DatePrecision::Month);
    }

    public static function year(int $year): self
    {
        return new self(CarbonImmutable::create($year, 1, 1), DatePrecision::Year);
    }

    public static function unknown(): self
    {
        return new self(null, DatePrecision::Unknown);
    }

    /**
     * Rebuild a rough date from its stored date and precision, moving the date
     * to the start of its period so the two always agree.
     */
    public static function fromStored(?CarbonImmutable $date, DatePrecision $precision): self
    {
        if ($date === null) {
            return self::unknown();
        }

        return match ($precision) {
            DatePrecision::Day => self::day($date->year, $date->month, $date->day),
            DatePrecision::Month => self::month($date->year, $date->month),
            DatePrecision::Year => self::year($date->year),
            DatePrecision::Unknown => self::unknown(),
        };
    }

    /**
     * Today where it is latest, in UTC+14: no later date has yet begun
     * anywhere in the world.
     */
    public static function latestToday(): CarbonImmutable
    {
        return CarbonImmutable::now('Pacific/Kiritimati')->startOfDay();
    }

    public function equals(self $other): bool
    {
        return $this->precision === $other->precision
            && $this->date?->toDateString() === $other->date?->toDateString();
    }
}
