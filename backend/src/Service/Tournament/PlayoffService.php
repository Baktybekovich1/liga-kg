<?php

namespace App\Service\Tournament;

use App\Dto\PlayoffDrawInput;
use App\Entity\CompetitionTeam;
use App\Entity\Game;
use App\Entity\Round;
use App\Entity\Stage;
use App\Enum\GameStatus;
use App\Enum\PlayoffSeeding;
use App\Enum\StageType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Playoff bracket: draw from the previous stage's table (classic seeding) or manual pairs,
 * and winner progression once a tie is decided.
 *
 * Bracket layout: round k has 2^(R-k) slots; winners of slots 2i and 2i+1 meet in slot i of round k+1.
 * Two-legged ties are two games with the same slot (leg 1 and 2). Third-place game: final round, slot 1.
 */
final readonly class PlayoffService
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlayoffBracket $bracket,
        private StandingsService $standings,
    ) {
    }

    /** @return list<Round> */
    public function draw(Stage $stage, PlayoffDrawInput $input): array
    {
        if (StageType::Playoff !== $stage->getType()) {
            throw new TournamentException('Only playoff stages have a bracket.');
        }
        $this->clearDraft($stage, $input->replaceDraft);

        $pairs = PlayoffSeeding::Manual === $stage->getPlayoffSeeding()
            ? $this->manualPairs($stage, $input->pairs)
            : $this->bracket->firstRoundPairs($this->qualifiersFromPreviousStage($stage));

        return $this->buildBracket($stage, $pairs);
    }

    /**
     * Called after a playoff game result changes: moves the tie winner into the next round.
     */
    public function advance(Game $game): void
    {
        $stage = $game->getStage();
        if (StageType::Playoff !== $stage->getType() || null === $game->getBracketSlot()) {
            return;
        }
        $roundNumber = $game->getRound()->getNumber();
        $slot = $game->getBracketSlot();
        $tieGames = $this->tieGames($stage, $roundNumber, $slot);
        $winner = $this->tieWinner($tieGames, $stage->getPlayoffLegs());
        if (null === $winner) {
            return;
        }
        $loser = $tieGames[0]->getTeam1() === $winner ? $tieGames[0]->getTeam2() : $tieGames[0]->getTeam1();

        $nextRound = $this->roundByNumber($stage, $roundNumber + 1);
        if (null === $nextRound) {
            return;
        }
        $side = 0 === $slot % 2 ? 1 : 2;
        foreach ($this->tieGames($stage, $roundNumber + 1, intdiv($slot, 2)) as $next) {
            // Second leg swaps display order
            $next->setTeam(2 === $next->getLeg() ? 3 - $side : $side, $winner);
        }

        // Losers of the semi-finals go to the third-place game
        $isSemiFinal = null === $this->roundByNumber($stage, $roundNumber + 2);
        if ($isSemiFinal && $stage->hasThirdPlaceGame() && $loser) {
            foreach ($this->tieGames($stage, $roundNumber + 1, 1) as $third) {
                $third->setTeam(2 === $third->getLeg() ? 3 - $side : $side, $loser);
            }
        }
    }

    /**
     * Winner of a tie, or null while undecided. Single game: score, then penalties.
     * Two legs: aggregate, then penalties of the second leg (no away-goals rule).
     *
     * @param list<Game> $games
     */
    public function tieWinner(array $games, int $legs): ?CompetitionTeam
    {
        if (count($games) < $legs) {
            return null;
        }
        $first = $games[0];
        $teamA = $first->getTeam1();
        $teamB = $first->getTeam2();
        if (!$teamA || !$teamB) {
            return null;
        }
        $aggA = $aggB = 0;
        $last = null;
        foreach ($games as $g) {
            if (!in_array($g->getStatus(), [GameStatus::Finished, GameStatus::Forfeit], true)) {
                return null;
            }
            if (GameStatus::Forfeit === $g->getStatus() && null !== $g->getForfeitLoserSide()) {
                // Forfeit decides the tie immediately
                return $g->getTeam(3 - $g->getForfeitLoserSide());
            }
            if (!$g->hasResult()) {
                return null;
            }
            $aIsTeam1 = $g->getTeam1() === $teamA;
            $aggA += $aIsTeam1 ? $g->getScore1() : $g->getScore2();
            $aggB += $aIsTeam1 ? $g->getScore2() : $g->getScore1();
            $last = $g;
        }
        if ($aggA !== $aggB) {
            return $aggA > $aggB ? $teamA : $teamB;
        }
        if (null === $last->getPenalties1() || null === $last->getPenalties2() || $last->getPenalties1() === $last->getPenalties2()) {
            return null;
        }

        return $last->getPenalties1() > $last->getPenalties2() ? $last->getTeam1() : $last->getTeam2();
    }

    /** @return list<CompetitionTeam> */
    private function qualifiersFromPreviousStage(Stage $stage): array
    {
        $previous = null;
        foreach ($stage->getCompetition()->getStages() as $candidate) {
            if ($candidate->getSortOrder() < $stage->getSortOrder() && $candidate->getType()->hasTable() && !$candidate->isArchived()) {
                $previous = $candidate;
            }
        }
        if (null === $previous) {
            throw new TournamentException('No previous table stage to take qualifiers from. Use manual seeding.');
        }

        $byId = [];
        $perGroup = [];
        foreach ($previous->getGroups() as $group) {
            foreach ($group->getTeams() as $gt) {
                $byId[$gt->getCompetitionTeam()->getId()] = $gt->getCompetitionTeam();
            }
            $rows = array_values(array_filter($this->standings->rowsForGroup($group), static fn (StandingsRow $r) => $r->qualified));
            $perGroup[] = array_map(static fn (StandingsRow $r) => $byId[$r->team->key], $rows);
        }
        $seeded = 1 === count($perGroup) ? $perGroup[0] : $this->bracket->seedFromGroups($perGroup);
        if (count($seeded) < 2) {
            throw new TournamentException('Less than 2 qualified teams. Set "qualifiers per group" on the previous stage.');
        }

        return $seeded;
    }

    /**
     * @param list<array{0: int, 1: int|null}>|null $pairs
     *
     * @return list<array{0: CompetitionTeam|null, 1: CompetitionTeam|null}>
     */
    private function manualPairs(Stage $stage, ?array $pairs): array
    {
        if (!$pairs) {
            throw new TournamentException('Manual seeding needs "pairs".');
        }
        $count = count($pairs);
        if ($count & ($count - 1)) {
            throw new TournamentException('Number of pairs must be a power of two (use null for a bye).');
        }
        $repo = $this->em->getRepository(CompetitionTeam::class);
        $seen = [];
        $result = [];
        foreach ($pairs as [$a, $b]) {
            $teams = [];
            foreach ([$a, $b] as $id) {
                if (null === $id) {
                    $teams[] = null;
                    continue;
                }
                $team = $repo->find($id);
                if (!$team || $team->getCompetition() !== $stage->getCompetition()) {
                    throw new TournamentException(sprintf('Team %d is not in this competition.', $id));
                }
                if (isset($seen[$id])) {
                    throw new TournamentException(sprintf('Team %d is used twice.', $id));
                }
                $seen[$id] = true;
                $teams[] = $team;
            }
            $result[] = $teams;
        }

        return $result;
    }

    /**
     * @param list<array{0: CompetitionTeam|null, 1: CompetitionTeam|null}> $firstRound
     *
     * @return list<Round>
     */
    private function buildBracket(Stage $stage, array $firstRound): array
    {
        $legs = $stage->getPlayoffLegs();
        $rounds = [];
        $slotsInRound = count($firstRound);
        $number = 1;
        /** @var array<int, CompetitionTeam|null> $carry first-round bye winners by slot */
        $carry = [];

        while ($slotsInRound >= 1) {
            $round = (new Round())->setStage($stage)->setNumber($number)->setName($this->bracket->roundName($slotsInRound));
            $this->em->persist($round);
            $stage->getRounds()->add($round);
            $rounds[] = $round;
            $nextCarry = [];

            for ($slot = 0; $slot < $slotsInRound; ++$slot) {
                if (1 === $number) {
                    [$a, $b] = $firstRound[$slot];
                } else {
                    $a = $carry[$slot * 2] ?? null;
                    $b = $carry[$slot * 2 + 1] ?? null;
                }
                // Bye in the first round: the present team goes straight to the next round
                if (1 === $number && (null === $a || null === $b)) {
                    $nextCarry[$slot] = $a ?? $b;
                    continue;
                }
                $placeholders = 1 === $number ? [null, null] : [
                    $a ? null : sprintf('Победитель пары %d', $slot * 2 + 1),
                    $b ? null : sprintf('Победитель пары %d', $slot * 2 + 2),
                ];
                $this->createTie($round, $slot, $a, $b, $placeholders, $legs);
            }

            // Third-place game lives in the final round, slot 1
            if (1 === $slotsInRound && $stage->hasThirdPlaceGame() && $number > 1) {
                $this->createTie($round, 1, null, null, ['Проигравший 1/2 №1', 'Проигравший 1/2 №2'], $legs);
            }

            $carry = $nextCarry;
            $slotsInRound = intdiv($slotsInRound, 2);
            ++$number;
        }

        return $rounds;
    }

    /** @param array{0: ?string, 1: ?string} $placeholders */
    private function createTie(Round $round, int $slot, ?CompetitionTeam $a, ?CompetitionTeam $b, array $placeholders, int $legs): void
    {
        for ($leg = 1; $leg <= $legs; ++$leg) {
            $first = 1 === $leg;
            $game = (new Game())
                ->setRound($round)
                ->setBracketSlot($slot)
                ->setLeg($leg)
                ->setTeam1($first ? $a : $b)
                ->setTeam2($first ? $b : $a)
                ->setPlaceholders($first ? $placeholders[0] : $placeholders[1], $first ? $placeholders[1] : $placeholders[0]);
            $round->getGames()->add($game);
            $this->em->persist($game);
        }
    }

    private function clearDraft(Stage $stage, bool $replace): void
    {
        $rounds = $stage->getRounds()->toArray();
        if ([] === $rounds) {
            return;
        }
        if (!$replace) {
            throw new TournamentException('Bracket already exists. Pass replaceDraft=true to redraw it.');
        }
        foreach ($rounds as $round) {
            foreach ($round->getGames() as $game) {
                if ($game->hasResult() || $game->isPublished()) {
                    throw new TournamentException('Bracket has published games or results and cannot be redrawn.');
                }
            }
        }
        foreach ($rounds as $round) {
            foreach ($round->getGames() as $game) {
                $this->em->remove($game);
            }
            $this->em->remove($round);
            $stage->getRounds()->removeElement($round);
        }
        $this->em->flush();
    }

    private function roundByNumber(Stage $stage, int $number): ?Round
    {
        foreach ($stage->getRounds() as $round) {
            if ($round->getNumber() === $number) {
                return $round;
            }
        }

        return null;
    }

    /** @return list<Game> */
    private function tieGames(Stage $stage, int $roundNumber, int $slot): array
    {
        $round = $this->roundByNumber($stage, $roundNumber);
        if (!$round) {
            return [];
        }
        $games = array_values(array_filter(
            $round->getGames()->toArray(),
            static fn (Game $g) => $g->getBracketSlot() === $slot && !$g->isArchived(),
        ));
        usort($games, static fn (Game $a, Game $b) => $a->getLeg() <=> $b->getLeg());

        return $games;
    }
}
