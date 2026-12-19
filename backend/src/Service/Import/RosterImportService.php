<?php

namespace App\Service\Import;

use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Entity\Player;
use App\Entity\PlayerContract;
use App\Entity\RosterEntry;
use App\Entity\Team;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Rosters from Excel: team, full name, number (required), birth date (optional). No photos.
 * Two steps: preview (errors + "is this the same player?" suggestions) and commit with the admin's decisions.
 */
final readonly class RosterImportService
{
    public const HEADERS = ['Команда', 'ФИО', 'Номер', 'Дата рождения'];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function template(): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Состав');
        $sheet->fromArray([self::HEADERS, ['Кемин', 'Асанов Бакыт Маратович', 7, '15.03.1998'], ['Кемин', 'Усенов Эрлан', 10, '']]);
        foreach (['A' => 20, 'B' => 34, 'C' => 10, 'D' => 16] as $col => $width) {
            $sheet->getColumnDimension($col)->setWidth($width);
        }
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);

        return $book;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function preview(Competition $competition, string $path): array
    {
        try {
            $sheet = IOFactory::load($path)->getActiveSheet();
        } catch (\Throwable) {
            throw new TournamentException('Не удалось прочитать файл. Нужен .xlsx, .xls или .csv.');
        }
        $raw = $sheet->toArray(null, true, false, false);
        if ([] === $raw) {
            return [];
        }
        // Skip the header row if present
        if (str_contains(mb_strtolower((string) ($raw[0][1] ?? '')), 'фио')) {
            array_shift($raw);
            $offset = 2;
        } else {
            $offset = 1;
        }

        $rows = [];
        foreach ($raw as $i => $cells) {
            if ('' === trim(implode('', array_map('strval', $cells)))) {
                continue;
            }
            $rows[] = $this->parseRow($i + $offset, $cells);
        }

        return $this->validate($competition, $rows);
    }

    /**
     * @param list<array<string, mixed>> $rows rows from preview with "playerId" (existing) or null (create new)
     *
     * @return array{created: int, linked: int, teams: int}
     */
    public function commit(Competition $competition, array $rows): array
    {
        if (!$competition->isDraft()) {
            throw new TournamentException('Состав заморожен: турнир уже начался.');
        }
        $rows = $this->validate($competition, array_map(fn (array $r) => $this->normalize($r), $rows));
        foreach ($rows as $row) {
            if ([] !== $row['errors']) {
                throw new TournamentException(sprintf('Строка %d: %s', $row['row'], implode('; ', $row['errors'])));
            }
        }

        return $this->em->wrapInTransaction(function () use ($competition, $rows): array {
            $stats = ['created' => 0, 'linked' => 0, 'teams' => 0];
            $participants = [];
            foreach ($rows as $row) {
                $key = mb_strtolower($row['team']);
                if (!isset($participants[$key])) {
                    [$participants[$key], $isNew] = $this->participant($competition, $row['team']);
                    $stats['teams'] += (int) $isNew;
                }
                $ct = $participants[$key];

                if ($row['playerId']) {
                    $player = $this->em->find(Player::class, $row['playerId']) ?? throw new TournamentException('Игрок не найден.');
                    ++$stats['linked'];
                } else {
                    $player = (new Player())
                        ->setLastName($row['lastName'])
                        ->setFirstName($row['firstName'])
                        ->setMiddleName($row['middleName'])
                        ->setBirthDate($row['birthDate'] ? new \DateTimeImmutable($row['birthDate']) : null);
                    $this->em->persist($player);
                    ++$stats['created'];
                }
                $this->em->persist((new RosterEntry())->setCompetitionTeam($ct)->setPlayer($player)->setShirtNumber($row['number']));
                $this->ensureContract($player, $ct->getTeam(), $row['number']);
            }
            $this->em->flush();

            return $stats;
        });
    }

    /** @param array<int, mixed> $cells */
    private function parseRow(int $line, array $cells): array
    {
        [$last, $first, $middle] = $this->splitName((string) ($cells[1] ?? ''));
        $numberRaw = trim((string) ($cells[2] ?? ''));

        return $this->normalize([
            'row' => $line,
            'team' => trim((string) ($cells[0] ?? '')),
            'lastName' => $last,
            'firstName' => $first,
            'middleName' => $middle,
            'number' => ctype_digit($numberRaw) ? (int) $numberRaw : $numberRaw,
            'birthDate' => $this->parseDate($cells[3] ?? null),
            'birthDateRaw' => (string) ($cells[3] ?? ''),
        ]);
    }

    /** @return array<string, mixed> */
    private function normalize(array $r): array
    {
        return [
            'row' => (int) ($r['row'] ?? 0),
            'team' => trim((string) ($r['team'] ?? '')),
            'lastName' => ($v = trim((string) ($r['lastName'] ?? ''))) === '' ? null : $v,
            'firstName' => trim((string) ($r['firstName'] ?? '')),
            'middleName' => ($v = trim((string) ($r['middleName'] ?? ''))) === '' ? null : $v,
            'number' => is_int($r['number'] ?? null) || ctype_digit((string) ($r['number'] ?? '')) ? (int) $r['number'] : ($r['number'] ?? null),
            'birthDate' => $r['birthDate'] ?? null,
            'birthDateRaw' => $r['birthDateRaw'] ?? null,
            'playerId' => isset($r['playerId']) ? (int) $r['playerId'] : null,
            'errors' => [],
            'warnings' => [],
            'matches' => [],
        ];
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function validate(Competition $competition, array $rows): array
    {
        $numbers = [];
        $people = [];
        $taken = $this->existingRoster($competition);

        foreach ($rows as &$row) {
            if ('' === $row['team']) {
                $row['errors'][] = 'нет команды';
            }
            if ('' === $row['firstName']) {
                $row['errors'][] = 'пустое ФИО';
            }
            if (!is_int($row['number']) || $row['number'] > 999) {
                $row['errors'][] = 'номер должен быть числом';
            } else {
                $key = mb_strtolower($row['team']).'#'.$row['number'];
                if (isset($numbers[$key])) {
                    $row['errors'][] = sprintf('номер %d уже у строки %d', $row['number'], $numbers[$key]);
                }
                $numbers[$key] = $row['row'];
                if (isset($taken['numbers'][$key])) {
                    $row['errors'][] = sprintf('номер %d уже занят в составе', $row['number']);
                }
            }
            if ($row['birthDateRaw'] && !$row['birthDate']) {
                $row['errors'][] = 'дата рождения не распознана (нужно ДД.ММ.ГГГГ)';
            }
            $person = mb_strtolower(implode(' ', [$row['lastName'], $row['firstName'], $row['birthDate']]));
            if (isset($people[$person])) {
                $row['errors'][] = sprintf('дубль игрока: строка %d', $people[$person]);
            }
            $people[$person] = $row['row'];

            if ('' !== $row['firstName']) {
                $row['matches'] = $this->findMatches($row);
            }
            if ($row['playerId'] && isset($taken['players'][$row['playerId']])) {
                $row['errors'][] = 'игрок уже заявлен в этом турнире';
            }
            if (!$row['playerId'] && $row['matches']) {
                $row['warnings'][] = 'похожий игрок уже есть: это он?';
            }
        }

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    private function findMatches(array $row): array
    {
        $qb = $this->em->createQueryBuilder()
            ->select('p')->from(Player::class, 'p')
            ->where('LOWER(p.firstName) = :first')
            ->setParameter('first', mb_strtolower($row['firstName']))
            ->setMaxResults(5);
        if ($row['lastName']) {
            $qb->andWhere('LOWER(p.lastName) = :last')->setParameter('last', mb_strtolower($row['lastName']));
        } else {
            $qb->andWhere('p.lastName IS NULL');
        }
        $result = [];
        foreach ($qb->getQuery()->getResult() as $p) {
            /** @var Player $p */
            $sameBirth = $row['birthDate'] && $p->getBirthDate()?->format('Y-m-d') === $row['birthDate'];
            $conflictingBirth = $row['birthDate'] && $p->getBirthDate() && !$sameBirth;
            if ($conflictingBirth) {
                continue;
            }
            $result[] = [
                'playerId' => $p->getId(),
                'name' => trim($p->getLastName().' '.$p->getFirstName().' '.$p->getMiddleName()),
                'birthDate' => $p->getBirthDate()?->format('Y-m-d'),
                'lastTeam' => $this->lastTeamName($p),
                'sure' => $sameBirth,
            ];
        }

        return $result;
    }

    private function lastTeamName(Player $player): ?string
    {
        $entry = $this->em->getRepository(RosterEntry::class)->findOneBy(['player' => $player], ['id' => 'DESC']);

        return $entry?->getCompetitionTeam()->getName();
    }

    /** @return array{numbers: array<string, true>, players: array<int, true>} */
    private function existingRoster(Competition $competition): array
    {
        $numbers = $players = [];
        foreach ($this->em->getRepository(RosterEntry::class)->findBy(['competition' => $competition]) as $e) {
            if (null !== $e->getShirtNumber()) {
                $numbers[mb_strtolower($e->getCompetitionTeam()->getName()).'#'.$e->getShirtNumber()] = true;
            }
            $players[$e->getPlayer()->getId()] = true;
        }

        return ['numbers' => $numbers, 'players' => $players];
    }

    /** @return array{0: CompetitionTeam, 1: bool} participant and whether a new team was created */
    private function participant(Competition $competition, string $name): array
    {
        foreach ($competition->getTeams() as $ct) {
            if (!$ct->isArchived() && mb_strtolower($ct->getName()) === mb_strtolower($name)) {
                return [$ct, false];
            }
        }
        // Rosters don't carry over between competitions, but the global team does
        $team = $this->em->createQueryBuilder()->select('t')->from(Team::class, 't')
            ->where('LOWER(t.name) = :n')->setParameter('n', mb_strtolower($name))
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
        $isNew = null === $team;
        if ($isNew) {
            $team = (new Team())->setName($name);
            $this->em->persist($team);
        }
        $ct = (new CompetitionTeam())->setCompetition($competition)->setTeam($team)->setName($team->getName());
        $competition->getTeams()->add($ct);
        $this->em->persist($ct);

        return [$ct, $isNew];
    }

    private function ensureContract(Player $player, Team $team, ?int $number): void
    {
        if (null !== $player->getId()) {
            $open = $this->em->getRepository(PlayerContract::class)->findOneBy(['player' => $player, 'team' => $team, 'endDate' => null]);
            if ($open) {
                return;
            }
        }
        // Number on the contract only if free in the team (contracts outlive a single competition)
        $busy = null !== $number && null !== $this->em->getRepository(PlayerContract::class)->findOneBy(['team' => $team, 'endDate' => null, 'shirtNumber' => $number]);
        $this->em->persist((new PlayerContract())->setPlayer($player)->setTeam($team)->setShirtNumber($busy ? null : $number));
    }

    /** @return array{0: ?string, 1: string, 2: ?string} last, first, middle */
    private function splitName(string $full): array
    {
        $parts = preg_split('/\s+/u', trim($full)) ?: [];
        $parts = array_values(array_filter($parts));

        return match (count($parts)) {
            0 => [null, '', null],
            1 => [null, $parts[0], null],
            2 => [$parts[0], $parts[1], null],
            default => [$parts[0], $parts[1], implode(' ', array_slice($parts, 2))],
        };
    }

    private function parseDate(mixed $value): ?string
    {
        if (null === $value || '' === trim((string) $value)) {
            return null;
        }
        if (is_numeric($value) && (float) $value > 1000) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }
        foreach (['d.m.Y', 'd.m.y', 'Y-m-d', 'd/m/Y'] as $format) {
            $d = \DateTimeImmutable::createFromFormat('!'.$format, trim((string) $value));
            if ($d && $d->format($format) === trim((string) $value)) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }
}
