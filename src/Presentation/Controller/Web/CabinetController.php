<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web;

use App\Application\Identity\ReadProfile;
use App\Application\Identity\UpdateProfile;
use App\Application\Notifications\Port\NotificationDeliveryReader;
use App\Application\Order\CancelOrder;
use App\Application\Order\CreateOrder;
use App\Application\Order\CreateOrderCommand;
use App\Application\Order\ListOrders;
use App\Application\Order\ListOrdersQuery;
use App\Application\Order\OrderCursor;
use App\Application\Order\Port\OrderRepository;
use App\Application\Order\Port\OrderTimelineReader;
use App\Application\Pricing\EstimateDelivery;
use App\Application\Tracking\ReadOrderTracking;
use App\Domain\Exception\DomainExceptionInterface;
use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Order\Order;
use App\Domain\Order\OrderStatus;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\Parcel;
use App\Domain\Security\Permission;
use App\Presentation\Form\Cabinet\CreateOrderFormData;
use App\Presentation\Form\Cabinet\CreateOrderFormType;
use App\Presentation\Form\Cabinet\EstimateFormData;
use App\Presentation\Form\Cabinet\EstimateFormType;
use App\Presentation\Form\Cabinet\ProfileFormData;
use App\Presentation\Form\Cabinet\ProfileFormType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Кабинет отправителя: список, карточка, расчёт и создание заказа (пункт 32).
 *
 * Страницы не считают и не решают сами: список приходит read-моделью
 * `ListOrders`, история — портом `OrderTimelineReader`, расчёт и создание
 * выполняют сценарии. Чужой заказ неотличим от несуществующего.
 */
final class CabinetController extends AbstractController
{
    private const string IDEMPOTENCY_KEY = 'cabinet_order_form_key';
    private const string CREATED_ORDERS = 'cabinet_orders_created';

    public function __construct(
        private readonly ListOrders $listOrders,
        private readonly OrderRepository $orders,
        private readonly OrderTimelineReader $timeline,
        private readonly CancelOrder $cancelOrder,
        private readonly EstimateDelivery $estimateDelivery,
        private readonly CreateOrder $createOrder,
        private readonly ReadOrderTracking $tracking,
        private readonly ReadProfile $readProfile,
        private readonly UpdateProfile $updateProfile,
        private readonly \App\Application\Dispatch\CurrentAuthor $author,
        private readonly NotificationDeliveryReader $deliveries,
    ) {
    }

    #[Route('/cabinet', name: 'app_cabinet_orders', methods: ['GET'])]
    #[IsGranted(Permission::ORDER_VIEW)]
    public function index(#[CurrentUser] UserInterface $user, Request $request): Response
    {
        $status = (string) $request->query->get('status', '');
        $cursor = (string) $request->query->get('cursor', '');

        $page = ($this->listOrders)(new ListOrdersQuery(
            $user->getUserIdentifier(),
            '' === $status ? [] : [OrderStatus::from($status)],
            $this->moment($request->query->get('from')),
            $this->moment($request->query->get('to')),
            '' === $cursor ? null : OrderCursor::decode($cursor),
            10,
        ));

        return $this->render('cabinet/orders.html.twig', [
            'page' => $page,
            'status' => $status,
            'from' => (string) $request->query->get('from', ''),
            'to' => (string) $request->query->get('to', ''),
            'nextCursor' => $page->next?->encode(),
            'prevCursor' => $page->prev?->encode(),
        ]);
    }

    #[Route('/cabinet/estimate', name: 'app_cabinet_estimate', methods: ['GET', 'POST'])]
    #[IsGranted(Permission::ORDER_VIEW)]
    public function estimate(Request $request): Response
    {
        $data = new EstimateFormData();
        $form = $this->createForm(EstimateFormType::class, $data);
        $form->handleRequest($request);

        $quote = null;
        $errorKey = null;

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $quote = ($this->estimateDelivery)($this->estimateInput($data));
            } catch (DomainExceptionInterface $exception) {
                $errorKey = 'problem.'.strtolower($exception->errorCode()).'.error';
            }
        }

