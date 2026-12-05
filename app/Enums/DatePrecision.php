<?php

namespace App\Enums;

/**
 * How much of a date is known. A date known only to the month or year is
 * stored as the first day of that period, so dates still sort in order.
 */
enum DatePrecision: string
{
    case Day = 'day';
    case Month = 'month';
    case Year = 'year';
    case Unknown = 'unknown';
}
