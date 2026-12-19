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

    public function testOfflineBatchIsAppliedInOrderAndIdempotent(): void
    {
        $client = static::createClient();
        [$admin, $games, $players] = $this->setUpCompetition($client);
        $game = $games[0];
        $t1 = $game['team1']['id'];
        $token = $this->req($client, 'POST', "/api/games/{$game['id']}/referee-links", $admin, ['json' => []])->toArray()['token'];

        $g1 = (string) Uuid::v7();
        $g2 = (string) Uuid::v7();
        $ops = [
            ['op' => 'lineup', 'side' => 1, 'playerIds' => $players[$t1]],
            ['op' => 'start'],
            ['op' => 'add', 'event' => ['id' => $g1, 'type' => 'goal', 'side' => 1, 'playerId' => $players[$t1][0]]],
            ['op' => 'add', 'event' => ['id' => $g2, 'type' => 'goal', 'side' => 2]],
            ['op' => 'remove', 'id' => $g2],
            ['op' => 'remove', 'id' => (string) Uuid::v7()], // unknown: ignored
        ];
        $snap = $this->req($client, 'POST', "/api/referee/$token/sync", null, ['json' => ['ops' => $ops]])->toArray();
        self::assertSame([1, 0], [$snap['game']['score1'], $snap['game']['score2']]);

        // Network flapped: the same batch is resent → nothing doubles
        $snap = $this->req($client, 'POST', "/api/referee/$token/sync", null, ['json' => ['ops' => $ops]])->toArray();
        self::assertSame([1, 0], [$snap['game']['score1'], $snap['game']['score2']]);
        self::assertCount(1, $snap['events']);

        $snap = $this->req($client, 'POST', "/api/referee/$token/sync", null, ['json' => ['ops' => [['op' => 'close'], ['op' => 'close']]]])->toArray();
        self::assertTrue($snap['game']['closed']);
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

    public function testProfileLeadersFinishMergeAndAdmins(): void
    {
        $client = static::createClient();
        [$admin, $games, $players] = $this->setUpCompetition($client);
        $game = $games[0];
        $t1 = $game['team1']['id'];
        $scorer = $players[$t1][0];

        // Admin enters the protocol directly (no referee)
        $base = "/api/games/{$game['id']}/protocol";
        $this->req($client, 'PUT', "$base/lineup", $admin, ['json' => ['side' => 1, 'playerIds' => $players[$t1]]]);
        foreach ([1, 2] as $_) {
            $this->req($client, 'POST', "$base/events", $admin, ['json' => ['type' => 'goal', 'side' => 1, 'playerId' => $scorer, 'assistPlayerId' => $players[$t1][1]]]);
        }
        $this->req($client, 'POST', "$base/close", $admin, ['json' => []]);
        self::assertResponseIsSuccessful();
        $this->req($client, 'POST', "/api/rounds/{$game['round']['id']}/publish", $admin, ['json' => []]);

        $competitionId = $this->em()->getConnection()->fetchOne('SELECT competition_id FROM competition_team WHERE id = ?', [$t1]);
        $leaders = $this->req($client, 'GET', "/api/competitions/$competitionId/leaders")->toArray();
        self::assertSame(['playerId' => $scorer, 'count' => 2], ['playerId' => $leaders['goals'][0]['playerId'], 'count' => $leaders['goals'][0]['count']]);
        self::assertSame(2, $leaders['assists'][0]['count']);

        // Auto result card generated once the round is published
        $news = $this->req($client, 'GET', '/api/news_posts?league.slug=kemin')->toArray();
        self::assertCount(1, $news);
        self::assertSame('result', $news[0]['kind']);
        self::assertStringContainsString('2:0', $news[0]['title']);
        self::assertStringContainsString('(2)', $news[0]['body']);

        // Admin hides it: gone for the public, still there for admins
        $this->req($client, 'PATCH', "/api/news_posts/{$news[0]['id']}", $admin, ['json' => ['hidden' => true]]);
        self::assertCount(0, $this->req($client, 'GET', '/api/news_posts?league.slug=kemin')->toArray());
        self::assertCount(1, $this->req($client, 'GET', '/api/news_posts?league.slug=kemin', $admin)->toArray());

        $profile = $this->req($client, 'GET', "/api/players/$scorer/profile")->toArray();
        self::assertSame(2, $profile['competitions'][0]['goals']);
        self::assertSame(1, $profile['competitions'][0]['games']);

        // Raw player cards are admin-only
        $this->req($client, 'GET', "/api/players/$scorer");
        self::assertResponseStatusCodeSame(401);

        // Finish → top scorer suggested
        $this->req($client, 'POST', "/api/competitions/$competitionId/finish", $admin, ['json' => []]);
        self::assertResponseIsSuccessful();
        $awards = $this->req($client, 'GET', "/api/awards?competition=$competitionId", $admin)->toArray();
        $top = array_values(array_filter($awards, static fn ($a) => 'top_scorer' === $a['kind']))[0];
        self::assertTrue($top['suggested']);
        self::assertSame($scorer, $top['player']['id']);

        // Hidden profile disappears publicly
        $this->req($client, 'POST', "/api/players/$scorer/hide", $admin, ['json' => []]);
        $this->req($client, 'GET', "/api/players/$scorer/profile");
        self::assertResponseStatusCodeSame(404);
        $this->req($client, 'POST', "/api/players/$scorer/restore", $admin, ['json' => []]);

        // Super admin merges a duplicate card into the scorer
        $root = $this->em()->getRepository(User::class)->findOneBy(['username' => 'root']);
        $dup = $this->req($client, 'POST', '/api/players', $admin, ['json' => ['firstName' => 'A1', 'lastName' => 'Тестов']])->toArray();
        $this->req($client, 'POST', "/api/players/{$dup['id']}/merge", $admin, ['json' => ['intoId' => $scorer]]);
        self::assertResponseStatusCodeSame(403);
        $this->req($client, 'POST', "/api/players/{$dup['id']}/merge", $root, ['json' => ['intoId' => $scorer]]);
        self::assertResponseIsSuccessful();
        self::assertSame($scorer, $this->req($client, 'GET', "/api/players/{$dup['id']}/profile")->toArray()['id']);

        // Super admin creates a league admin
        $created = $this->req($client, 'POST', '/api/admin-users', $root, ['json' => ['username' => 'naryn', 'password' => 'secret1', 'leagues' => ['kemin']]]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['kemin'], $created->toArray()['leagues']);
        $this->req($client, 'GET', '/api/admin-users', $admin);
        self::assertResponseStatusCodeSame(403);
    }
}
