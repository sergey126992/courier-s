<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\State\Order;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Application\Order\Port\OrderRepository;
use App\Domain\Geography\Address;
use App\Domain\Order\Exception\OrderNotFound;
use App\Domain\Order\Order;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Money;
use App\Domain\Security\Permission;
use App\Infrastructure\ApiPlatform\Resource\Order\OrderCardResource;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Карточка заказа для чтения владельцем (FR-ORD-131, ЧТЗ 8.1).
 *
 * Права проверяет тот же Voter, что и операции записи: отправитель видит свой
 * заказ, диспетчер и администратор — любой. Чужой заказ неотличим от
 * несуществующего, поэтому оба случая дают одинаковый 404 (FR-ORD-135).
 *
 * @implements ProviderInterface<OrderCardResource>
 */
final readonly class OrderCardProvider implements ProviderInterface
{
    public function __construct(
        private OrderRepository $orders,
        private AuthorizationCheckerInterface $access,
        private NormalizerInterface $normalizer,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): OrderCardResource
    {
        $id = (string) ($uriVariables['id'] ?? '');
        $order = $this->orders->findById($id);

        if (!$order instanceof Order || !$this->access->isGranted(Permission::ORDER_VIEW, $order)) {
            throw OrderNotFound::withId($id);
        }

        return $this->toResource($order);
    }

    private function toResource(Order $order): OrderCardResource
    {
        $trackingCode = $this->normalizer->normalize($order->trackingCode(), 'json');
        \assert(\is_string($trackingCode));

        return new OrderCardResource(
            $order->id(),
            $order->number()->value(),
            $trackingCode,
            $order->status()->value,
            $order->transport()->value,
            $order->lightTransportKind()?->value,
            $order->quote()->distance()->kilometers(),
            $order->quote()->etaMinutes(),
            $this->money($order->quote()->total()),
            array_map(
                fn (BreakdownLine $line): array => [
                    'code' => $line->code()->value,
                    'label' => $line->label(),
                    'amount' => $line->amount()->amount(),
                ],
                $order->quote()->lines(),
            ),
            $this->address($order->pickupAddress()),
            $this->address($order->dropoffAddress()),
            $order->requestedAt(),
            $order->createdAt(),
            $order->updatedAt(),
            $order->cancelledAt(),
        );
    }

    /**
     * @return array{amount: int, currency: string}
     */
    private function money(Money $money): array
    {
        $normalized = $this->normalizer->normalize($money, 'json');
        \assert(\is_array($normalized));

        return ['amount' => (int) $normalized['amount'], 'currency' => (string) $normalized['currency']];
    }

    /**
     * Адрес без служебных полей: только то, что клиент отправлял сам.
     *
     * @return array{district: string, street: string, house: string, coordinates: array<string, float>}
     */
    private function address(Address $address): array
    {
        $coordinates = $this->normalizer->normalize($address->coordinates(), 'json');
        \assert(\is_array($coordinates));

        return [
            'district' => $address->district(),
            'street' => $address->street(),
            'house' => $address->house(),
            'coordinates' => $coordinates,
        ];
    }
}
