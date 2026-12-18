<?php

namespace App\Service\Tournament;

use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Enum\StageType;

/**
 * Winner of a competition: the final's winner when the last stage is a playoff,
 * otherwise the leader of the last single-table stage.
 */
final readonly class ChampionResolver
{
    public function __construct(
        private PlayoffService $playoff,
        private StandingsService $standings,
    ) {
    }

    public function resolve(Competition $competition): ?CompetitionTeam
    {
        $stages = array_values(array_filter($competition->getStages()->toArray(), static fn ($s) => !$s->isArchived()));
        $last = end($stages);
        if (!$last) {
            return null;
        }
        if (StageType::Playoff === $last->getType()) {
            $final = null;
            foreach ($last->getRounds() as $round) {
                $final = $round;
            }
            $games = array_values(array_filter($final?->getGames()->toArray() ?? [], static fn ($g) => 0 === $g->getBracketSlot()));
            usort($games, static fn ($a, $b) => $a->getLeg() <=> $b->getLeg());

            return $games ? $this->playoff->tieWinner($games, $last->getPlayoffLegs()) : null;
        }
        if (1 !== $last->getGroups()->count()) {
            return null;
        }
        $rows = $this->standings->rowsForGroup($last->getGroups()->first(), true);
        if (!$rows) {
            return null;
        }
        foreach ($last->getGroups()->first()->getTeams() as $gt) {
            if ($gt->getCompetitionTeam()->getId() === $rows[0]->team->key) {
                return $gt->getCompetitionTeam();
            }
        }

        return null;
    }
}
