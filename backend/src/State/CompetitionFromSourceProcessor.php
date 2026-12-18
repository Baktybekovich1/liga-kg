<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\ValidatorInterface;
use App\Dto\CompetitionFromSourceInput;
use App\Entity\Competition;
use App\Entity\CompetitionTemplate;
use App\Entity\Division;
use App\Entity\League;
use App\Security\AccessGuard;
use App\Security\Voter\LeagueAccessVoter;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\Tournament\CompetitionCloner;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<CompetitionFromSourceInput, Competition>
 */
final readonly class CompetitionFromSourceProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private CompetitionCloner $cloner,
        private AccessGuard $guard,
        private ValidatorInterface $validator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Competition
    {
        \assert($data instanceof CompetitionFromSourceInput);

        $league = $this->em->getRepository(League::class)->findOneBy(['slug' => $data->league]);
        if (!$league) {
            throw new NotFoundHttpException('League not found.');
        }
        $this->guard->denyUnlessGranted(LeagueAccessVoter::LEAGUE_EDIT, $league);

        if (null !== $data->sourceCompetitionId) {
            $source = $this->em->find(Competition::class, $data->sourceCompetitionId) ?? throw new NotFoundHttpException('Source competition not found.');
            // Any competition the admin can see may serve as a source (also of another league)
            $this->guard->assertCanView($source);
            $competition = $this->cloner->fromCompetition($source, $league);
        } else {
            $template = $this->em->find(CompetitionTemplate::class, $data->templateId) ?? throw new NotFoundHttpException('Template not found.');
            if (null !== $template->getLeague() && $template->getLeague() !== $league) {
                throw new NotFoundHttpException('Template not found.');
            }
            $competition = $this->cloner->fromTemplate($template, $league);
        }

        $division = null !== $data->divisionId ? $this->em->find(Division::class, $data->divisionId) : null;
        $competition
            ->setName($data->name)
            ->setSlug($data->slug)
            ->setSeasonLabel($data->seasonLabel)
            ->setDivision($division);

        $this->validator->validate($competition);
        $this->em->persist($competition);
        foreach ($competition->getStages() as $stage) {
            $this->em->persist($stage);
        }
        $this->em->flush();

        return $competition;
    }
}
