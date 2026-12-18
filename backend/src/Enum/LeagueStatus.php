<?php

namespace App\Enum;

enum LeagueStatus: string
{
    // Visible to admins only
    case Draft = 'draft';
    // Visible on the public site and in the league list
    case Published = 'published';
}
