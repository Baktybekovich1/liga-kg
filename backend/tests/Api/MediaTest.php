<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class MediaTest extends ApiTestCase
{
    use ApiTestTrait;

    protected static ?bool $alwaysBootKernel = false;

    private function jpeg(string $name, int $w = 3000, int $h = 2000): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        $path = sys_get_temp_dir().'/'.uniqid('img').'.jpg';
        imagejpeg($img, $path, 90);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public function testPlayerPhotoIsDownscaledAndBulkMatchesNumbers(): void
    {
        $client = static::createClient();
        $root = $this->createUser('root', super: true);
        $this->req($client, 'POST', '/api/leagues', $root, ['json' => ['slug' => 'kemin', 'name' => 'Кемин']]);
        $admin = $this->createUser('admin', leagueSlugs: ['kemin']);
        $c = $this->req($client, 'POST', '/api/competitions', $admin, ['json' => ['league' => '/api/leagues/kemin', 'name' => 'C', 'slug' => 'c']])->toArray();
        $team = $this->req($client, 'POST', '/api/teams', $admin, ['json' => ['name' => 'A']])->toArray();
        $ct = $this->req($client, 'POST', '/api/competition_teams', $admin, ['json' => ['competition' => "/api/competitions/{$c['id']}", 'team' => "/api/teams/{$team['id']}"]])->toArray();
        $players = [];
        foreach ([7, 10] as $n) {
            $p = $this->req($client, 'POST', '/api/players', $admin, ['json' => ['firstName' => "P$n"]])->toArray();
            $this->req($client, 'POST', '/api/roster_entries', $admin, ['json' => ['competitionTeam' => "/api/competition_teams/{$ct['id']}", 'player' => "/api/players/{$p['id']}", 'shirtNumber' => $n]]);
            $players[$n] = $p['id'];
        }

        $res = $this->req($client, 'POST', "/api/players/{$players[7]}/photo", $admin, [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['file' => $this->jpeg('me.jpg')]],
        ])->toArray();
        self::assertStringEndsWith('.webp', $res['url']);
        $file = static::getContainer()->getParameter('media_local_dir').substr($res['url'], strlen('/uploads'));
        self::assertFileExists($file);
        // nginx runs as another user: the file and its folder must be world-readable
        self::assertSame(0o004, fileperms($file) & 0o004);
        self::assertSame(0o005, fileperms(dirname($file)) & 0o005);
        [$w, $h] = getimagesize($file);
        self::assertSame(800, max($w, $h), 'phone photo downscaled');

        $bulk = $this->req($client, 'POST', "/api/competitions/{$c['id']}/photos/bulk", $admin, [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => [
                'parameters' => ['competitionTeamId' => $ct['id']],
                'files' => ['files' => [$this->jpeg('010.jpg', 100, 100), $this->jpeg('99.jpg', 100, 100), $this->jpeg('team.jpg', 100, 100)]],
            ],
        ])->toArray();
        self::assertSame([$players[10]], array_column($bulk['matched'], 'playerId'));
        self::assertSame(['99.jpg', 'team.jpg'], $bulk['unmatched']);

        // Text instead of an image is rejected
        $txt = sys_get_temp_dir().'/x.txt';
        file_put_contents($txt, 'hello');
        $this->req($client, 'POST', "/api/teams/{$team['id']}/logo", $admin, [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['file' => new UploadedFile($txt, 'x.txt', 'text/plain', null, true)]],
        ]);
        self::assertResponseStatusCodeSame(422);
    }
}
