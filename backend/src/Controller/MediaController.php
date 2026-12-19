<?php

namespace App\Controller;

use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Entity\Game;
use App\Entity\GalleryPhoto;
use App\Entity\Round;
use App\Entity\League;
use App\Entity\Player;
use App\Entity\RosterEntry;
use App\Entity\Team;
use App\Security\Voter\GlobalEntityVoter;
use App\Security\Voter\LeagueAccessVoter;
use App\Service\Media\MediaStorage;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Uploads from the phone (camera or gallery). A new photo replaces the old one.
 */
#[IsGranted('ROLE_LEAGUE_ADMIN')]
final class MediaController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MediaStorage $media,
    ) {
    }

    #[Route('/api/players/{id}/photo', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function playerPhoto(Player $player, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(GlobalEntityVoter::PLAYER_EDIT, $player);

        return $this->store($request, 'players', 800, fn (string $url) => $player->setPhotoUrl($url));
    }

    #[Route('/api/teams/{id}/logo', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function teamLogo(Team $team, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(GlobalEntityVoter::TEAM_EDIT, $team);

        return $this->store($request, 'teams', 512, fn (string $url) => $team->setLogoUrl($url));
    }

    #[Route('/api/leagues/{slug}/{kind}', methods: ['POST'], requirements: ['kind' => 'logo|cover'])]
    public function leagueImage(string $slug, string $kind, Request $request): JsonResponse
    {
        $league = $this->em->getRepository(League::class)->findOneBy(['slug' => $slug]) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LeagueAccessVoter::LEAGUE_EDIT, $league);

        return $this->store($request, 'leagues', 'cover' === $kind ? 1600 : 512, fn (string $url) => 'cover' === $kind ? $league->setCoverUrl($url) : $league->setLogoUrl($url));
    }

    /**
     * Gallery: many photos of a game or a round at once (no limit).
     */
    #[Route('/api/{kind}/{id}/photos', methods: ['POST'], requirements: ['kind' => 'games|rounds', 'id' => '\d+'])]
    public function gallery(string $kind, int $id, Request $request): JsonResponse
    {
        $target = $this->em->find('games' === $kind ? Game::class : Round::class, $id) ?? throw $this->createNotFoundException();
        $this->denyAccessUnlessGranted(LeagueAccessVoter::NEWS_EDIT, $target);
        $added = 0;
        $failed = [];
        $order = (int) $this->em->getConnection()->fetchOne(
            sprintf('SELECT COALESCE(MAX(sort_order), 0) FROM gallery_photo WHERE %s_id = ?', 'games' === $kind ? 'game' : 'round'),
            [$id],
        );
        /** @var list<UploadedFile> $files */
        $files = $request->files->all('files');
        foreach ($files as $file) {
            try {
                $url = $this->media->storeImage($file, 'gallery', 1600);
            } catch (TournamentException) {
                $failed[] = $file->getClientOriginalName();
                continue;
            }
            $photo = new GalleryPhoto($target->getLeague(), $url, $target instanceof Game ? $target : null, $target instanceof Round ? $target : null);
            $photo->setSortOrder(++$order);
            $this->em->persist($photo);
            ++$added;
        }
        $this->em->flush();

        return $this->json(['added' => $added, 'failed' => $failed], Response::HTTP_CREATED);
    }

    // Free-standing image (news photo): stored and returned, attached by the caller
    #[Route('/api/media/news', methods: ['POST'])]
    public function newsImage(Request $request): JsonResponse
    {
        return $this->store($request, 'news', 1600, static fn () => null);
    }

    /**
     * Bulk photos for one team's roster: file name = shirt number ("7.jpg", "07.jpeg").
     * Files that don't match a number are returned for manual assignment.
     */
    #[Route('/api/competitions/{id}/photos/bulk', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function bulk(Competition $competition, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $competition);
        $team = $this->em->find(CompetitionTeam::class, (int) $request->request->get('competitionTeamId'));
        if (!$team || $team->getCompetition() !== $competition) {
            return $this->json(['detail' => 'Выберите команду.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $byNumber = [];
        foreach ($this->em->getRepository(RosterEntry::class)->findBy(['competitionTeam' => $team]) as $entry) {
            if (null !== $entry->getShirtNumber()) {
                $byNumber[$entry->getShirtNumber()] = $entry->getPlayer();
            }
        }

        $matched = [];
        $unmatched = [];
        /** @var list<UploadedFile> $files */
        $files = $request->files->all('files');
        foreach ($files as $file) {
            $name = $file->getClientOriginalName();
            $number = preg_match('/^0*(\d{1,3})(?:\D.*)?\.[a-z0-9]+$/i', $name, $m) ? (int) $m[1] : null;
            $player = null !== $number ? ($byNumber[$number] ?? null) : null;
            if (!$player) {
                $unmatched[] = $name;
                continue;
            }
            try {
                $player->setPhotoUrl($this->media->storeImage($file, 'players', 800));
                $matched[] = ['file' => $name, 'playerId' => $player->getId(), 'name' => $player->getDisplayName(), 'number' => $number];
            } catch (TournamentException $e) {
                $unmatched[] = $name;
            }
        }
        $this->em->flush();

        return $this->json(['matched' => $matched, 'unmatched' => $unmatched]);
    }

    private function store(Request $request, string $folder, int $maxSide, callable $apply): JsonResponse
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return $this->json(['detail' => 'Файл не получен.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            $url = $this->media->storeImage($file, $folder, $maxSide);
        } catch (TournamentException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $apply($url);
        $this->em->flush();

        return $this->json(['url' => $url]);
    }
}
