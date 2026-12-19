<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\SocialTemplate;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class GalleryAndSocialTest extends ApiTestCase
{
    use ApiTestTrait;

    protected static ?bool $alwaysBootKernel = false;

    public function testGalleryAndInstagramImage(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $root = $this->createUser('root', super: true);
        $this->req($client, 'POST', '/api/leagues', $root, ['json' => ['slug' => 'kemin', 'name' => 'Кемин', 'status' => 'published', 'primaryColor' => '#ffcc00']]);
        $admin = $this->createUser('admin', leagueSlugs: ['kemin']);
        $c = $this->req($client, 'POST', '/api/competitions', $admin, ['json' => ['league' => '/api/leagues/kemin', 'name' => 'C', 'slug' => 'c']])->toArray();
        $stage = $this->req($client, 'POST', '/api/stages', $admin, ['json' => ['competition' => "/api/competitions/{$c['id']}", 'name' => 'Круг', 'type' => 'round_robin']])->toArray();
        foreach (['Альфа', 'Бета'] as $n) {
            $t = $this->req($client, 'POST', '/api/teams', $admin, ['json' => ['name' => $n]])->toArray();
            $this->req($client, 'POST', '/api/competition_teams', $admin, ['json' => ['competition' => "/api/competitions/{$c['id']}", 'team' => "/api/teams/{$t['id']}"]]);
        }
        $this->req($client, 'POST', "/api/stages/{$stage['id']}/generate-schedule", $admin, ['json' => []]);
        $this->req($client, 'POST', "/api/competitions/{$c['id']}/start", $admin, ['json' => []]);
        $game = $this->req($client, 'GET', "/api/games?stage={$stage['id']}", $admin)->toArray()[0];
        $this->req($client, 'PATCH', "/api/games/{$game['id']}", $admin, ['json' => ['status' => 'finished', 'score1' => 3, 'score2' => 1]]);
        $this->req($client, 'POST', "/api/rounds/{$game['round']['id']}/publish", $admin, ['json' => []]);

        // Gallery: several photos at once
        $files = [];
        foreach ([1, 2, 3] as $i) {
            $img = imagecreatetruecolor(400, 300);
            $path = sys_get_temp_dir()."/g$i.jpg";
            imagejpeg($img, $path);
            $files[] = new UploadedFile($path, "g$i.jpg", 'image/jpeg', null, true);
        }
        $res = $this->req($client, 'POST', "/api/games/{$game['id']}/photos", $admin, [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['files' => $files]],
        ])->toArray();
        self::assertSame(3, $res['added']);
        self::assertCount(3, $this->req($client, 'GET', "/api/gallery_photos?game={$game['id']}")->toArray());

        // Instagram: HTML preview contains auto data and league color
        $tpl = $this->em()->getRepository(SocialTemplate::class)->findOneBy(['type' => 'result']);
        self::assertNotNull($tpl, 'built-in template seeded');
        $html = $this->req($client, 'POST', '/api/social-images/preview', $admin, ['json' => ['templateId' => $tpl->getId(), 'targetId' => $game['id'], 'format' => 'story']])->getContent();
        self::assertStringContainsString('3:1', $html);
        self::assertStringContainsString('Альфа', $html);
        self::assertStringContainsString('--brand:#ffcc00', $html);
        self::assertStringContainsString('--h:1920px', $html);

        // PNG through Gotenberg (HTTP mocked in the test env)
        $png = $this->req($client, 'POST', '/api/social-images', $admin, ['json' => ['templateId' => $tpl->getId(), 'targetId' => $game['id'], 'format' => 'post']]);
        self::assertResponseHeaderSame('content-type', 'image/png');
        self::assertStringStartsWith("\x89PNG", $png->getContent());

        // Sandbox: templates cannot call arbitrary functions
        $evil = (new SocialTemplate())->setName('x')->setType('result')->setMarkup("{{ constant('PHP_VERSION') }}");
        $this->em()->persist($evil);
        $this->em()->flush();
        $this->req($client, 'POST', '/api/social-images/preview', $admin, ['json' => ['templateId' => $evil->getId(), 'targetId' => $game['id'], 'format' => 'post']]);
        self::assertResponseStatusCodeSame(422);

        // Only the super admin manages templates
        $this->req($client, 'POST', '/api/social_templates', $admin, ['json' => ['name' => 'Мой', 'type' => 'result', 'markup' => '<div>{{ score1 }}</div>']]);
        self::assertResponseStatusCodeSame(403);
    }
}
