<?php

namespace App\Controller;

use App\Entity\League;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Current admin for the Next.js admin shell (token lives in an httpOnly cookie, JS can't read it).
 */
final class MeController extends AbstractController
{
    #[Route('/api/auth/me', name: 'auth_me', methods: ['GET'])]
    #[IsGranted('ROLE_LEAGUE_ADMIN')]
    public function __invoke(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json([
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'displayName' => $user->getDisplayName(),
            'superAdmin' => $user->isSuperAdmin(),
            'leagues' => $user->getLeagues()->map(static fn (League $l) => [
                'id' => $l->getId(),
                'slug' => $l->getSlug(),
                'name' => $l->getName(),
            ])->getValues(),
        ]);
    }
}
