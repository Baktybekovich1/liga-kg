<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\AuditLog;
use App\Entity\CompetitionTemplate;
use App\Entity\User;

/**
 * End-to-end flow of the tournaments module through the HTTP API.
 */
final class TournamentFlowTest extends ApiTestCase
{
    use ApiTestTrait;

    protected static ?bool $alwaysBootKernel = false;

    private function bootLeague(\ApiPlatform\Symfony\Bundle\Test\Client $client): array
    {
        $root = $this->createUser('root', super: true);
        $this->req($client, 'POST', '/api/leagues', $root, ['json' => ['slug' => 'kemin', 'name' => 'Кемин-лига', 'status' => 'published']]);
        self::assertResponseStatusCodeSame(201);
        $admin = $this->createUser('kemin-admin', leagueSlugs: ['kemin']);

        return [$root, $admin];
    }

    /** @return list<int> competition team ids */
    private function addTeams(\ApiPlatform\Symfony\Bundle\Test\Client $client, User $admin, int $competitionId, int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; ++$i) {
            $team = $this->req($client, 'POST', '/api/teams', $admin, ['json' => ['name' => "Команда $i", 'kitColor' => '#ff0000']])->toArray();
            $ct = $this->req($client, 'POST', '/api/competition_teams', $admin, ['json' => [
                'competition' => "/api/competitions/$competitionId",
                'team' => "/api/teams/{$team['id']}",
            ]]);
            self::assertResponseStatusCodeSame(201, $ct->getContent(false));
            $ids[] = $ct->toArray()['id'];
        }

