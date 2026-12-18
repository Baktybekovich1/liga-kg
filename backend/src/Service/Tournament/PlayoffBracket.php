<?php

namespace App\Service\Tournament;

/**
 * Pure bracket maths: classic seeding, byes and round naming.
 */
final class PlayoffBracket
{
    /**
     * Bracket position order for a power-of-two size so that seeds 1 and 2 can only meet in the final:
     * 2 → [1,2], 4 → [1,4,2,3], 8 → [1,8,4,5,2,7,3,6].
     *
     * @return list<int>
     */
    public function seedOrder(int $size): array
    {
        if ($size < 2 || ($size & ($size - 1)) !== 0) {
            throw new \InvalidArgumentException('Bracket size must be a power of two >= 2.');
        }
        $order = [1, 2];
        while (count($order) < $size) {
            $sum = count($order) * 2 + 1;
            $next = [];
            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $sum - $seed;
            }
            $order = $next;
        }

        return $order;
    }

    public function bracketSize(int $teams): int
    {
        if ($teams < 2) {
            throw new \InvalidArgumentException('Playoff needs at least 2 teams.');
        }

        return 2 ** (int) ceil(log($teams, 2));
    }

    /**
     * First-round pairs for seeded teams. Missing seeds are byes (null): the opponent advances directly.
     *
     * @template T
     *
     * @param list<T> $seeded teams, best seed first
     *
     * @return list<array{0: T|null, 1: T|null}>
     */
    public function firstRoundPairs(array $seeded): array
    {
        $size = $this->bracketSize(count($seeded));
        $order = $this->seedOrder($size);
        $pairs = [];
        for ($i = 0; $i < $size; $i += 2) {
            $pairs[] = [$seeded[$order[$i] - 1] ?? null, $seeded[$order[$i + 1] - 1] ?? null];
        }

        return $pairs;
    }

    /**
     * Orders qualifiers of several groups for classic seeding: all group winners (A1, B1, ...),
     * then all runners-up (A2, B2, ...), and so on. Combined with seedOrder() this yields A1–B2, B1–A2
     * (4 groups: A1–D2, B1–C2, C1–B2, D1–A2) and keeps teams of one group apart in the first round.
     *
     * @template T
     *
     * @param list<list<T>> $groups each group's qualifiers in table order
     *
     * @return list<T>
     */
    public function seedFromGroups(array $groups): array
    {
        $seeded = [];
        $maxPlaces = max(array_map('count', $groups) ?: [0]);
        for ($place = 0; $place < $maxPlaces; ++$place) {
            $tier = [];
            foreach ($groups as $group) {
                if (isset($group[$place])) {
                    $tier[] = $group[$place];
                }
            }
            array_push($seeded, ...$tier);
        }

        return $seeded;
    }

    /**
     * Russian round labels by number of games in the round: 1 → "Финал", 2 → "1/2 финала", 4 → "1/4 финала".
     */
    public function roundName(int $gamesInRound): string
    {
        return 1 === $gamesInRound ? 'Финал' : sprintf('1/%d финала', $gamesInRound);
    }
}
