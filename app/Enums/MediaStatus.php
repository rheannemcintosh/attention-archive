<?php

namespace App\Enums;

enum MediaStatus: string
{
    case Planned = 'planned';
    case Started = 'started';
    case Finished = 'finished';
    case Dropped = 'dropped';
}
