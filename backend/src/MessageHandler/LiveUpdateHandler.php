<?php

namespace App\MessageHandler;

use App\Entity\Game;
use App\Message\LiveUpdate;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Publishes a small public payload to Mercure. Clients re-fetch the details they need
 * (the table is recalculated from the API), so the payload stays tiny and contains nothing private.
 */
#[AsMessageHandler]
final readonly class LiveUpdateHandler
{
    public function __construct(
        private HubInterface $hub,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(LiveUpdate $message): void
    {
        $game = $this->em->find(Game::class, $message->gameId);
        if (!$game || !$game->isPublished()) {
            return;
        }
        $payload = json_encode([
            'gameId' => $game->getId(),
            'status' => $game->getStatus()->value,
            'score1' => $game->getScore1(),
            'score2' => $game->getScore2(),
        ], \JSON_THROW_ON_ERROR);

        try {
            $this->hub->publish(new Update(
                [sprintf('/games/%d', $game->getId()), sprintf('/competitions/%d', $message->competitionId)],
                $payload,
            ));
        } catch (\Throwable $e) {
            // Live push is best effort: the page still shows fresh data on reload
            $this->logger->warning('Mercure publish failed: '.$e->getMessage());
        }
    }
}
