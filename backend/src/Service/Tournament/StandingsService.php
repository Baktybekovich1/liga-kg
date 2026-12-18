<?php

namespace App\Service\Tournament;

use App\Dto\Standings\GroupStandings;
use App\Dto\Standings\StageStandings;
use App\Dto\Standings\StandingsRowView;
use App\Entity\Game;
use App\Entity\GroupTeam;
use App\Entity\Stage;
use App\Entity\StageGroup;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Loads a stage from the database and runs the pure StandingsCalculator for each of its groups.
 */
final readonly class StandingsService
{
    public function __construct(
        private EntityManagerInterface $em,
        private StandingsCalculator $calculator,
    ) {
    }

    /**
     * @param bool $publicOnly count only published games (public site); admins see drafts too
     */
    public function forStage(Stage $stage, bool $publicOnly = true): StageStandings
    {
        $groups = [];
        foreach ($stage->getGroups() as $group) {
            $groups[] = new GroupStandings(
                (int) $group->getId(),
                $group->getName(),
                $this->forGroup($group, $publicOnly),
            );
        }

        return new StageStandings((int) $stage->getId(), $stage->getName(), $stage->getType()->value, $groups);
    }

    /**
     * Raw rows keyed by position, used by the playoff draw.
     *
     * @return list<StandingsRow>
     */
    public function rowsForGroup(StageGroup $group, bool $publicOnly = false): array
    {
        $regulation = $group->getCompetition()->getRegulation();
        $groupTeams = $group->getTeams()->toArray();

        $teams = array_map(static fn (GroupTeam $gt) => new StandingsInputTeam(
            key: (int) $gt->getCompetitionTeam()->getId(),
            name: $gt->getCompetitionTeam()->getName(),
            lotsRank: $gt->getLotsRank(),
            pointsAdjustment: $gt->getPointsAdjustment(),
            withdrawn: $gt->getCompetitionTeam()->isWithdrawn(),
            qualifiedOverride: $gt->getQualifiedOverride(),
        ), $groupTeams);

        $qb = $this->em->createQueryBuilder()
            ->select('g')
            ->from(Game::class, 'g')
            ->where('g.group = :group')
            ->andWhere('g.archivedAt IS NULL')
            ->setParameter('group', $group)
            ->orderBy('g.date', 'ASC')
            ->addOrderBy('g.time', 'ASC')
            ->addOrderBy('g.id', 'ASC');
        if ($publicOnly) {
            $qb->andWhere('g.published = true');
        }
        /** @var list<Game> $games */
        $games = $qb->getQuery()->getResult();

        $inputs = [];
        foreach ($games as $game) {
            if (!$game->getTeam1() || !$game->getTeam2()) {
                continue;
            }
            // Live scores are hidden from the table when the regulation disables live mode
            if (!$regulation->liveScore && \App\Enum\GameStatus::Live === $game->getStatus()) {
                continue;
            }
            $inputs[] = new StandingsInputGame(
                (int) $game->getTeam1()->getId(),
                (int) $game->getTeam2()->getId(),
                $game->getScore1(),
                $game->getScore2(),
                $game->getStatus(),
                $game->getForfeitLoserSide(),
            );
        }

        return $this->calculator->calculate($teams, $inputs, $regulation, $group->getStage()->getQualifiersPerGroup());
    }

    /** @return list<StandingsRowView> */
    private function forGroup(StageGroup $group, bool $publicOnly): array
    {
        $byId = [];
        foreach ($group->getTeams() as $gt) {
            $byId[$gt->getCompetitionTeam()->getId()] = $gt->getCompetitionTeam();
        }

        return array_map(static fn (StandingsRow $r) => new StandingsRowView(
            position: $r->position,
            competitionTeamId: (int) $r->team->key,
            teamName: $r->team->name,
            logoUrl: $byId[$r->team->key]->getTeam()?->getLogoUrl(),
            played: $r->played,
            won: $r->won,
            drawn: $r->drawn,
            lost: $r->lost,
            goalsFor: $r->goalsFor,
            goalsAgainst: $r->goalsAgainst,
            goalDifference: $r->goalDifference(),
            points: $r->points,
            live: $r->live,
            qualified: $r->qualified,
            needsLots: $r->needsLots,
            withdrawn: $r->team->withdrawn,
            form: $r->form,
        ), $this->rowsForGroup($group, $publicOnly));
    }
}
