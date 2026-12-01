<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web;

use App\Application\Tracking\Port\PublicTrackingReader;
use App\Application\Tracking\Port\TrackingLinkIssuer;
use App\Domain\Tracking\Exception\InvalidTrackingSignature;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * HTML-страница публичного трекинга (пункт 24 плана, FR-TRK-134).
 *
 * Та же read-модель, что и JSON: страница ничего не досчитывает сама.
 * Подпись проверяется тем же портом, что и в API.
 */
#[Route('/tracking/{code}', name: 'web_tracking_public', methods: ['GET'])]
final readonly class PublicTrackingPageController
{
    public function __construct(
        private PublicTrackingReader $tracking,
        private TrackingLinkIssuer $links,
        private Environment $twig,
    ) {
    }

    public function __invoke(string $code, Request $request): Response
    {
        $expires = (string) $request->query->get('expires', '');
        $hash = (string) $request->query->get('_hash', '');

        if ('' === $expires || !$this->links->verify($code, $expires, $hash)) {
            throw InvalidTrackingSignature::create();
        }

        return new Response($this->twig->render('tracking/public.html.twig', [
            'tracking' => $this->tracking->byTrackingCode($code),
        ]));
    }
}
