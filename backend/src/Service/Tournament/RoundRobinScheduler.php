<?php

namespace App\Service\Tournament;

/**
 * Pure round-robin pairing generator (circle method).
 * Works on opaque keys so it can be unit-tested without Doctrine.
 */
final class RoundRobinScheduler
{
    /**
     * @template T
     *
     * @param list<T> $teams  teams in seed order
     * @param int     $cycles how many times every pair meets (1 = single round robin)
     *
     * @return list<list<array{0: T, 1: T}>> rounds → pairs; byes are skipped
     */
    public function generate(array $teams, int $cycles = 1): array
    {
        $teams = array_values($teams);
        $count = count($teams);
        if ($count < 2) {
            return [];
        }

        // Odd number of teams: add a dummy "bye" slot
        $slots = $teams;
        if (1 === $count % 2) {
            $slots[] = null;
        }
        $n = count($slots);
        $roundsPerCycle = $n - 1;

        $base = [];
        $rotation = $slots;
        for ($r = 0; $r < $roundsPerCycle; ++$r) {
            $pairs = [];
            for ($i = 0; $i < intdiv($n, 2); ++$i) {
                $a = $rotation[$i];
                $b = $rotation[$n - 1 - $i];
                if (null === $a || null === $b) {
                    continue;
                }
                // Alternate display order of the fixed team so it isn't always "first"
                $pairs[] = (0 === $i && 1 === $r % 2) ? [$b, $a] : [$a, $b];
            }
            $base[] = $pairs;

            // Keep the first slot fixed, rotate the rest clockwise
            $fixed = array_shift($rotation);
            $last = array_pop($rotation);
            array_unshift($rotation, $last);
            array_unshift($rotation, $fixed);
        }

        $rounds = [];
        for ($c = 0; $c < $cycles; ++$c) {
            foreach ($base as $pairs) {
                // Even cycles mirror the pair order (there is no home/away, only display order)
                $rounds[] = 0 === $c % 2 ? $pairs : array_map(static fn (array $p) => [$p[1], $p[0]], $pairs);
            }
        }

        return $rounds;
    }
}
