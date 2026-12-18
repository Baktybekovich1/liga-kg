<?php

namespace App\Service\Social;

use App\Entity\Competition;
use App\Entity\Game;
use App\Entity\GameEvent;
use App\Entity\League;
use App\Entity\Round;
use App\Entity\SocialTemplate;
use App\Enum\GameEventType;
use App\Service\Media\MediaStorage;
use App\Service\Tournament\ChampionResolver;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Twig\Environment;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;

/**
 * Instagram images: data filled in automatically (teams, logos, score, date, venue, league colors),
 * markup from a super-admin template rendered in a Twig sandbox, screenshot by Gotenberg (headless Chrome).
 */
final readonly class SocialImageService
{
    public const FORMATS = ['story' => [1080, 1920], 'post' => [1080, 1080]];

    public function __construct(
        private EntityManagerInterface $em,
        private MediaStorage $media,
        private ChampionResolver $champions,
        private HttpClientInterface $http,
        #[Autowire('%env(GOTENBERG_URL)%')]
        private string $gotenbergUrl,
        #[Autowire('%kernel.project_dir%/templates/social/_base.css')]
        private string $baseCssPath,
    ) {
    }

    /**
     * @return array{0: League, 1: array<string, mixed>} league and template variables
     */
    public function context(string $type, int $id, ?string $background): array
    {
        $vars = ['background' => $this->media->inline($background)];
        switch ($type) {
            case 'announcement':
            case 'result':
                $game = $this->em->find(Game::class, $id) ?? throw new TournamentException('Матч не найден.');
                if ('result' === $type && !$game->hasResult()) {
                    throw new TournamentException('У матча ещё нет результата.');
                }
                $league = $game->getLeague();
                $vars += $this->gameVars($game);
                break;
            case 'playoff_stage':
                $round = $this->em->find(Round::class, $id) ?? throw new TournamentException('Тур не найден.');
                $league = $round->getLeague();
                $pairs = [];
                foreach ($round->getGames() as $g) {
                    if (1 === $g->getLeg()) {
                        $pairs[] = sprintf('%s — %s', $g->getTeam1()?->getName() ?? $g->getPlaceholder1() ?? '?', $g->getTeam2()?->getName() ?? $g->getPlaceholder2() ?? '?');
                    }
                }
                $vars += ['round' => $round->getName() ?? 'Тур '.$round->getNumber(), 'pairs' => $pairs, 'competition' => $round->getCompetition()->getName()];
                break;
            case 'champion':
                $competition = $this->em->find(Competition::class, $id) ?? throw new TournamentException('Турнир не найден.');
                $league = $competition->getLeague();
                $champion = $this->champions->resolve($competition) ?? throw new TournamentException('Чемпион ещё не определён.');
                $vars += [
                    'competition' => $competition->getName(),
                    'champion' => ['name' => $champion->getName(), 'logo' => $this->media->inline($champion->getTeam()->getLogoUrl())],
                ];
                break;
            default:
                throw new TournamentException('Неизвестный тип картинки.');
        }
        $vars['league'] = ['name' => $league->getName(), 'logo' => $this->media->inline($league->getLogoUrl()), 'color' => $league->getPrimaryColor()];

        return [$league, $vars];
    }

    public function html(SocialTemplate $template, League $league, array $vars, string $format): string
    {
        [$w, $h] = self::FORMATS[$format] ?? throw new TournamentException('Формат: story или post.');
        $twig = new Environment(new ArrayLoader(['tpl' => $template->getMarkup()]), ['autoescape' => 'html', 'strict_variables' => false]);
        // Super-admin markup is still untrusted code: only harmless tags/filters, no object access
        $policy = new SecurityPolicy(
            ['if', 'for', 'set'],
            ['upper', 'lower', 'slice', 'join', 'default', 'escape', 'e', 'length', 'first', 'last', 'date', 'title', 'trim', 'nl2br'],
            [],
            [],
            ['range'],
        );
        $twig->addExtension(new SandboxExtension($policy, true));
        try {
            $body = $twig->render('tpl', $vars + ['format' => $format]);
        } catch (\Twig\Error\Error $e) {
            throw new TournamentException('Ошибка в шаблоне: '.$e->getRawMessage());
        }
        $color = $league->getPrimaryColor();
        $fg = $this->contrast($color);
        $css = (string) file_get_contents($this->baseCssPath)."\n".($template->getCss() ?? '');

        return sprintf(
            '<!doctype html><html><head><meta charset="utf-8"><style>:root{--w:%dpx;--h:%dpx;--brand:%s;--fg:%s}%s</style></head><body>%s</body></html>',
            $w, $h, $color, $fg, strip_tags($css), $body,
        );
    }

    /**
     * Screenshot through Gotenberg; returns PNG bytes.
     */
    public function png(string $html, string $format): string
    {
        [$w, $h] = self::FORMATS[$format];
        $form = new FormDataPart([
            'files' => new DataPart($html, 'index.html', 'text/html'),
            'width' => (string) $w,
            'height' => (string) $h,
            'format' => 'png',
            'clip' => 'true',
            'waitDelay' => '0.3s',
        ]);
        try {
            $response = $this->http->request('POST', rtrim($this->gotenbergUrl, '/').'/forms/chromium/screenshot/html', [
                'headers' => $form->getPreparedHeaders()->toArray(),
                'body' => $form->bodyToIterable(),
                'timeout' => 30,
            ]);

            return $response->getContent();
        } catch (\Throwable $e) {
            throw new TournamentException('Сервис картинок (Gotenberg) недоступен.', 0, $e);
        }
    }

    /** @return array<string, mixed> */
    private function gameVars(Game $game): array
    {
        $teams = [];
        foreach ([1, 2] as $side) {
            $t = $game->getTeam($side);
            $teams[] = ['name' => $t?->getName() ?? ($side === 1 ? $game->getPlaceholder1() : $game->getPlaceholder2()) ?? '?', 'logo' => $this->media->inline($t?->getTeam()->getLogoUrl())];
        }
        $scorers = [];
        foreach ($this->em->getRepository(GameEvent::class)->findBy(['game' => $game, 'type' => GameEventType::Goal], ['id' => 'ASC']) as $e) {
            if ($e->getPlayer()) {
                $scorers[] = $e->getPlayer()->getDisplayName();
            }
        }
        $months = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];

        return [
            'teams' => $teams,
            'score1' => $game->getScore1(),
            'score2' => $game->getScore2(),
            'penalties' => null !== $game->getPenalties1() ? $game->getPenalties1().':'.$game->getPenalties2() : null,
            'round' => $game->getRound()->getName() ?? 'Тур '.$game->getRound()->getNumber(),
            'competition' => $game->getCompetition()->getName(),
            'date' => $game->getDate() ? $game->getDate()->format('j').' '.$months[(int) $game->getDate()->format('n') - 1] : null,
            'time' => $game->getTime()?->format('H:i'),
            'venue' => $game->getEffectiveVenue()?->getName(),
            'scorers' => array_map(static fn ($n, $c) => $c > 1 ? "$n ($c)" : $n, array_keys(array_count_values($scorers)), array_count_values($scorers)),
        ];
    }

    private function contrast(string $hex): string
    {
        [$r, $g, $b] = sscanf($hex, '#%02x%02x%02x');

        return ($r * 299 + $g * 587 + $b * 114) / 1000 > 150 ? '#111111' : '#ffffff';
    }
}
