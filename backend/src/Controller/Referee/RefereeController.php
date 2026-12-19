<?php

namespace App\Controller\Referee;

use App\Audit\AuditContext;
use App\Entity\Game;
use App\Enum\ScoreSource;
use App\Service\Match\ProtocolService;
use App\Service\Match\RefereeLinkService;
use App\Service\Tournament\TournamentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Referee app API. Authentication is the one-time token in the URL; it gives access to exactly one game.
 * Every change is journaled with the link's label as the author.
 */
#[Route('/api/referee/{token}', requirements: ['token' => '[A-Za-z0-9_-]{20,64}'])]
final class RefereeController extends AbstractController
{
    public function __construct(
        private readonly RefereeLinkService $links,
        private readonly ProtocolService $protocol,
        private readonly AuditContext $audit,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function show(string $token): JsonResponse
    {
        return $this->handle($token, fn (Game $g) => null);
    }

    #[Route('/start', methods: ['POST'])]
    public function start(string $token): JsonResponse
    {
        return $this->handle($token, fn (Game $g) => $this->protocol->start($g));
    }

    #[Route('/lineup', methods: ['PUT'])]
    public function lineup(string $token, Request $request): JsonResponse
    {
        $data = $request->toArray();

        return $this->handle($token, fn (Game $g) => $this->protocol->setLineup($g, (int) ($data['side'] ?? 0), array_map('intval', $data['playerIds'] ?? [])));
    }

    #[Route('/events', methods: ['POST'])]
    public function addEvent(string $token, Request $request): JsonResponse
    {
        $data = $request->toArray();

        return $this->handle($token, fn (Game $g, $link) => $this->protocol->addEvent($g, $data, ScoreSource::Referee, null, $link));
    }

    #[Route('/events/{id}', methods: ['DELETE'])]
    public function removeEvent(string $token, string $id): JsonResponse
    {
        return $this->handle($token, fn (Game $g) => $this->protocol->removeEvent($g, $id, ScoreSource::Referee));
    }

    #[Route('/penalties', methods: ['PUT'])]
    public function penalties(string $token, Request $request): JsonResponse
    {
        $d = $request->toArray();

        return $this->handle($token, fn (Game $g) => $this->protocol->setPenalties($g, $d['penalties1'] ?? null, $d['penalties2'] ?? null, ScoreSource::Referee));
    }

    #[Route('/close', methods: ['POST'])]
    public function close(string $token): JsonResponse
    {
        return $this->handle($token, fn (Game $g) => $this->protocol->close($g, ScoreSource::Referee));
    }

    /**
     * Offline mode: the referee app queues operations locally (IndexedDB) and sends them in one batch
     * when the network is back. Applied in order; adds are idempotent by client UUID, removes by id.
     * Body: {ops: [{op: "lineup"|"start"|"add"|"remove"|"penalties"|"close", ...}]}.
     */
    #[Route('/sync', methods: ['POST'])]
    public function sync(string $token, Request $request): JsonResponse
    {
        $ops = $request->toArray()['ops'] ?? [];

        return $this->handle($token, function (Game $g, $link) use ($ops): void {
            foreach ($ops as $op) {
                try {
                    match ($op['op'] ?? null) {
                        'lineup' => $this->protocol->setLineup($g, (int) $op['side'], array_map('intval', $op['playerIds'] ?? [])),
                        'start' => $this->protocol->start($g),
                        'add' => $this->protocol->addEvent($g, $op['event'] ?? [], ScoreSource::Referee, null, $link),
                        'remove' => $this->protocol->removeEvent($g, (string) $op['id'], ScoreSource::Referee),
                        'penalties' => $this->protocol->setPenalties($g, $op['penalties1'] ?? null, $op['penalties2'] ?? null, ScoreSource::Referee),
                        'close' => $g->getClosedAt() ? null : $this->protocol->close($g, ScoreSource::Referee),
                        default => throw new TournamentException('Unknown operation.'),
                    };
                } catch (TournamentException $e) {
                    // A stale op must not block the rest of the queue (e.g. undo of an event that never arrived)
                    if ('remove' !== ($op['op'] ?? null)) {
                        throw $e;
                    }
                }
            }
        });
    }

    private function handle(string $token, callable $action): JsonResponse
    {
        $link = $this->links->resolve($token);
        if (!$link) {
            return $this->json(['detail' => 'Ссылка недействительна или устарела.'], Response::HTTP_NOT_FOUND);
        }
        $this->audit->actAsReferee($link);
        $game = $link->getGame();
        try {
            $action($game, $link);
        } catch (TournamentException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json($this->protocol->snapshot($game) + ['referee' => $link->getLabel(), 'validUntil' => $link->getValidUntil()->format(\DATE_ATOM)]);
    }
}
