<?php

namespace App\Service\Player;

use App\Entity\Award;
use App\Entity\GameEvent;
use App\Entity\GameLineupEntry;
use App\Entity\Player;
use App\Entity\RosterEntry;
use App\Enum\CompetitionStatus;
use App\Enum\GameEventType;
use App\Enum\GameStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Public player card: all leagues at once — seasons, teams with goals for each team, trophies, games.
 * Statistics come from match events tied to the team the player was in; forfeits are excluded.
 */
final readonly class PlayerProfileService
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return array<string, mixed>|null null when the profile is hidden */
    public function profile(Player $player): ?array
    {
        if ($player->isProfileHidden()) {
            return null;
        }
        $entries = $this->em->getRepository(RosterEntry::class)->findBy(['player' => $player], ['id' => 'DESC']);
        $competitions = [];
        foreach ($entries as $entry) {
            $c = $entry->getCompetition();
            if (CompetitionStatus::Draft === $c->getStatus() || !$c->getLeague()->isPublished()) {
                continue;
            }
            $competitions[$c->getId()] = [
                'competitionId' => $c->getId(),
                'competition' => $c->getName(),
                'competitionSlug' => $c->getSlug(),
                'season' => $c->getSeasonLabel(),
                'league' => $c->getLeague()->getName(),
                'leagueSlug' => $c->getLeague()->getSlug(),
                'team' => $entry->getCompetitionTeam()->getName(),
                'teamId' => $entry->getCompetitionTeam()->getTeam()->getId(),
                'number' => $entry->getShirtNumber(),
                'games' => 0, 'goals' => 0, 'assists' => 0, 'yellow' => 0, 'red' => 0,
            ];
        }

        // Appearances: declared in a played (non-forfeit) published game
        foreach ($this->em->getRepository(GameLineupEntry::class)->findBy(['player' => $player]) as $line) {
            $g = $line->getGame();
            $cid = $g->getCompetition()->getId();
            if (isset($competitions[$cid]) && $g->isPublished() && GameStatus::Finished === $g->getStatus()) {
                ++$competitions[$cid]['games'];
            }
        }
        $keys = [GameEventType::Goal->value => 'goals', GameEventType::Assist->value => 'assists', GameEventType::YellowCard->value => 'yellow', GameEventType::RedCard->value => 'red'];
        foreach ($this->em->getRepository(GameEvent::class)->findBy(['player' => $player]) as $e) {
            $g = $e->getGame();
            $cid = $g->getCompetition()->getId();
            if (isset($competitions[$cid]) && $g->isPublished() && GameStatus::Forfeit !== $g->getStatus()) {
                ++$competitions[$cid][$keys[$e->getType()->value]];
            }
        }

        // Career per team (across leagues and seasons)
        $teams = [];
        foreach ($competitions as $c) {
            $t = &$teams[$c['teamId']];
            $t ??= ['team' => $c['team'], 'seasons' => [], 'games' => 0, 'goals' => 0, 'trophies' => []];
            $t['seasons'][] = $c['season'] ?? $c['competition'];
            $t['games'] += $c['games'];
            $t['goals'] += $c['goals'];
            unset($t);
        }

        $awards = array_map(static fn (Award $a) => [
            'name' => $a->getName(),
            'competition' => $a->getCompetition()->getName(),
            'season' => $a->getCompetition()->getSeasonLabel(),
        ], array_filter(
            $this->em->getRepository(Award::class)->findBy(['player' => $player]),
            static fn (Award $a) => !$a->isSuggested() && CompetitionStatus::Draft !== $a->getCompetition()->getStatus(),
        ));

        $current = array_values($competitions)[0] ?? null;

        return [
            'id' => $player->getId(),
            'name' => $player->getDisplayName(),
            'photoUrl' => $player->getPublicPhotoUrl(),
            'birthDate' => $player->getPublicBirthDate(),
            'age' => $player->getPublicBirthDate() ? $player->getAge() : null,
            'currentTeam' => $current['team'] ?? null,
            'currentNumber' => $current['number'] ?? null,
            'competitions' => array_values($competitions),
            'teams' => array_values($teams),
            'awards' => array_values($awards),
        ];
    }
}
