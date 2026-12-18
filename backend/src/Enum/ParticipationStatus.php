<?php

namespace App\Enum;

enum ParticipationStatus: string
{
    // Self-registered team waiting for admin approval
    case Pending = 'pending';
    case Approved = 'approved';
    // Withdrawn (no-shows limit or admin decision)
    case Withdrawn = 'withdrawn';
}
