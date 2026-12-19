<?php

namespace App\Controller;

use App\Entity\SocialTemplate;
use App\Security\Voter\LeagueAccessVoter;
use App\Service\Social\SocialImageService;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin picks a template and a format, optionally a background photo, and downloads the image.
 * Body: {templateId, format: story|post, targetId (game, round or competition id), background?}.
 */
#[IsGranted('ROLE_LEAGUE_ADMIN')]
final class SocialImageController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SocialImageService $images,
    ) {
    }

    // HTML preview (no Gotenberg needed): shown in an iframe scaled down on the phone
    #[Route('/api/social-images/preview', methods: ['POST'])]
    public function preview(Request $request): Response
    {
        return $this->handle($request, fn (string $html) => new Response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Content-Security-Policy' => "default-src 'none'; img-src data: https: http:; style-src 'unsafe-inline'"]));
    }

    #[Route('/api/social-images', methods: ['POST'])]
    public function image(Request $request): Response
    {
        $format = (string) ($request->toArray()['format'] ?? 'post');

        return $this->handle($request, fn (string $html) => new Response($this->images->png($html, $format), 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => sprintf('attachment; filename="instagram-%s.png"', $format),
        ]));
    }

    private function handle(Request $request, callable $respond): Response
    {
        $d = $request->toArray();
        $template = $this->em->find(SocialTemplate::class, (int) ($d['templateId'] ?? 0));
        if (!$template) {
            return $this->json(['detail' => 'Шаблон не найден.'], Response::HTTP_NOT_FOUND);
        }
        try {
            [$league, $vars] = $this->images->context($template->getType(), (int) ($d['targetId'] ?? 0), $d['background'] ?? null);
            $this->denyAccessUnlessGranted(LeagueAccessVoter::LEAGUE_EDIT, $league);
            $html = $this->images->html($template, $league, $vars, (string) ($d['format'] ?? 'post'));

            return $respond($html);
        } catch (TournamentException $e) {
            return new JsonResponse(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
