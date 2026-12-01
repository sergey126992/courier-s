<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web;

use App\Application\Order\ListOrders;
use App\Application\Order\ListOrdersQuery;
use App\Domain\Security\Permission;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Twig\Environment;

/**
 * Панель диспетчера: очередь, карточка заказа и настройки уведомлений.
 *
 * Это демонстрационная страница живых компонентов: экраны кабинета появятся
 * в пункте 32. Данные читают сами компоненты, страница передаёт только
 * идентификатор заказа для карточки.
 */
#[Route('/dispatcher/queue', name: 'app_dispatcher_queue', methods: ['GET'])]
#[IsGranted(Permission::ORDER_VIEW_ANY)]
final readonly class DispatcherQueueController
{
    public function __construct(
        private Environment $twig,
        private ListOrders $listOrders,
    ) {
    }

    public function __invoke(): Response
    {
        $first = ($this->listOrders)(new ListOrdersQuery(null, [], null, null, null, 1))->items[0] ?? null;

        return new Response($this->twig->render('dispatcher/queue.html.twig', [
            'orderId' => $first?->id,
        ]));
    }
}
