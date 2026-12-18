<?php

namespace App\Controller;

use App\Entity\League;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * League admins are created by the super admin (login + password handed over personally, no e-mail invites).
 */
#[Route('/api/admin-users')]
#[IsGranted('ROLE_SUPER_ADMIN')]
final class AdminUserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $users = $this->em->getRepository(User::class)->findBy([], ['username' => 'ASC']);

        return $this->json(array_map($this->view(...), $users));
    }

    #[Route('', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $d = $request->toArray();
        $username = mb_strtolower(trim((string) ($d['username'] ?? '')));
        if (!preg_match('/^[a-z0-9._-]{3,64}$/', $username) || mb_strlen((string) ($d['password'] ?? '')) < 6) {
            return $this->json(['detail' => 'Логин: 3–64 латинских символа; пароль: от 6 символов.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($this->em->getRepository(User::class)->findOneBy(['username' => $username])) {
            return $this->json(['detail' => 'Такой логин уже есть.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user = (new User())->setUsername($username)->setDisplayName($d['displayName'] ?? null)
            ->setRoles([($d['superAdmin'] ?? false) ? User::ROLE_SUPER_ADMIN : User::ROLE_LEAGUE_ADMIN]);
        $user->setPassword($this->hasher->hashPassword($user, (string) $d['password']));
        $this->applyLeagues($user, $d['leagues'] ?? []);
        $this->em->persist($user);
        $this->em->flush();

        return $this->json($this->view($user), Response::HTTP_CREATED);
    }

    #[Route('/{id}', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function update(User $user, Request $request): JsonResponse
    {
        $d = $request->toArray();
        if (array_key_exists('displayName', $d)) {
            $user->setDisplayName($d['displayName']);
        }
        if (!empty($d['password'])) {
            if (mb_strlen($d['password']) < 6) {
                return $this->json(['detail' => 'Пароль: от 6 символов.'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
            $user->setPassword($this->hasher->hashPassword($user, $d['password']));
        }
        if (isset($d['leagues'])) {
            $this->applyLeagues($user, $d['leagues']);
        }
        if (isset($d['active'])) {
            $d['active'] ? $user->restore() : $user->archive();
        }
        $this->em->flush();

        return $this->json($this->view($user));
    }

    /** @param list<string> $slugs */
    private function applyLeagues(User $user, array $slugs): void
    {
        foreach ($user->getLeagues()->toArray() as $league) {
            $user->removeLeague($league);
        }
        foreach ($slugs as $slug) {
            $league = $this->em->getRepository(League::class)->findOneBy(['slug' => $slug]);
            if ($league) {
                $user->addLeague($league);
            }
        }
    }

    /** @return array<string, mixed> */
    private function view(User $u): array
    {
        return [
            'id' => $u->getId(),
            'username' => $u->getUsername(),
            'displayName' => $u->getDisplayName(),
            'superAdmin' => $u->isSuperAdmin(),
            'active' => !$u->isArchived(),
            'leagues' => $u->getLeagues()->map(static fn (League $l) => $l->getSlug())->getValues(),
        ];
    }
}
