<?php

namespace App\Security\Voter;

use App\Entity\CompetitionTeam;
use App\Entity\Player;
use App\Entity\RosterEntry;
use App\Entity\Team;
use App\Entity\User;
use App\Enum\CompetitionStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Teams and players are global. They may be edited by the super admin and by admins of the league
 * where the team/player is currently active (draft or active competition). A brand-new record that
 * plays nowhere yet is editable by any league admin.
 *
 * @extends Voter<string, Team|Player>
 */
final class GlobalEntityVoter extends Voter
{
    public const TEAM_EDIT = 'TEAM_EDIT';
    public const PLAYER_EDIT = 'PLAYER_EDIT';

    private const CURRENT = [CompetitionStatus::Draft, CompetitionStatus::Active];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return (self::TEAM_EDIT === $attribute && $subject instanceof Team)
            || (self::PLAYER_EDIT === $attribute && $subject instanceof Player);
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
        if (!in_array(User::ROLE_LEAGUE_ADMIN, $user->getRoles(), true)) {
            return false;
        }

        $leagueIds = $subject instanceof Team ? $this->teamLeagues($subject) : $this->playerLeagues($subject);
        if ([] === $leagueIds) {
            return true;
        }
        foreach ($user->getLeagues() as $league) {
            if (in_array($league->getId(), $leagueIds, true)) {
                return true;
            }
        }
        $vote?->addReason('Only the league where it currently plays may edit it.');

        return false;
    }

    /** @return list<int> */
    private function teamLeagues(Team $team): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('DISTINCT IDENTITY(c.league) AS id')
            ->from(CompetitionTeam::class, 'ct')
            ->join('ct.competition', 'c')
            ->where('ct.team = :team AND ct.archivedAt IS NULL AND c.status IN (:st)')
            ->setParameter('team', $team)
            ->setParameter('st', self::CURRENT)
            ->getQuery()->getSingleColumnResult();

        return array_map('intval', $rows);
    }

    /** @return list<int> */
    private function playerLeagues(Player $player): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('DISTINCT IDENTITY(c.league) AS id')
            ->from(RosterEntry::class, 'r')
            ->join('r.competition', 'c')
            ->where('r.player = :player AND r.archivedAt IS NULL AND c.status IN (:st)')
            ->setParameter('player', $player)
            ->setParameter('st', self::CURRENT)
            ->getQuery()->getSingleColumnResult();

        return array_map('intval', $rows);
    }
}
