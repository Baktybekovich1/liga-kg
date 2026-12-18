<?php

namespace App\DataFixtures;

use App\Dto\GenerateScheduleInput;
use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Entity\CompetitionTemplate;
use App\Entity\GameEvent;
use App\Entity\GameLineupEntry;
use App\Entity\Player;
use App\Entity\RosterEntry;
use App\Entity\League;
use App\Entity\SocialTemplate;
use App\Entity\Stage;
use App\Entity\Team;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\GameEventType;
use App\Enum\GameStatus;
use App\Enum\LeagueStatus;
use App\Enum\ScoreSource;
use App\Enum\StageType;
use App\Service\Tournament\CompetitionCloner;
use App\Service\Tournament\ScheduleGenerator;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Local demo data: bin/console doctrine:fixtures:load
 * Logins: root / root (super admin), kemin / kemin (Kemin league admin).
 */
final class DemoFixtures extends Fixture
{
    private const TEAMS = ['Кемин', 'Шамшы', 'Боролдой', 'Кызыл-Суу', 'Ак-Түз', 'Орловка', 'Кочкорбаев', 'Жаңы-Алыш'];
    private const COLORS = ['#c62828', '#1565c0', '#2e7d32', '#f9a825', '#6a1b9a', '#ef6c00', '#00838f', '#37474f'];

    private const LAST_NAMES = ['Асанов', 'Усенов', 'Токтогулов', 'Иманов', 'Жумабеков', 'Садыков', 'Мамытов', 'Бакиров', 'Осмонов', 'Абдыкадыров', 'Кадыров', 'Турдубаев', 'Эркинов', 'Сыдыков', 'Алыбаев', 'Чыныбеков', 'Райымбеков'];
    private const FIRST_NAMES = ['Бакыт', 'Эрлан', 'Нурлан', 'Азат', 'Айбек', 'Тимур', 'Руслан', 'Мирлан', 'Данияр', 'Улан', 'Канат', 'Самат', 'Эмир'];

    public function __construct(
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ScheduleGenerator $generator,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // Purge wipes built-in Instagram templates as well
        foreach (['announcement' => 'Анонс матча', 'result' => 'Результат', 'playoff_stage' => 'Стадия плей-офф', 'champion' => 'Чемпион'] as $type => $name) {
            $manager->persist((new SocialTemplate())->setName($name)->setType($type)
                ->setMarkup((string) file_get_contents(__DIR__.'/../../templates/social/'.$type.'.html.twig')));
        }

        // Purge wipes the templates seeded by the migration: put them back
        foreach (CompetitionCloner::builtInTemplates() as $t) {
            $manager->persist((new CompetitionTemplate())->setName($t['name'])->setDescription($t['description'])->setStages($t['stages']));
        }

        $league = (new League())->setSlug('kemin')->setName('Кемин-лига')->setPrimaryColor('#1f7a3a')
            ->setDescription('Любительская лига Кеминского района: мини-футбол и зал.')
            ->setStatus(LeagueStatus::Published);
        $manager->persist($league);

        foreach ([['root', true], ['kemin', false]] as [$login, $super]) {
            $user = (new User())->setUsername($login)->setRoles([$super ? User::ROLE_SUPER_ADMIN : User::ROLE_LEAGUE_ADMIN]);
            $user->setPassword($this->hasher->hashPassword($user, $login));
            if (!$super) {
                $user->addLeague($league);
            }
            $manager->persist($user);
        }

        $venue = (new Venue())->setLeague($league)->setName('Спортзал ДЮСШ')->setAddress('Кемин, ул. Ленина 12');
        $manager->persist($venue);

        $competition = (new Competition())->setLeague($league)->setName('Чемпионат 2026')->setSlug('2026')->setSeasonLabel('2026');
        $competition->getRegulation()->trackAssists = true;
        $manager->persist($competition);

        $rr = (new Stage())->setCompetition($competition)->setName('Регулярный чемпионат')->setType(StageType::RoundRobin)->setQualifiersPerGroup(4);
        $po = (new Stage())->setCompetition($competition)->setName('Плей-офф')->setType(StageType::Playoff)->setSortOrder(1)->setThirdPlaceGame(true);
        $competition->getStages()->add($rr);
        $competition->getStages()->add($po);
        $manager->persist($rr);
        $manager->persist($po);

        $roster = [];
        foreach (self::TEAMS as $i => $name) {
            $team = (new Team())->setName($name)->setKitColor(self::COLORS[$i]);
            $manager->persist($team);
            $ct = (new CompetitionTeam())->setCompetition($competition)->setTeam($team);
            $competition->getTeams()->add($ct);
            $manager->persist($ct);
            // 8 players per team
            foreach (range(1, 8) as $n) {
                $player = (new Player())
                    ->setLastName(self::LAST_NAMES[($i * 8 + $n) % count(self::LAST_NAMES)])
                    ->setFirstName(self::FIRST_NAMES[($i * 3 + $n) % count(self::FIRST_NAMES)]);
                $manager->persist($player);
                $manager->persist((new RosterEntry())->setCompetitionTeam($ct)->setPlayer($player)->setShirtNumber($n * ($n > 1 ? 2 : 1)));
                $roster[spl_object_id($ct)][] = $player;
            }
        }
        $manager->flush();

        $input = new GenerateScheduleInput();
        $input->firstRoundDate = new \DateTimeImmutable('2026-11-01');
        $rounds = $this->generator->generate($rr, $input);
        $competition->start();
        $manager->flush();

        // First 4 rounds played, 5th is live right now, the rest scheduled
        mt_srand(7);
        foreach ($rounds as $r => $round) {
            $round->setPublished(true)->setDefaultVenue($venue);
            foreach ($round->getGames() as $k => $game) {
                $game->setPublished(true)->setTime(new \DateTimeImmutable(sprintf('%02d:00', 10 + $k)));
                if ($r < 4) {
                    $game->setStatus(GameStatus::Finished)->setScore(mt_rand(0, 5), mt_rand(0, 4), ScoreSource::Referee);
                    $game->close();
                    $game->markProcessed();
                } elseif (4 === $r && 0 === $k) {
                    $game->setStatus(GameStatus::Live)->setScore(1, 1, ScoreSource::Referee);
                } else {
                    continue;
                }
                // Goal events matching the score, scorers from the rosters
                foreach ([1 => $game->getScore1(), 2 => $game->getScore2()] as $side => $goals) {
                    $ct = $game->getTeam($side);
                    $players = $roster[spl_object_id($ct)];
                    foreach ($players as $p) {
                        $manager->persist(new GameLineupEntry($game, $ct, $p, null));
                    }
                    for ($g = 0; $g < $goals; ++$g) {
                        $manager->persist((new GameEvent($game, $ct, GameEventType::Goal, ScoreSource::Referee))->setPlayer($players[mt_rand(1, 7)]));
                    }
                    if (mt_rand(0, 2) === 0) {
                        $manager->persist((new GameEvent($game, $ct, GameEventType::YellowCard, ScoreSource::Referee))->setPlayer($players[mt_rand(1, 7)]));
                    }
                }
            }
        }
        $manager->flush();
    }
}
