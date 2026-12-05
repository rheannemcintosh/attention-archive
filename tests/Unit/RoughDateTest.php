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
