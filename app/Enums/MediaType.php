<?php

namespace App\Enums;

/**
 * The kind of a media item. Stored as a plain string, so adding a kind (such as
 * a movie or a book) is a new case here and needs no migration.
 */
enum MediaType: string
{
    case Show = 'show';
    case Season = 'season';
    case Episode = 'episode';
}
