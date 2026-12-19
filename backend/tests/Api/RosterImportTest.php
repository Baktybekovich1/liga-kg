<?php

namespace App\Tests\Api;

use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use App\Entity\Player;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class RosterImportTest extends ApiTestCase
{
    use ApiTestTrait;

    protected static ?bool $alwaysBootKernel = false;

    private function xlsx(array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray([['Команда', 'ФИО', 'Номер', 'Дата рождения'], ...$rows]);
        $path = tempnam(sys_get_temp_dir(), 'roster').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'sostav.xlsx', null, null, true);
    }

    public function testPreviewShowsErrorsAndMatchesThenCommit(): void
    {
        $client = static::createClient();
        $root = $this->createUser('root', super: true);
        $this->req($client, 'POST', '/api/leagues', $root, ['json' => ['slug' => 'kemin', 'name' => 'Кемин']]);
        $admin = $this->createUser('admin', leagueSlugs: ['kemin']);
        $c = $this->req($client, 'POST', '/api/competitions', $admin, ['json' => ['league' => '/api/leagues/kemin', 'name' => 'C', 'slug' => 'c']])->toArray();

        // An existing player from another league/season
        $existing = (new Player())->setLastName('Асанов')->setFirstName('Бакыт')->setBirthDate(new \DateTimeImmutable('1998-03-15'));
        $this->em()->persist($existing);
        $this->em()->flush();

        $file = $this->xlsx([
            ['Кемин', 'Асанов Бакыт Маратович', 7, '15.03.1998'],
            ['Кемин', 'Усенов Эрлан', 7, ''],
            ['Кемин', '', 9, ''],
            ['Шамшы', 'Токтогулов Нурлан', 'десять', '31.02.2000'],
            ['Шамшы', 'Иманов Азат', 1, ''],
        ]);
        $preview = $this->req($client, 'POST', "/api/competitions/{$c['id']}/roster-import/preview", $admin, [
            'headers' => ['Content-Type' => 'multipart/form-data'],
            'extra' => ['files' => ['file' => $file]],
        ]);
        self::assertResponseIsSuccessful();
        $rows = $preview->toArray()['rows'];
        self::assertCount(5, $rows);
        self::assertSame([], $rows[0]['errors']);
        self::assertSame($existing->getId(), $rows[0]['matches'][0]['playerId']);
        self::assertTrue($rows[0]['matches'][0]['sure']);
        self::assertStringContainsString('номер 7 уже у строки 2', implode(' ', $rows[1]['errors']));
        self::assertContains('пустое ФИО', $rows[2]['errors']);
        self::assertCount(2, $rows[3]['errors']); // bad number + bad date

        // Admin fixes the errors and confirms "same player" for row 1
        $commit = [
            ['row' => 2, 'team' => 'Кемин', 'lastName' => 'Асанов', 'firstName' => 'Бакыт', 'middleName' => 'Маратович', 'number' => 7, 'birthDate' => '1998-03-15', 'playerId' => $existing->getId()],
            ['row' => 3, 'team' => 'Кемин', 'lastName' => 'Усенов', 'firstName' => 'Эрлан', 'number' => 8],
            ['row' => 6, 'team' => 'Шамшы', 'lastName' => 'Иманов', 'firstName' => 'Азат', 'number' => 1],
        ];
        $result = $this->req($client, 'POST', "/api/competitions/{$c['id']}/roster-import/commit", $admin, ['json' => ['rows' => $commit]]);
        self::assertResponseIsSuccessful($result->getContent(false));
        self::assertSame(['created' => 2, 'linked' => 1, 'teams' => 2], $result->toArray());

        $roster = $this->req($client, 'GET', "/api/roster_entries?competition={$c['id']}", $admin)->toArray();
        self::assertCount(3, $roster);
        $teams = $this->req($client, 'GET', "/api/competition_teams?competition={$c['id']}", $admin)->toArray();
        self::assertEqualsCanonicalizing(['Кемин', 'Шамшы'], array_column($teams, 'name'));

        // Same player again → error, competition is one team per player
        $this->req($client, 'POST', "/api/competitions/{$c['id']}/roster-import/commit", $admin, ['json' => ['rows' => [
            ['row' => 2, 'team' => 'Шамшы', 'lastName' => 'Асанов', 'firstName' => 'Бакыт', 'number' => 70, 'playerId' => $existing->getId()],
        ]]]);
        self::assertResponseStatusCodeSame(422);

        // Template download
        $this->req($client, 'GET', '/api/roster-import/template', $admin);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }
}