        return $ids;
    }

    public function testRoundRobinWithTop4PlayoffFlow(): void
    {
        $client = static::createClient();
        [, $admin] = $this->bootLeague($client);

        $template = $this->em()->getRepository(CompetitionTemplate::class)->findOneBy(['name' => 'Круг + плей-офф топ-4']);
        self::assertNotNull($template, 'built-in template seeded by migration');

        // Create based on template
        $competition = $this->req($client, 'POST', '/api/competitions/from-source', $admin, ['json' => [
            'league' => 'kemin', 'templateId' => $template->getId(), 'name' => 'Сезон 2026', 'slug' => 'season-2026', 'seasonLabel' => '2026',
        ]]);
        self::assertResponseStatusCodeSame(201, $competition->getContent(false));
        $competition = $competition->toArray();
        self::assertSame('draft', $competition['status']);
        self::assertSame(3, $competition['regulation']['pointsWin']);
        self::assertCount(2, $competition['stages']);
        [$rrStage, $poStage] = $competition['stages'];
        $cid = $competition['id'];

        // Draft is invisible to the public
        $this->req($client, 'GET', "/api/competitions/$cid");
        self::assertResponseStatusCodeSame(404);

        // Regulation is editable while draft
        $this->req($client, 'PATCH', "/api/competitions/$cid", $admin, ['json' => ['regulation' => ['pointsWin' => 2]]]);
        self::assertResponseIsSuccessful();

        $teams = $this->addTeams($client, $admin, $cid, 5);

        // Generate draft schedule: 5 teams → 5 rounds, 2 games each (one team rests)
        $this->req($client, 'POST', "/api/stages/{$rrStage['id']}/generate-schedule", $admin, ['json' => ['firstRoundDate' => '2026-03-01']]);
        self::assertResponseStatusCodeSame(201);
        $games = $this->req($client, 'GET', "/api/games?stage={$rrStage['id']}", $admin)->toArray();
        self::assertCount(10, $games);
        self::assertFalse($games[0]['published']);

        // Regenerating needs an explicit flag
        $this->req($client, 'POST', "/api/stages/{$rrStage['id']}/generate-schedule", $admin, ['json' => []]);
        self::assertResponseStatusCodeSame(422);

        // Start: regulation and structure freeze
        $this->req($client, 'POST', "/api/competitions/$cid/start", $admin, ['json' => []]);
        self::assertResponseIsSuccessful();
        $this->req($client, 'PATCH', "/api/competitions/$cid", $admin, ['json' => ['regulation' => ['pointsWin' => 3]]]);
        self::assertResponseStatusCodeSame(422);
        $this->req($client, 'PATCH', "/api/stages/{$rrStage['id']}", $admin, ['json' => ['name' => 'Другое']]);
        self::assertResponseStatusCodeSame(403);

        // Publish all rounds; public now sees games
        $rounds = $this->req($client, 'GET', "/api/rounds?stage={$rrStage['id']}", $admin)->toArray();
        self::assertCount(5, $rounds);
        self::assertSame('2026-03-08', substr($rounds[1]['date'], 0, 10));
        foreach ($rounds as $round) {
            $this->req($client, 'POST', "/api/rounds/{$round['id']}/publish", $admin, ['json' => []]);
            self::assertResponseIsSuccessful();
        }
        self::assertCount(10, $this->req($client, 'GET', "/api/games?stage={$rrStage['id']}")->toArray());

        // Results: team 1 wins everything, team 2 wins all but vs team 1, etc. (strength = index)
        $rank = array_flip($teams);
        foreach ($games as $g) {
            $t1 = (int) basename($g['team1']['@id'] ?? (string) $g['team1']['id']);
            $t2 = (int) basename($g['team2']['@id'] ?? (string) $g['team2']['id']);
            $better1 = $rank[$t1] < $rank[$t2];
            $this->req($client, 'PATCH', "/api/games/{$g['id']}", $admin, ['json' => [
                'status' => 'finished', 'score1' => $better1 ? 2 : 0, 'score2' => $better1 ? 0 : 2,
            ]]);
            self::assertResponseIsSuccessful();
        }

        // Correcting an existing result needs a reason
        $this->req($client, 'PATCH', "/api/games/{$games[0]['id']}", $admin, ['json' => ['score1' => 9]]);
        self::assertResponseStatusCodeSame(422);
        $fresh = $this->req($client, 'GET', "/api/games/{$games[0]['id']}", $admin)->toArray();
        // Winner's score +1: result stays the same, goal difference changes
        $fix = $fresh['score1'] > $fresh['score2'] ? ['score1' => $fresh['score1'] + 1] : ['score2' => $fresh['score2'] + 1];
        $this->req($client, 'PATCH', "/api/games/{$games[0]['id']}", $admin, [
            'json' => $fix,
            'headers' => ['X-Audit-Reason' => rawurlencode('Опечатка в протоколе')],
        ]);
        self::assertResponseIsSuccessful();
        $log = $this->em()->getRepository(AuditLog::class)->findOneBy(['entityClass' => 'Game', 'reason' => 'Опечатка в протоколе']);
        self::assertNotNull($log);

        // Public standings: 2 points per win after the regulation change
        $standings = $this->req($client, 'GET', "/api/competitions/$cid/standings")->toArray();
        $rows = $standings['stages'][0]['groups'][0]['rows'];
        self::assertSame($teams[0], $rows[0]['competitionTeamId']);
        self::assertSame(8, $rows[0]['points']);
        self::assertSame([true, true, true, true, false], array_column($rows, 'qualified'));

        // Playoff draw from the table: 1–4, 2–3, plus third place game
        $this->req($client, 'POST', "/api/stages/{$poStage['id']}/playoff-draw", $admin, ['json' => []]);
        self::assertResponseStatusCodeSame(201);
        $po = $this->req($client, 'GET', "/api/games?stage={$poStage['id']}&order[id]=asc", $admin)->toArray();
        self::assertCount(4, $po); // 2 semis + final + 3rd place
        $semi1 = $po[0];
        self::assertSame([$teams[0], $teams[3]], [$semi1['team1']['id'], $semi1['team2']['id']]);
        self::assertSame([$teams[1], $teams[2]], [$po[1]['team1']['id'], $po[1]['team2']['id']]);
        self::assertSame('Финал', $po[2]['round']['name'] ?? null);

        // Semi decided on penalties → winner moves to the final, loser to the 3rd place game
        $this->req($client, 'PATCH', "/api/games/{$semi1['id']}", $admin, ['json' => [
            'status' => 'finished', 'score1' => 1, 'score2' => 1, 'penalties1' => 3, 'penalties2' => 4,
        ]]);
        self::assertResponseIsSuccessful();
        $final = $this->req($client, 'GET', "/api/games/{$po[2]['id']}", $admin)->toArray();
        $third = $this->req($client, 'GET', "/api/games/{$po[3]['id']}", $admin)->toArray();
        self::assertSame($teams[3], $final['team1']['id']);
        self::assertSame($teams[0], $third['team1']['id']);
    }

    public function testGroupsStageDistributionAndCrossSeeding(): void
    {
        $client = static::createClient();
        [, $admin] = $this->bootLeague($client);
        $template = $this->em()->getRepository(CompetitionTemplate::class)->findOneBy(['name' => 'Группы + плей-офф']);
        $c = $this->req($client, 'POST', '/api/competitions/from-source', $admin, ['json' => [
            'league' => 'kemin', 'templateId' => $template->getId(), 'name' => 'Кубок', 'slug' => 'cup',
        ]])->toArray();
        [$groupStage, $po] = $c['stages'];
        $this->addTeams($client, $admin, $c['id'], 8);

        $this->req($client, 'POST', "/api/stages/{$groupStage['id']}/generate-schedule", $admin, ['json' => []]);
        self::assertResponseStatusCodeSame(201);
        $stage = $this->req($client, 'GET', "/api/stages/{$groupStage['id']}", $admin)->toArray();
        self::assertCount(2, $stage['groups']);
        self::assertCount(4, $stage['groups'][0]['teams']);
        // 2 groups × 4 teams → 3 rounds × 4 games
        self::assertCount(12, $this->req($client, 'GET', "/api/games?stage={$groupStage['id']}", $admin)->toArray());

        // Admin sees draft standings; nobody qualified yet → ordered by lots/name, 2 per group marked
        $st = $this->req($client, 'GET', "/api/stages/{$groupStage['id']}/standings", $admin)->toArray();
        self::assertCount(2, $st['groups']);
        self::assertSame(2, count(array_filter(array_column($st['groups'][0]['rows'], 'qualified'))));

        $this->req($client, 'POST', "/api/stages/{$po['id']}/playoff-draw", $admin, ['json' => []]);
        self::assertResponseStatusCodeSame(201);
        $games = $this->req($client, 'GET', "/api/games?stage={$po['id']}&order[id]=asc", $admin)->toArray();
        self::assertCount(3, $games);
        $groupOf = [];
        foreach ($stage['groups'] as $g) {
            foreach ($g['teams'] as $gt) {
                $groupOf[$gt['competitionTeam']['id'] ?? basename((string) $gt['competitionTeam'])] = $g['id'];
            }
        }
        foreach (array_slice($games, 0, 2) as $semi) {
            self::assertNotSame($groupOf[$semi['team1']['id']], $groupOf[$semi['team2']['id']], 'semi-final opponents come from different groups');
        }
    }

    public function testLeagueAdminCannotTouchOtherLeagues(): void
    {
        $client = static::createClient();
        [$root] = $this->bootLeague($client);
        $this->req($client, 'POST', '/api/leagues', $root, ['json' => ['slug' => 'naryn', 'name' => 'Нарын']]);
        $narynAdmin = $this->createUser('naryn-admin', leagueSlugs: ['naryn']);
        $keminAdmin = $this->em()->getRepository(User::class)->findOneBy(['username' => 'kemin-admin']);

        $this->req($client, 'POST', '/api/competitions', $narynAdmin, ['json' => [
            'league' => '/api/leagues/kemin', 'name' => 'Чужой', 'slug' => 'alien',
        ]]);
        self::assertResponseStatusCodeSame(403);

        $this->req($client, 'POST', '/api/leagues', $keminAdmin, ['json' => ['slug' => 'x', 'name' => 'X']]);
        self::assertResponseStatusCodeSame(403);

        // Draft league invisible to the public but visible to its admin
        $this->req($client, 'GET', '/api/leagues/naryn');
        self::assertResponseStatusCodeSame(404);
        $this->req($client, 'GET', '/api/leagues/naryn', $narynAdmin);
        self::assertResponseIsSuccessful();
        $public = $this->req($client, 'GET', '/api/leagues')->toArray();
        self::assertSame(['kemin'], array_column($public, 'slug'));
    }

    public function testDeleteArchivesInsteadOfRemoving(): void
    {
        $client = static::createClient();
        [, $admin] = $this->bootLeague($client);
        $venue = $this->req($client, 'POST', '/api/venues', $admin, ['json' => ['league' => '/api/leagues/kemin', 'name' => 'Зал №1']])->toArray();

        $this->req($client, 'DELETE', "/api/venues/{$venue['id']}", $admin);
        self::assertResponseStatusCodeSame(204);
        $this->req($client, 'GET', "/api/venues/{$venue['id']}", $admin);
        self::assertResponseStatusCodeSame(404);

        $row = $this->em()->getConnection()->fetchAssociative('SELECT archived_at FROM venue WHERE id = ?', [$venue['id']]);
        self::assertNotNull($row['archived_at']);
    }

    public function testLoginSetsHttpOnlyCookies(): void
    {
        $client = static::createClient();
        $this->createUser('root', super: true);
        $response = $client->request('POST', '/api/auth/login', ['json' => ['username' => 'root', 'password' => 'secret']]);
        self::assertResponseIsSuccessful();
        $cookies = implode("\n", $response->getHeaders()['set-cookie'] ?? []);
        self::assertStringContainsString('BEARER=', $cookies);
        self::assertStringContainsString('refresh_token=', $cookies);
        self::assertStringContainsStringIgnoringCase('httponly', $cookies);
    }
}
