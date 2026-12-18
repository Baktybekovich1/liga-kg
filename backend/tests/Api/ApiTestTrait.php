<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Entity\League;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

trait ApiTestTrait
{
    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    /** @param list<string> $leagueSlugs */
    protected function createUser(string $username, bool $super = false, array $leagueSlugs = []): User
    {
        $em = $this->em();
        $user = (new User())->setUsername($username)->setRoles([$super ? User::ROLE_SUPER_ADMIN : User::ROLE_LEAGUE_ADMIN]);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, 'secret'));
        foreach ($leagueSlugs as $slug) {
            $user->addLeague($em->getRepository(League::class)->findOneBy(['slug' => $slug]));
        }
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /** @param array<string, mixed> $options */
    protected function req(Client $client, string $method, string $url, ?User $as = null, array $options = []): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $headers = $options['headers'] ?? [];
        $headers['Accept'] ??= 'application/json';
        if ('PATCH' === $method) {
            $headers['Content-Type'] = 'application/merge-patch+json';
        } elseif (isset($options['json'])) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($as) {
            $token = static::getContainer()->get(JWTTokenManagerInterface::class)->create($as);
            $headers['Authorization'] = 'Bearer '.$token;
        }
        $options['headers'] = $headers;

        return $client->request($method, $url, $options);
    }
}
