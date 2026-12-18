<?php

namespace App\Service\Tournament;

use App\Dto\GenerateScheduleInput;
use App\Entity\CompetitionTeam;
use App\Entity\Game;
use App\Entity\GroupTeam;
use App\Entity\Round;
use App\Entity\Stage;
use App\Entity\StageGroup;
use App\Enum\ParticipationStatus;
use App\Enum\StageType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Builds draft rounds and games for a round-robin or group stage.
 * Only distributes games across rounds: no time slots, no venue capacity (admin sets times).
 * Everything is created unpublished; the admin edits and publishes round by round.
 */
final readonly class ScheduleGenerator
{
    public function __construct(
        private EntityManagerInterface $em,
        private RoundRobinScheduler $scheduler,
    ) {
    }

    /** @return list<Round> */
    public function generate(Stage $stage, GenerateScheduleInput $input): array
    {
        if (!$stage->getType()->hasTable()) {
            throw new TournamentException('Use the playoff draw for playoff stages.');
        }

        $this->clearDraft($stage, $input->replaceDraft);
        $this->ensureGroups($stage, $input->autoDistribute);

        // Pairings per group, then merged so that round N contains round N of every group
        $perGroup = [];
        foreach ($stage->getGroups() as $group) {
            $teams = array_map(
                static fn (GroupTeam $gt) => $gt->getCompetitionTeam(),
                array_values(array_filter(
                    $group->getTeams()->toArray(),
                    static fn (GroupTeam $gt) => !$gt->getCompetitionTeam()->isWithdrawn(),
                )),
            );
            if (count($teams) < 2) {
                throw new TournamentException(sprintf('Group "%s" needs at least 2 teams.', $group->getName()));
            }
            $perGroup[] = [$group, $this->scheduler->generate($teams, $stage->getRoundRobinCycles())];
        }

        $roundsCount = max(array_map(static fn (array $g) => count($g[1]), $perGroup));
        $rounds = [];
        for ($r = 0; $r < $roundsCount; ++$r) {
            $round = (new Round())
                ->setStage($stage)
                ->setNumber($r + 1)
                ->setDate($input->firstRoundDate?->modify(sprintf('+%d days', $r * $input->daysBetweenRounds)));
            $this->em->persist($round);
            $stage->getRounds()->add($round);
            $rounds[] = $round;

            foreach ($perGroup as [$group, $pairsByRound]) {
                foreach ($pairsByRound[$r] ?? [] as [$a, $b]) {
                    $game = (new Game())
                        ->setRound($round)
                        ->setGroup($group)
                        ->setTeam1($a)
                        ->setTeam2($b)
                        ->setDate($round->getDate());
                    // Keep the inverse side in sync for callers working within the same request
                    $round->getGames()->add($game);
                    $this->em->persist($game);
                }
            }
        }

        return $rounds;
    }

    private function clearDraft(Stage $stage, bool $replace): void
    {
        $rounds = $stage->getRounds()->toArray();
        if ([] === $rounds) {
            return;
        }
        if (!$replace) {
            throw new TournamentException('Schedule already exists. Pass replaceDraft=true to regenerate it.');
        }
        foreach ($rounds as $round) {
            foreach ($round->getGames() as $game) {
                if ($round->isPublished() || $game->isPublished() || $game->hasResult()) {
                    throw new TournamentException('Published games or games with results cannot be regenerated.');
                }
            }
        }
        // Drafts were never public: removing them is safe and keeps the schedule clean
        foreach ($rounds as $round) {
            foreach ($round->getGames() as $game) {
                $this->em->remove($game);
            }
            $this->em->remove($round);
            $stage->getRounds()->removeElement($round);
        }
        $this->em->flush();
    }

    private function ensureGroups(Stage $stage, bool $autoDistribute): void
    {
        $competition = $stage->getCompetition();
        $groupsNeeded = StageType::Groups === $stage->getType() ? (int) $stage->getGroupsCount() : 1;

        if ($stage->getGroups()->isEmpty()) {
            for ($i = 0; $i < $groupsNeeded; ++$i) {
                $group = (new StageGroup())
                    ->setName(1 === $groupsNeeded ? 'Таблица' : 'Группа '.chr(ord('A') + $i))
                    ->setSortOrder($i);
                $stage->addGroup($group);
                $this->em->persist($group);
            }
        }

        $hasTeams = $stage->getGroups()->exists(static fn (int $k, StageGroup $g) => !$g->getTeams()->isEmpty());
        if ($hasTeams || !$autoDistribute) {
            return;
        }

        /** @var list<CompetitionTeam> $teams */
        $teams = $this->em->getRepository(CompetitionTeam::class)->findBy(
            ['competition' => $competition, 'status' => ParticipationStatus::Approved, 'archivedAt' => null],
            ['id' => 'ASC'],
        );
        $groups = $stage->getGroups()->toArray();
        $n = count($groups);
        foreach ($teams as $i => $team) {
            // Snake distribution: A B C C B A A B C ...
            $lap = intdiv($i, $n);
            $idx = 0 === $lap % 2 ? $i % $n : $n - 1 - ($i % $n);
            $groupTeam = (new GroupTeam())
                ->setGroup($groups[$idx])
                ->setCompetitionTeam($team)
                ->setSeed($lap);
            $groups[$idx]->getTeams()->add($groupTeam);
            $this->em->persist($groupTeam);
        }
    }
}