        return $this->render('cabinet/estimate.html.twig', [
            'form' => $form,
            'quote' => $quote,
            'errorKey' => $errorKey,
        ]);
    }

    #[Route('/cabinet/orders/new', name: 'app_cabinet_order_new', methods: ['GET', 'POST'])]
    #[IsGranted(Permission::ORDER_CREATE)]
    public function create(#[CurrentUser] UserInterface $user, Request $request): Response
    {
        $session = $request->getSession();
        $key = (string) $session->get(self::IDEMPOTENCY_KEY, '');

        if ('' === $key) {
            $key = Uuid::v7()->toRfc4122();
            $session->set(self::IDEMPOTENCY_KEY, $key);
        }

        // Повторная отправка той же формы ведёт на уже созданный заказ.
        $created = $session->get(self::CREATED_ORDERS, []);
        $created = \is_array($created) ? $created : [];

        // Повтор именно отправки формы: обычный GET открывает новую форму.
        if ($request->isMethod('POST') && isset($created[$key]) && \is_string($created[$key])) {
            return $this->redirectToRoute('app_cabinet_order', ['id' => $created[$key]]);
        }

        $data = new CreateOrderFormData();
        $form = $this->createForm(CreateOrderFormType::class, $data, ['idempotency_key' => $key]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array<string, mixed> $raw */
            $raw = (array) $request->request->all('create_order_form');

            if (($raw['_idempotency_key'] ?? '') !== $key) {
                $this->addFlash('error', 'error.cabinet.form_expired');

                return $this->redirectToRoute('app_cabinet_order_new');
            }

            try {
                $order = ($this->createOrder)($this->createCommand($user, $data));
                $created[$key] = $order->id();
                $session->set(self::CREATED_ORDERS, $created);

                return $this->redirectToRoute('app_cabinet_order', ['id' => $order->id()]);
            } catch (DomainExceptionInterface $exception) {
                $this->addFlash('error', 'problem.'.strtolower($exception->errorCode()).'.error');
            }
        }

        return $this->render('cabinet/new.html.twig', [
            'form' => $form,
            'idempotencyKey' => $key,
        ]);
    }

    #[Route('/cabinet/orders/{id}', name: 'app_cabinet_order', methods: ['GET', 'POST'])]
    #[IsGranted(Permission::ORDER_VIEW)]
    public function show(#[CurrentUser] UserInterface $user, string $id, Request $request): Response
    {
        $order = $this->ownedOrder($user, $id);

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('cancel-order', (string) $request->request->get('_token'))) {
                throw new NotFoundHttpException();
            }

            try {
                ($this->cancelOrder)($id, $this->author->sender());
                $this->addFlash('success', 'cabinet.order.cancelled');
            } catch (DomainExceptionInterface $exception) {
                $this->addFlash('error', 'problem.'.strtolower($exception->errorCode()).'.error');
            }

            return $this->redirectToRoute('app_cabinet_order', ['id' => $id]);
        }

        return $this->render('cabinet/order.html.twig', [
            'order' => $order,
            'history' => $this->timeline->read($id),
            'delivery' => $this->deliveries->latestForOrder($id),
            'canCancel' => \in_array($order->status(), [OrderStatus::Created, OrderStatus::Assigned, OrderStatus::Accepted], true),
        ]);
    }

    #[Route('/cabinet/orders/{id}/tracking', name: 'app_cabinet_tracking', methods: ['GET'])]
    #[IsGranted(Permission::ORDER_VIEW)]
    public function tracking(#[CurrentUser] UserInterface $user, string $id): Response
    {
        $order = $this->ownedOrder($user, $id);

        // Пока назначения нет, читать трекинг нечего: лента показывается пустой.
        $view = null;

        try {
            $view = ($this->tracking)($id, null, 50);
        } catch (\Throwable) {
            $view = null;
        }

        return $this->render('cabinet/tracking.html.twig', [
            'order' => $order,
            'view' => $view,
        ]);
    }

    // Достаточно аутентификации: страница редактирует только свой профиль.
    #[Route('/cabinet/profile', name: 'app_cabinet_profile', methods: ['GET', 'POST'])]
    public function profile(#[CurrentUser] UserInterface $user, Request $request): Response
    {
        $profile = ($this->readProfile)($user->getUserIdentifier());

        $data = new ProfileFormData();
        $data->name = $profile->name;
        $data->phone = $profile->phone;
        $data->company = $profile->company;

        $form = $this->createForm(ProfileFormType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            ($this->updateProfile)(
                $user->getUserIdentifier(),
                (string) $data->name,
                $data->phone,
                $data->company,
                $profile->defaultAddress,
            );

            $this->addFlash('success', 'cabinet.profile.saved');

            return $this->redirectToRoute('app_cabinet_profile');
        }

        return $this->render('cabinet/profile.html.twig', [
            'form' => $form,
            'profile' => $profile,
        ]);
    }

    private function estimateInput(EstimateFormData $data): EstimateInput
    {
        \assert(null !== $data->distanceKm && null !== $data->weightGrams);
        \assert(null !== $data->lengthCm && null !== $data->widthCm && null !== $data->heightCm);

        return new EstimateInput(
            TransportType::from((string) $data->transport),
            null === $data->lightTransportKind ? null : LightTransportKind::from($data->lightTransportKind),
            Distance::fromKilometers($data->distanceKm),
            new Parcel($data->weightGrams, $data->lengthCm, $data->widthCm, $data->heightCm),
            new \DateTimeImmutable(),
            $data->isPaidParking,
        );
    }

    private function createCommand(UserInterface $user, CreateOrderFormData $data): CreateOrderCommand
    {
        \assert(null !== $data->pickupLatitude && null !== $data->pickupLongitude);
        \assert(null !== $data->dropoffLatitude && null !== $data->dropoffLongitude);
        \assert(null !== $data->weightGrams);
        \assert(null !== $data->lengthCm && null !== $data->widthCm && null !== $data->heightCm);

        return new CreateOrderCommand(
            $user->getUserIdentifier(),
            new Address((string) $data->pickupDistrict, (string) $data->pickupStreet, (string) $data->pickupHouse, new Coordinates($data->pickupLatitude, $data->pickupLongitude)),
            new Address((string) $data->dropoffDistrict, (string) $data->dropoffStreet, (string) $data->dropoffHouse, new Coordinates($data->dropoffLatitude, $data->dropoffLongitude)),
            new Parcel($data->weightGrams, $data->lengthCm, $data->widthCm, $data->heightCm),
            TransportType::from((string) $data->transport),
            null === $data->lightTransportKind ? null : LightTransportKind::from($data->lightTransportKind),
            new \DateTimeImmutable(),
            $data->isPaidParking,
        );
    }

    private function ownedOrder(UserInterface $user, string $id): Order
    {
        $order = $this->orders->findById($id);

        if (null === $order || $order->senderId() !== $user->getUserIdentifier()) {
            throw new NotFoundHttpException();
        }

        return $order;
    }

    private function moment(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_string($value) || '' === $value) {
            return null;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
