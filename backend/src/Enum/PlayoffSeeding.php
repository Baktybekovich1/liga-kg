<?php

namespace App\Enum;

enum PlayoffSeeding: string
{
    // 1 vs N, 2 vs N-1, ... (cross-group A1-B2 when coming from groups)
    case Classic = 'classic';
    // Admin sets pairs manually
    case Manual = 'manual';
}
