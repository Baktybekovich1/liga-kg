<?php

namespace App\Entity\Embeddable;

use App\Enum\Tiebreaker;
use App\Enum\WithdrawalPolicy;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Competition rules configured in the admin wizard. Frozen once the competition starts.
 * Also reused by CompetitionTemplate, so a template carries exactly the same set of options.
 */
#[ORM\Embeddable]
class Regulation
{
    #[ORM\Column(type: 'smallint')]
    #[Assert\Range(min: 0, max: 10)]
    #[Groups(['regulation'])]
    public int $pointsWin = 3;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Range(min: 0, max: 10)]
    #[Groups(['regulation'])]
    public int $pointsDraw = 1;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Range(min: -10, max: 10)]
    #[Groups(['regulation'])]
    public int $pointsLoss = 0;

    /**
     * Ordered tie-break criteria applied when points are equal. Lots is always effectively last.
     *
     * @var list<string> values of Tiebreaker
     */
    #[ORM\Column(type: 'json')]
    #[Assert\Count(min: 1)]
    #[Assert\All([new Assert\Choice(callback: [self::class, 'tiebreakerChoices'])])]
    #[Assert\Unique]
    #[Groups(['regulation'])]
    public array $tiebreakers = ['head_to_head', 'goal_difference', 'goals_scored', 'lots'];

    // Score awarded for a technical defeat; such matches don't count in players' stats
    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    #[Groups(['regulation'])]
    public int $forfeitGoalsWinner = 3;

    #[ORM\Column(type: 'smallint')]
    #[Assert\PositiveOrZero]
    #[Groups(['regulation'])]
    public int $forfeitGoalsLoser = 0;

    // Null = never withdraw automatically
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Positive]
    #[Groups(['regulation'])]
    public ?int $noShowsBeforeWithdrawal = null;

    #[ORM\Column(length: 16, enumType: WithdrawalPolicy::class)]
    #[Groups(['regulation'])]
    public WithdrawalPolicy $withdrawalPolicy = WithdrawalPolicy::KeepForfeits;

    // Covers futsal, mini-football and 11x11
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 3, max: 11)]
    #[Groups(['regulation'])]
    public ?int $playersOnField = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1, max: 4)]
    #[Groups(['regulation'])]
    public ?int $periodsCount = 2;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1, max: 60)]
    #[Groups(['regulation'])]
    public ?int $periodMinutes = null;

    // Referee protocol visible to everyone in real time, table recalculated live
    #[ORM\Column]
    #[Groups(['regulation'])]
    public bool $liveScore = true;

    // Feature toggles: when off, the referee app hides the button
    #[ORM\Column]
    #[Groups(['regulation'])]
    public bool $trackGoals = true;

    #[ORM\Column]
    #[Groups(['regulation'])]
    public bool $trackAssists = false;

    #[ORM\Column]
    #[Groups(['regulation'])]
    public bool $trackCards = true;

    // Yellow cards that trigger a one-match suspension; null = no automatic suspension
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1, max: 20)]
    #[Groups(['regulation'])]
    public ?int $yellowCardsThreshold = 3;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Range(min: 0, max: 20)]
    #[Groups(['regulation'])]
    public int $redCardSuspensionMatches = 1;

    /** @return list<string> */
    public static function tiebreakerChoices(): array
    {
        return array_map(static fn (Tiebreaker $t) => $t->value, Tiebreaker::cases());
    }

    /** @return list<Tiebreaker> */
    public function getTiebreakerEnums(): array
    {
        return array_map(static fn (string $v) => Tiebreaker::from($v), $this->tiebreakers);
    }

    public function copy(): self
    {
        return clone $this;
    }
}
