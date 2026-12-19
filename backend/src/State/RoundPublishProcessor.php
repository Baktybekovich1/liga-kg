<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Round;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Publishes a draft round together with its games.
 *
 * @implements ProcessorInterface<Round, Round>
 */
final readonly class RoundPublishProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private \App\Service\NewsGenerator $news,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Round
    {
        \assert($data instanceof Round);
        $data->setPublished(true);
        foreach ($data->getGames() as $game) {
            $game->setPublished(true);
            $this->news->forGame($game);
        }
        $this->em->flush();

        return $data;
    }
}
