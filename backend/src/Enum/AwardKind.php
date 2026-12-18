<?php

namespace App\Enum;

enum AwardKind: string
{
    // Suggested automatically from goals
    case TopScorer = 'top_scorer';
    // Suggested automatically from assists
    case TopAssistant = 'top_assistant';
    // Anything named by admin ("Best goalkeeper", "The calmest one"...)
    case Custom = 'custom';
}
