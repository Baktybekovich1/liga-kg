<?php

namespace App\Controller;

use App\Entity\League;
use App\Entity\Player;
use App\Enum\CompetitionStatus;
use App\Security\Voter\GlobalEntityVoter;
use App\Service\Player\PlayerMergeService;
use App\Service\Player\PlayerProfileService;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class PlayerController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PlayerProfileService $profiles,
        private readonly PlayerMergeService $merge,
    ) {
    }

    #[Route('/api/players/{id}/profile', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function profile(int $id): JsonResponse
    {
        // Merged duplicates are archived: look them up with the soft-delete filter off, then follow to the main card
        $filters = $this->em->getFilters();
        $filters->disable('archived');
        try {
            $player = $this->em->getRepository(Player::class)->findOneBy(['id' => $id]);
        } finally {
            $filters->enable('archived');
        }
        while ($player?->getMergedInto()) {
            $player = $player->getMergedInto();
        }
        $profile = $player ? $this->profiles->profile($player) : null;

        return $profile ? $this->json($profile) : $this->json(['detail' => 'Not found'], Response::HTTP_NOT_FOUND);
    }

    /**
     * League search: a player is found in a league only if he has ever played in it.
     */
    #[Route('/api/leagues/{slug}/players', methods: ['GET'])]
    public function leagueSearch(string $slug, Request $request): JsonResponse
    {
        $league = $this->em->getRepository(League::class)->findOneBy(['slug' => $slug]);
        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        if (!$league || !$league->isPublished() || mb_strlen($q) < 2) {
            return $this->json([]);
        }
        $rows = $this->em->createQueryBuilder()
            ->select('DISTINCT p')
            ->from(Player::class, 'p')
            ->join(\App\Entity\RosterEntry::class, 'r', 'WITH', 'r.player = p')
            ->join('r.competition', 'c')
            ->where('c.league = :league AND c.status <> :draft AND p.profileHiddenAt IS NULL AND p.anonymizedAt IS NULL')
            ->andWhere('LOWER(p.lastName) LIKE :q OR LOWER(p.firstName) LIKE :q')
            ->setParameter('league', $league)
            ->setParameter('draft', CompetitionStatus::Draft)
            ->setParameter('q', $q.'%')
            ->setMaxResults(20)
            ->getQuery()->getResult();

        return $this->json(array_map(static fn (Player $p) => ['id' => $p->getId(), 'name' => $p->getDisplayName(), 'photoUrl' => $p->getPublicPhotoUrl()], $rows));
    }

    // "Is this him?" hints while creating a player by hand
    #[Route('/api/players/similar', methods: ['GET'])]
    #[IsGranted('ROLE_LEAGUE_ADMIN')]
    public function similar(Request $request): JsonResponse
    {
        $first = (string) $request->query->get('firstName', '');
        if ('' === trim($first)) {
            return $this->json([]);
        }

        return $this->json(array_map(static fn (Player $p) => [
            'id' => $p->getId(),
            'name' => trim($p->getLastName().' '.$p->getFirstName()),
            'birthDate' => $p->getBirthDate()?->format('Y-m-d'),
        ], $this->merge->similar($first, $request->query->get('lastName'))));
    }

    #[Route('/api/players/{id}/merge', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function mergeInto(Player $player, Request $request): JsonResponse
    {
        $target = $this->em->find(Player::class, (int) ($request->toArray()['intoId'] ?? 0));
        if (!$target) {
            return $this->json(['detail' => 'Основная карточка не найдена.'], Response::HTTP_NOT_FOUND);
        }
        try {
            $this->merge->merge($player, $target);
        } catch (TournamentException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(['mergedInto' => $target->getId()]);
    }

    // Player asked to remove his data: profile hidden, statistics stay; reversible
    #[Route('/api/players/{id}/hide', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function hide(Player $player): JsonResponse
    {
        $this->denyAccessUnlessGranted(GlobalEntityVoter::PLAYER_EDIT, $player);
        $player->hideProfile();
        $this->em->flush();

        return $this->json(['hidden' => true]);
    }

    #[Route('/api/players/{id}/restore', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function restore(Player $player): JsonResponse
    {
        $this->denyAccessUnlessGranted(GlobalEntityVoter::PLAYER_EDIT, $player);
        $player->restoreProfile();
        $this->em->flush();

        return $this->json(['hidden' => false]);
    }

    // Legal erasure: names wiped irreversibly, the anonymous record keeps match statistics
    #[Route('/api/players/{id}/anonymize', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_SUPER_ADMIN')]
    public function anonymize(Player $player): JsonResponse
    {
        $player->anonymize();
        $this->em->flush();

        return $this->json(['anonymized' => true]);
    }
}
