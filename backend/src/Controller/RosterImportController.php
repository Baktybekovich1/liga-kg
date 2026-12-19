<?php

namespace App\Controller;

use App\Entity\Competition;
use App\Security\Voter\LeagueAccessVoter;
use App\Service\Import\RosterImportService;
use App\Service\Tournament\TournamentException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_LEAGUE_ADMIN')]
final class RosterImportController extends AbstractController
{
    public function __construct(private readonly RosterImportService $import)
    {
    }

    #[Route('/api/roster-import/template', methods: ['GET'])]
    public function template(): StreamedResponse
    {
        $book = $this->import->template();

        return new StreamedResponse(static fn () => (new Xlsx($book))->save('php://output'), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="sostav.xlsx"',
        ]);
    }

    #[Route('/api/competitions/{id}/roster-import/preview', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function preview(Competition $competition, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_STRUCTURE_EDIT, $competition);
        $file = $request->files->get('file');
        if (!$file || !$file->isValid()) {
            return $this->json(['detail' => 'Файл не получен.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            return $this->json(['detail' => 'Файл больше 5 МБ.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        try {
            return $this->json(['rows' => $this->import->preview($competition, $file->getPathname())]);
        } catch (TournamentException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/api/competitions/{id}/roster-import/commit', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function commit(Competition $competition, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_STRUCTURE_EDIT, $competition);
        try {
            return $this->json($this->import->commit($competition, $request->toArray()['rows'] ?? []));
        } catch (TournamentException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
