<?php

namespace App\Enum;

enum PlayoffDrawResolution: string
{
    // Straight to penalties
    case Penalties = 'penalties';
    // Extra time, then penalties
    case ExtraTimeThenPenalties = 'extra_time_penalties';
}
