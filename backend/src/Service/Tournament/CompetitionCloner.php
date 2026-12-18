<?php

namespace App\Service\Tournament;

use App\Entity\Competition;
use App\Entity\CompetitionTemplate;
use App\Entity\Embeddable\Regulation;
use App\Entity\League;
use App\Entity\Stage;
use App\Enum\PlayoffDrawResolution;
use App\Enum\PlayoffSeeding;
use App\Enum\StageType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * "Create based on" and templates: copies settings and stages only — never teams, games, rosters or cards.
 */
final readonly class CompetitionCloner
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function fromCompetition(Competition $source, League $league): Competition
    {
        $competition = (new Competition())
            ->setLeague($league)
            ->setType($source->getType())
            ->setRegulation($source->getRegulation()->copy())
            ->setRulesText($source->getRulesText())
            ->setRulesTextKy($source->getRulesTextKy())
            ->setCreatedFrom($source);

        foreach ($source->getStages() as $stage) {
            if ($stage->isArchived()) {
                continue;
            }
            $this->addStage($competition, $this->stageToArray($stage));
        }

        return $competition;
    }

    public function fromTemplate(CompetitionTemplate $template, League $league): Competition
    {
        $competition = (new Competition())
            ->setLeague($league)
            ->setRegulation($template->getRegulation()->copy());
        foreach ($template->getStages() as $definition) {
            $this->addStage($competition, $definition);
        }

        return $competition;
    }

    /**
     * Saves a competition's format as a league template.
     */
    public function toTemplate(Competition $competition, string $name): CompetitionTemplate
    {
        $template = (new CompetitionTemplate())
            ->setLeague($competition->getLeague())
            ->setName($name)
            ->setRegulation($competition->getRegulation()->copy())
            ->setStages(array_values(array_map(
                $this->stageToArray(...),
                array_filter($competition->getStages()->toArray(), static fn (Stage $s) => !$s->isArchived()),
            )));
        $this->em->persist($template);

        return $template;
    }

    /** @return array<string, mixed> */
    public function stageToArray(Stage $stage): array
    {
        return [
            'name' => $stage->getName(),
            'type' => $stage->getType()->value,
            'roundRobinCycles' => $stage->getRoundRobinCycles(),
            'groupsCount' => $stage->getGroupsCount(),
            'qualifiersPerGroup' => $stage->getQualifiersPerGroup(),
            'playoffSeeding' => $stage->getPlayoffSeeding()->value,
            'playoffLegs' => $stage->getPlayoffLegs(),
            'drawResolution' => $stage->getDrawResolution()->value,
            'thirdPlaceGame' => $stage->hasThirdPlaceGame(),
            'resetYellowCards' => $stage->isResetYellowCards(),
        ];
    }

    /** @param array<string, mixed> $d */
    private function addStage(Competition $competition, array $d): void
    {
        $stage = (new Stage())
            ->setCompetition($competition)
            ->setName((string) $d['name'])
            ->setType(StageType::from((string) $d['type']))
            ->setSortOrder($competition->getStages()->count())
            ->setRoundRobinCycles((int) ($d['roundRobinCycles'] ?? 1))
            ->setGroupsCount(isset($d['groupsCount']) ? (int) $d['groupsCount'] : null)
            ->setQualifiersPerGroup(isset($d['qualifiersPerGroup']) ? (int) $d['qualifiersPerGroup'] : null)
            ->setPlayoffSeeding(PlayoffSeeding::from((string) ($d['playoffSeeding'] ?? PlayoffSeeding::Classic->value)))
            ->setPlayoffLegs((int) ($d['playoffLegs'] ?? 1))
            ->setDrawResolution(PlayoffDrawResolution::from((string) ($d['drawResolution'] ?? PlayoffDrawResolution::Penalties->value)))
            ->setThirdPlaceGame((bool) ($d['thirdPlaceGame'] ?? false))
            ->setResetYellowCards((bool) ($d['resetYellowCards'] ?? false));
        $competition->getStages()->add($stage);
    }

    /**
     * Built-in templates, seeded by migration/fixtures and used by the wizard.
     *
     * @return list<array{name: string, description: string, stages: list<array<string, mixed>>}>
     */
    public static function builtInTemplates(): array
    {
        return [
            [
                'name' => 'Круг',
                'description' => 'Все играют со всеми, места по таблице.',
                'stages' => [['name' => 'Регулярный чемпионат', 'type' => 'round_robin', 'roundRobinCycles' => 1]],
            ],
            [
                'name' => 'Круг + плей-офф топ-4',
                'description' => 'Круг, затем полуфиналы и финал для первой четвёрки.',
                'stages' => [
                    ['name' => 'Регулярный чемпионат', 'type' => 'round_robin', 'roundRobinCycles' => 1, 'qualifiersPerGroup' => 4],
                    ['name' => 'Плей-офф', 'type' => 'playoff', 'playoffSeeding' => 'classic', 'playoffLegs' => 1, 'thirdPlaceGame' => true],
                ],
            ],
            [
                'name' => 'Группы + плей-офф',
                'description' => 'Две группы, по двое лучших выходят в плей-офф (A1–B2, B1–A2).',
                'stages' => [
                    ['name' => 'Групповой этап', 'type' => 'groups', 'groupsCount' => 2, 'roundRobinCycles' => 1, 'qualifiersPerGroup' => 2],
                    ['name' => 'Плей-офф', 'type' => 'playoff', 'playoffSeeding' => 'classic', 'playoffLegs' => 1],
                ],
            ],
        ];
    }

    public static function defaultRegulation(): Regulation
    {
        return new Regulation();
    }
}
