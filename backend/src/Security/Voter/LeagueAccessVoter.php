<?php

namespace App\Security\Voter;

use App\Entity\CompetitionOwnedInterface;
use App\Entity\CompetitionTemplate;
use App\Entity\LeagueOwnedInterface;
use App\Entity\User;
use App\Enum\CompetitionStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * League-scoped permissions. All admins of a league have equal rights.
 *
 * LEAGUE_EDIT                 – admin of the subject's league
 * COMPETITION_EDIT            – + archived competitions are super-admin only
 * COMPETITION_STRUCTURE_EDIT  – + only while the competition is a draft (regulation/stages/rosters frozen after start)
 * TEMPLATE_EDIT               – built-in templates: super admin; league templates: league admin
 *
 * @extends Voter<string, mixed>
 */
final class LeagueAccessVoter extends Voter
{
    public const LEAGUE_EDIT = 'LEAGUE_EDIT';
    public const COMPETITION_EDIT = 'COMPETITION_EDIT';
    public const COMPETITION_STRUCTURE_EDIT = 'COMPETITION_STRUCTURE_EDIT';
    public const TEMPLATE_EDIT = 'TEMPLATE_EDIT';
    // Content rights are separate from sports rights so "news only" editors can be added without a new role in code
    public const NEWS_EDIT = 'NEWS_EDIT';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return match ($attribute) {
            self::LEAGUE_EDIT, self::NEWS_EDIT => $subject instanceof LeagueOwnedInterface,
            self::COMPETITION_EDIT, self::COMPETITION_STRUCTURE_EDIT => $subject instanceof CompetitionOwnedInterface,
            self::TEMPLATE_EDIT => $subject instanceof CompetitionTemplate,
            default => false,
        };
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (self::TEMPLATE_EDIT === $attribute) {
            /** @var CompetitionTemplate $subject */
            return null !== $subject->getLeague() && $user->managesLeague($subject->getLeague());
        }

        /** @var LeagueOwnedInterface $subject */
        $league = $subject->getLeague();
        if (null === $league || !$user->managesLeague($league)) {
            $vote?->addReason('Not an admin of this league.');

            return false;
        }
        if (self::LEAGUE_EDIT === $attribute || self::NEWS_EDIT === $attribute) {
            return true;
        }

        /** @var CompetitionOwnedInterface $subject */
        $competition = $subject->getCompetition();
        if (null === $competition) {
            return false;
        }
        if (CompetitionStatus::Archived === $competition->getStatus()) {
            $vote?->addReason('Archived season is read-only.');

            return false;
        }
        if (self::COMPETITION_STRUCTURE_EDIT === $attribute && !$competition->isDraft()) {
            $vote?->addReason('Competition has started: regulation, stages and rosters are frozen.');

            return false;
        }

        return true;
    }
}
