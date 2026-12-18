<?php

namespace App\Message;

/**
 * Something visible on the live page changed (score, event, status): push it to subscribers.
 */
final readonly class LiveUpdate
{
    public function __construct(
        public int $gameId,
        public int $competitionId,
    ) {
    }
}
