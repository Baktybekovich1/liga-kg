<?php

namespace App\Enum;

enum WithdrawalPolicy: string
{
    // All matches of a withdrawn team are annulled
    case Annul = 'annul';
    // Played matches stay, remaining ones become forfeits
    case KeepForfeits = 'keep_forfeits';
}
