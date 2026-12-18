<?php

namespace App\Enum;

enum TeamStatus: string
{
    // Self-registration waiting for moderation
    case Pending = 'pending';
    case Active = 'active';
}
