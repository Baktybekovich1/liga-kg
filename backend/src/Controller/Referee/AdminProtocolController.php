<?php

namespace App\Controller\Referee;

use App\Entity\Game;
use App\Entity\User;
use App\Enum\ScoreSource;
use App\Security\Voter\LeagueAccessVoter;
use App\Service\Match\ProtocolService;
use App\Service\Match\RefereeLinkService;
use App\Service\Tournament\TournamentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin side of the protocol: referee links, and the same protocol actions when the referee couldn't
 * (or made a mistake). After closing, a reason is required (X-Audit-Reason).
 */
#[Route('/api/games/{id}', requirements: ['id' => '\d+'])]
#[IsGranted('ROLE_LEAGUE_ADMIN')]
final class AdminProtocolController extends AbstractController
{
    public function __construct(
        private readonly ProtocolService $protocol,
        private readonly RefereeLinkService $links,
    ) {
    }

    #[Route('/referee-links', methods: ['POST'])]
    public function createLink(Game $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $game);
        $label = $request->getContent() ? ($request->toArray()['label'] ?? null) : null;
        [$link, $token] = $this->links->create($game, $user, $label);

        return $this->json(['token' => $token, 'validUntil' => $link->getValidUntil()->format(\DATE_ATOM)], Response::HTTP_CREATED);
    }

    #[Route('/protocol', methods: ['GET'])]
    public function show(Game $game): JsonResponse
    {
        return $this->handle($game, fn () => null);
    }

    #[Route('/protocol/lineup', methods: ['PUT'])]
    public function lineup(Game $game, Request $request): JsonResponse
    {
        $d = $request->toArray();

        return $this->handle($game, fn () => $this->protocol->setLineup($game, (int) ($d['side'] ?? 0), array_map('intval', $d['playerIds'] ?? [])));
    }

    #[Route('/protocol/events', methods: ['POST'])]
    public function addEvent(Game $game, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $d = $request->toArray();

        return $this->handle($game, fn () => $this->protocol->addEvent($game, $d, ScoreSource::Admin, $user, null));
    }

    #[Route('/protocol/events/{eventId}', methods: ['DELETE'])]
    public function removeEvent(Game $game, string $eventId): JsonResponse
    {
        return $this->handle($game, fn () => $this->protocol->removeEvent($game, $eventId, ScoreSource::Admin));
    }

    #[Route('/protocol/close', methods: ['POST'])]
    public function close(Game $game): JsonResponse
    {
        return $this->handle($game, fn () => $this->protocol->close($game, ScoreSource::Admin));
    }

    private function handle(Game $game, callable $action): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $game);
        try {
            $action();
        } catch (TournamentException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json($this->protocol->snapshot($game));
    }
}
