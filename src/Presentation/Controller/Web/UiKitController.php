<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Витрина библиотеки элементов интерфейса.
 *
 * Страница нужна, чтобы компоненты можно было увидеть обеими темами и
 * проверить клавиатурой; отдельных экранов кабинета на этом этапе нет.
 */
#[Route('/ui', name: 'app_ui_kit', methods: ['GET'])]
final readonly class UiKitController
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('ui/kit.html.twig'));
    }
}
