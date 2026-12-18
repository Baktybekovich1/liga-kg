<?php

namespace App\Enum;

enum StageStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Finished = 'finished';
}
