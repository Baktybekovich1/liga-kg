<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use ApiPlatform\Symfony\Bundle\Test\Client;
use App\Entity\AuditLog;
use App\Entity\User;
use Symfony\Component\Uid\Uuid;

final class RefereeProtocolTest extends ApiTestCase
{
    use ApiTestTrait;

    protected static ?bool $alwaysBootKernel = false;

    /** @return array{0: User, 1: list<array<string, mixed>>, 2: array<int, list<int>>} admin, games, players by team */
    private function setUpCompetition(Client $client): array
    {
        $root = $this->createUser('root', super: true);
        $this->req($client, 'POST', '/api/leagues', $root, ['json' => ['slug' => 'kemin', 'name' => 'Кемин', 'status' => 'published']]);
        $admin = $this->createUser('admin', leagueSlugs: ['kemin']);
        $c = $this->req($client, 'POST', '/api/competitions', $admin, ['json' => [
            'league' => '/api/leagues/kemin', 'name' => 'Сезон', 'slug' => 's',
            'regulation' => ['yellowCardsThreshold' => 2, 'trackAssists' => true],
        ]])->toArray();
        $stage = $this->req($client, 'POST', '/api/stages', $admin, ['json' => ['competition' => "/api/competitions/{$c['id']}", 'name' => 'Круг', 'type' => 'round_robin', 'roundRobinCycles' => 2]])->toArray();

        $players = [];
        foreach (['A', 'B'] as $n) {
            $team = $this->req($client, 'POST', '/api/teams', $admin, ['json' => ['name' => $n]])->toArray();
            $ct = $this->req($client, 'POST', '/api/competition_teams', $admin, ['json' => ['competition' => "/api/competitions/{$c['id']}", 'team' => "/api/teams/{$team['id']}"]])->toArray();
            for ($i = 1; $i <= 3; ++$i) {
                $p = $this->req($client, 'POST', '/api/players', $admin, ['json' => ['firstName' => "$n$i", 'lastName' => 'Тестов']])->toArray();
                $this->req($client, 'POST', '/api/roster_entries', $admin, ['json' => ['competitionTeam' => "/api/competition_teams/{$ct['id']}", 'player' => "/api/players/{$p['id']}", 'shirtNumber' => $i]]);
                self::assertResponseStatusCodeSame(201);
                $players[$ct['id']][] = $p['id'];
            }
        }
        $this->req($client, 'POST', "/api/stages/{$stage['id']}/generate-schedule", $admin, ['json' => []]);
        $this->req($client, 'POST', "/api/competitions/{$c['id']}/start", $admin, ['json' => []]);
        $games = $this->req($client, 'GET', "/api/games?stage={$stage['id']}&order[id]=asc", $admin)->toArray();
        self::assertCount(2, $games);

        return [$admin, $games, $players];
    }

