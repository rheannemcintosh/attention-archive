<?php

use App\Enums\DatePrecision;
use App\Support\RoughDate;
use Carbon\CarbonImmutable;

test('a rough date is held as the first day of its period', function (RoughDate $date, string $expected) {
    expect($date->date?->toDateString())->toBe($expected);
})->with([
    'month' => [RoughDate::month(2019, 6), '2019-06-01'],
    'year' => [RoughDate::year(2019), '2019-01-01'],
]);

test('an unknown date has no date', function () {
    expect(RoughDate::unknown()->date)->toBeNull()
        ->and(RoughDate::unknown()->precision)->toBe(DatePrecision::Unknown);
});

test('a stored date is moved to the start of its period', function () {
    $date = RoughDate::fromStored(CarbonImmutable::parse('2019-06-21'), DatePrecision::Month);

    expect($date->equals(RoughDate::month(2019, 6)))->toBeTrue();
});

test('a stored date with no date is unknown', function () {
    expect(RoughDate::fromStored(null, DatePrecision::Day)->equals(RoughDate::unknown()))->toBeTrue();
});

test('rough dates with the same date but different precisions are not equal', function () {
    expect(RoughDate::day(2019, 6, 1)->equals(RoughDate::month(2019, 6)))->toBeFalse();
});

test('a rough date is before another only when it certainly is', function (RoughDate $date, RoughDate $other, bool $expected) {
    expect($date->isBefore($other))->toBe($expected);
})->with([
    'the day before' => [RoughDate::day(2019, 6, 11), RoughDate::day(2019, 6, 12), true],
    'the same day' => [RoughDate::day(2019, 6, 12), RoughDate::day(2019, 6, 12), false],
    'the month a day is in' => [RoughDate::month(2019, 6), RoughDate::day(2019, 6, 12), false],
    'the month before a day' => [RoughDate::month(2019, 5), RoughDate::day(2019, 6, 1), true],
    'the year a month is in' => [RoughDate::year(2019), RoughDate::month(2019, 6), false],
    'the year before a year' => [RoughDate::year(2018), RoughDate::year(2019), true],
    'the year after' => [RoughDate::year(2020), RoughDate::year(2019), false],
    'unknown before a date' => [RoughDate::unknown(), RoughDate::year(2019), false],
    'a date before unknown' => [RoughDate::year(2019), RoughDate::unknown(), false],
]);
