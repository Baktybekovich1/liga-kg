<?php

namespace App\Service;

use App\Entity\Competition;
use App\Entity\Game;
use App\Entity\GameEvent;
use App\Entity\NewsPost;
use App\Enum\GameEventType;
use App\Enum\GameStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Auto cards from events: game result with scorers, competition champion.
 * A card the admin edited is never overwritten; a hidden one stays hidden.
 */
final readonly class NewsGenerator
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function forGame(Game $game): void
    {
        if (GameStatus::Finished !== $game->getStatus() || !$game->isPublished() || !$game->hasResult()) {
            return;
        }
        $post = $this->em->getRepository(NewsPost::class)->findOneBy(['kind' => NewsPost::KIND_RESULT, 'game' => $game]);
        if ($post?->isEditedByAdmin()) {
            return;
        }
        $post ??= (new NewsPost())->setKind(NewsPost::KIND_RESULT)->setLeague($game->getLeague())->setGame($game)->setCompetition($game->getCompetition());

        $title = sprintf('%s %d:%d %s', $game->getTeam1()->getName(), $game->getScore1(), $game->getScore2(), $game->getTeam2()->getName());
        if (null !== $game->getPenalties1() && null !== $game->getPenalties2()) {
            $title .= sprintf(' (пен. %d:%d)', $game->getPenalties1(), $game->getPenalties2());
        }
        $scorers = [1 => [], 2 => []];
        foreach ($this->em->getRepository(GameEvent::class)->findBy(['game' => $game, 'type' => GameEventType::Goal], ['id' => 'ASC']) as $goal) {
            if ($goal->getPlayer()) {
                $scorers[$game->sideOf($goal->getCompetitionTeam()) ?? 1][] = $goal->getPlayer()->getDisplayName();
            }
        }
        $lines = [$game->getCompetition()->getName().', '.($game->getRound()->getName() ?? 'тур '.$game->getRound()->getNumber())];
        foreach ([1, 2] as $side) {
            if ($scorers[$side]) {
                $lines[] = $game->getTeam($side)->getName().': '.implode(', ', $this->countNames($scorers[$side]));
            }
        }
        $post->fill($title, implode("\n", $lines));
        $this->em->persist($post);
    }

    public function champion(Competition $competition, string $teamName): void
    {
        $post = $this->em->getRepository(NewsPost::class)->findOneBy(['kind' => NewsPost::KIND_CHAMPION, 'competition' => $competition]);
        if ($post?->isEditedByAdmin()) {
            return;
        }
        $post ??= (new NewsPost())->setKind(NewsPost::KIND_CHAMPION)->setLeague($competition->getLeague())->setCompetition($competition);
        $post->fill(sprintf('%s — чемпион турнира «%s»!', $teamName, $competition->getName()), 'Поздравляем команду и болельщиков!');
        $this->em->persist($post);
    }

    /**
     * @param list<string> $names
     *
     * @return list<string> "Асанов (2)"
     */
    private function countNames(array $names): array
    {
        $out = [];
        foreach (array_count_values($names) as $name => $n) {
            $out[] = $n > 1 ? sprintf('%s (%d)', $name, $n) : $name;
        }

        return $out;
    }
}
