<?php

namespace App\Enum;

enum SuspensionKind: string
{
    // Yellow cards threshold reached
    case YellowCards = 'yellow_cards';
    case RedCard = 'red_card';
    // Manual disqualification by admin
    case Manual = 'manual';
}
