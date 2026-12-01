<?php

declare(strict_types=1);

namespace App\Presentation\Twig\Component;

use App\Application\Dispatch\AssignCourier;
use App\Application\Dispatch\AssignCourierCommand;
use App\Application\Dispatch\CurrentAuthor;
use App\Application\Dispatch\FindCouriers;
use App\Application\Dispatch\ReassignCommand;
use App\Application\Dispatch\ReassignOrder;
use App\Application\Order\Port\OrderRepository;
use App\Application\Order\Port\OrderTimelineReader;
use App\Domain\Exception\DomainExceptionInterface;
use App\Domain\Order\Order;
use App\Domain\Order\TransitionAuthor;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\DefaultActionTrait;

/**
 * Карточка заказа для диспетчера: история статусов, кандидаты и действия.
 *
 * Компонент не содержит правил подбора и назначения: кандидатов возвращает
 * `FindCouriers`, назначение и переназначение выполняют сценарии пунктов 20 и 23.
 *
 * Шаблон читает `this.order`, `this.history`, `this.candidates`,
 * `this.candidatesLoaded` и `this.errorKey` до открытия вложенных компонентов
 * (`<twig:ui:card>`, `<twig:ui:scroll_area>`): внутри их блоков `this` указывает
 * на сам вложенный компонент, а не на карточку заказа.
 */
#[AsLiveComponent('OrderCard', template: 'components/order_card.html.twig')]
final class OrderCard
{
    use DefaultActionTrait;

    #[LiveProp]
    public string $orderId = '';

    /**
     * @var list<array{courier_id: string, transport: string, distance_km: float|null, assignments: int}>
     */
    public array $candidates = [];

    public ?string $errorKey = null;
    public bool $candidatesLoaded = false;

    public function __construct(
        private OrderRepository $orders,
        private OrderTimelineReader $timeline,
        private FindCouriers $findCouriers,
        private AssignCourier $assignCourier,
        private ReassignOrder $reassignOrder,
        private CurrentAuthor $author,
    ) {
    }

    public function order(): ?Order
    {
        return $this->orders->findById($this->orderId);
    }

    /**
     * @return list<array{from: string|null, to: string, occurred_at: string, reason: string|null}>
     */
    public function history(): array
    {
        return $this->timeline->read($this->orderId);
    }

    #[LiveAction]
    public function loadCandidates(): void
    {
        $this->errorKey = null;
        $this->candidatesLoaded = true;
        $order = $this->order();

        if (null === $order) {
            $this->errorKey = 'problem.order_not_found.error';

            return;
        }

        try {
            $selection = ($this->findCouriers)($order);
        } catch (DomainExceptionInterface $exception) {
            $this->errorKey = 'problem.'.strtolower($exception->errorCode()).'.error';

            return;
        }

        $this->candidates = array_map(
            static fn (\App\Domain\Dispatch\CourierCandidate $candidate): array => [
                'courier_id' => $candidate->courierId(),
                'transport' => $candidate->transport()->value,
                'distance_km' => $candidate->distanceToPickupKm,
                'assignments' => $candidate->assignmentsInShift,
            ],
            $selection->candidates,
        );
    }

    #[LiveAction]
    public function assign(?string $courierId = null): void
    {
        $this->run(fn (TransitionAuthor $author) => ($this->assignCourier)(new AssignCourierCommand(
            $this->orderId,
            $courierId,
            null,
            $author,
        )));
    }

    #[LiveAction]
    public function reassign(?string $courierId = null): void
    {
        $this->run(fn (TransitionAuthor $author) => ($this->reassignOrder)(new ReassignCommand(
            $this->orderId,
            $courierId,
            null,
            $author,
        )));
    }

    /**
     * @param callable(TransitionAuthor): mixed $action
     */
    private function run(callable $action): void
    {
        $this->errorKey = null;

        try {
            $action($this->author->dispatcher());
            $this->candidates = [];
            $this->candidatesLoaded = false;
        } catch (DomainExceptionInterface $exception) {
            $this->errorKey = 'problem.'.strtolower($exception->errorCode()).'.error';
        }
    }
}
