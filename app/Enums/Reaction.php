<?php

namespace App\Enums;

enum Reaction: string
{
    case Painful = 'painful';
    case Passable = 'passable';
    case Pleasant = 'pleasant';
    case Praiseworthy = 'praiseworthy';
    case Perfect = 'perfect';
}