    public function testRefereeProtocolScoreCardsAndSuspension(): void
    {
        $client = static::createClient();
        [$admin, $games, $players] = $this->setUpCompetition($client);
        $game = $games[0];
        $t1 = $game['team1']['id'];
        $t2 = $game['team2']['id'];

        $link = $this->req($client, 'POST', "/api/games/{$game['id']}/referee-links", $admin, ['json' => ['label' => 'Асан']]);
        self::assertResponseStatusCodeSame(201);
        $token = $link->toArray()['token'];
        $ref = "/api/referee/$token";

        $snap = $this->req($client, 'GET', $ref)->toArray();
        self::assertSame('scheduled', $snap['game']['status']);
        self::assertCount(3, $snap['teams'][0]['players']);

        $this->req($client, 'PUT', "$ref/lineup", null, ['json' => ['side' => 1, 'playerIds' => $players[$t1]]]);
        self::assertResponseIsSuccessful();

        // Goal with assist, sent twice (retry) → counted once
        $goalId = (string) Uuid::v7();
        foreach ([1, 2] as $attempt) {
            $this->req($client, 'POST', "$ref/events", null, ['json' => [
                'id' => $goalId, 'type' => 'goal', 'side' => 1, 'playerId' => $players[$t1][0], 'assistPlayerId' => $players[$t1][1],
            ]]);
            self::assertResponseIsSuccessful();
        }
        $snap = $this->req($client, 'POST', "$ref/events", null, ['json' => ['type' => 'goal', 'side' => 2, 'playerId' => null]])->toArray();
        self::assertSame('live', $snap['game']['status']);
        self::assertSame([1, 1], [$snap['game']['score1'], $snap['game']['score2']]);
        self::assertCount(3, $snap['events']); // goal + assist + goal

        // Undo the unknown-scorer goal
        $last = end($snap['events']);
        $snap = $this->req($client, 'DELETE', "$ref/events/{$last['id']}")->toArray();
        self::assertSame([1, 0], [$snap['game']['score1'], $snap['game']['score2']]);

        // Two yellows → threshold 2 → suspended for the next game
        $carded = $players[$t2][0];
        foreach ([1, 2] as $i) {
            $this->req($client, 'POST', "$ref/events", null, ['json' => ['type' => 'yellow', 'side' => 2, 'playerId' => $carded]]);
            self::assertResponseIsSuccessful();
        }
        // Player of another team is rejected
        $this->req($client, 'POST', "$ref/events", null, ['json' => ['type' => 'red', 'side' => 2, 'playerId' => $players[$t1][2]]]);
        self::assertResponseStatusCodeSame(422);

        $snap = $this->req($client, 'POST', "$ref/close")->toArray();
        self::assertTrue($snap['game']['closed']);
        self::assertSame('finished', $snap['game']['status']);

        // Closed: referee can't edit anymore
        $this->req($client, 'POST', "$ref/events", null, ['json' => ['type' => 'goal', 'side' => 1]]);
        self::assertResponseStatusCodeSame(422);

        // Journal shows the referee label as author
        $log = $this->em()->getRepository(AuditLog::class)->findOneBy(['actorType' => 'referee', 'entityClass' => 'GameEvent']);
        self::assertSame('Асан', $log?->getActorLabel());

        // Next game: suspended player is flagged and cannot be declared
        $next = $games[1];
        $snap2 = $this->req($client, 'GET', "/api/games/{$next['id']}/protocol", $admin)->toArray();
        $side = $snap2['teams'][0]['id'] === $t2 ? 1 : 2;
        $p = array_values(array_filter($snap2['teams'][$side - 1]['players'], static fn ($x) => $x['id'] === $carded))[0];
        self::assertTrue($p['suspended']);
        $this->req($client, 'PUT', "/api/games/{$next['id']}/protocol/lineup", $admin, ['json' => ['side' => $side, 'playerIds' => [$carded]]]);
        self::assertResponseStatusCodeSame(422);

        // Admin closes the second game → suspension served, player available again
        $this->req($client, 'POST', "/api/games/{$next['id']}/protocol/events", $admin, ['json' => ['type' => 'goal', 'side' => 1]]);
        $this->req($client, 'POST', "/api/games/{$next['id']}/protocol/close", $admin, ['json' => []]);
        self::assertResponseIsSuccessful();
        $snap2 = $this->req($client, 'GET', "/api/games/{$next['id']}/protocol", $admin)->toArray();
        $p = array_values(array_filter($snap2['teams'][$side - 1]['players'], static fn ($x) => $x['id'] === $carded))[0];
        self::assertFalse($p['suspended']);

        // Editing a closed protocol needs a reason
        $this->req($client, 'POST', "/api/games/{$next['id']}/protocol/events", $admin, ['json' => ['type' => 'goal', 'side' => 2]]);
        self::assertResponseStatusCodeSame(422);
        $this->req($client, 'POST', "/api/games/{$next['id']}/protocol/events", $admin, ['json' => ['type' => 'goal', 'side' => 2], 'headers' => ['X-Audit-Reason' => 'fix']]);
        self::assertResponseIsSuccessful();
    }

    public function testInvalidTokenAndForeignAdmin(): void
    {
        $client = static::createClient();
        [, $games] = $this->setUpCompetition($client);
        $this->req($client, 'GET', '/api/referee/'.str_repeat('x', 32));
        self::assertResponseStatusCodeSame(404);

        $stranger = $this->createUser('stranger');
        $this->req($client, 'POST', "/api/games/{$games[0]['id']}/referee-links", $stranger, ['json' => []]);
        self::assertResponseStatusCodeSame(403);
    }
}
