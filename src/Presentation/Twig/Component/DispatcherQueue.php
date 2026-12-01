<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use App\Application\Dispatch\AssignCourier;
use App\Application\Dispatch\AssignCourierCommand;
use App\Application\Dispatch\CurrentAuthor;
use App\Application\Order\ListOrders;
use App\Application\Order\ListOrdersQuery;
use App\Application\Order\OrderListItem;
use App\Domain\Exception\DomainExceptionInterface;
use App\Domain\Order\OrderStatus;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Очередь диспетчера без перезагрузки страницы.
 *
 * Компонент ничего не решает сам: он читает read-модель списка (`ListOrders`)
 * и вызывает сценарии назначения и отмены. Правила подбора, статусов и прав
 * остаются в домене и приложении — интерфейс их не дублирует.
 */
#[AsLiveComponent('DispatcherQueue', template: 'components/dispatcher_queue.html.twig')]
final class DispatcherQueue
{
    use DefaultActionTrait;

    #[LiveProp]
    public ?string $status = null;

    #[LiveProp]
    public ?string $from = null;

    #[LiveProp]
    public ?string $to = null;

    #[LiveProp]
    public ?string $cursor = null;

    #[LiveProp]
    public int $limit = 10;

    /**
     * Ключ перевода для последней ошибки действия: текст формирует слой
     * ошибок, а не компонент.
     */
    public ?string $errorKey = null;

    public function __construct(
        private ListOrders $listOrders,
        private AssignCourier $assignCourier,
        private CurrentAuthor $author,
    ) {
    }

    /**
     * @return list<OrderListItem>
     */
    public function orders(): array
    {
        $statuses = null === $this->status || '' === $this->status
            ? []
            : [OrderStatus::from($this->status)];

        return ($this->listOrders)($this->query(null))->items;
    }

    /**
     * Ссылки соседних страниц: курсорная пагинация без OFFSET.
     *
     * @return array{next: string|null, prev: string|null}
     */
    public function pagination(): array
    {
        $page = ($this->listOrders)($this->query(null));

        return [
            'next' => $page->next?->encode(),
            'prev' => $page->prev?->encode(),
        ];
    }

    #[LiveAction]
    public function goTo(?string $cursor): void
    {
        $this->cursor = $cursor;
    }

    private function query(?\App\Application\Order\OrderCursor $cursor): ListOrdersQuery
    {
        $statuses = null === $this->status || '' === $this->status
            ? []
            : [OrderStatus::from($this->status)];

        return new ListOrdersQuery(
            null,
            $statuses,
            $this->moment($this->from),
            $this->moment($this->to),
            null === $cursor && null !== $this->cursor && '' !== $this->cursor
                ? \App\Application\Order\OrderCursor::decode($this->cursor)
                : $cursor,
            $this->limit,
        );
    }

    private function moment(?string $value): ?\DateTimeImmutable
    {
        if (null === $value || '' === $value) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }

    #[LiveAction]
    public function refresh(): void
    {
        $this->errorKey = null;
    }

    #[LiveAction]
    public function assign(string $orderId): void
    {
        $this->errorKey = null;

        try {
            ($this->assignCourier)(new AssignCourierCommand(
                $orderId,
                null,
                null,
                $this->author->dispatcher(),
            ));
        } catch (DomainExceptionInterface $exception) {
            $this->errorKey = 'problem.'.strtolower($exception->errorCode()).'.error';
        }
    }
}
