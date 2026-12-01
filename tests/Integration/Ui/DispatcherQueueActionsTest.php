<?php

declare(strict_types=1);

namespace App\Tests\Integration\Ui;

use App\Application\Dispatch\CurrentAuthor;
use App\Application\Order\OrderListItem;
use App\Domain\Identity\Role;
use App\Domain\Order\TransitionAuthor;
use App\Presentation\Twig\Component\DispatcherQueue;
use App\Tests\Support\Reporting\ReportDatasetTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Действия очереди диспетчера (пункты 30–31 плана).
 *
 * Компонент обязан: прочитать очередь read-моделью, выполнить сценарий
 * назначения и превратить доменную ошибку в ключ перевода. Успешное
 * назначение проверяют функциональные тесты API (`AssignOrderTest`): там
 * заказ создан настоящим сценарием, а не набором для чтения отчётов.
 */
final class DispatcherQueueActionsTest extends KernelTestCase
{
    use ReportDatasetTrait;

    #[Test]
    public function itReadsQueueAndSurfacesDomainErrors(): void
    {
        $this->seedReportDataset();
        self::bootKernel();
        $connection = $this->reportConnection();

        // Автора даёт порт, поэтому проверка не зависит от HTTP-сессии.
        self::getContainer()->set(CurrentAuthor::class, new class implements CurrentAuthor {
            public function dispatcher(): TransitionAuthor
            {
                return new TransitionAuthor('33333333-3333-4333-8333-333333333333', Role::Dispatcher);
            }

            public function sender(): TransitionAuthor
            {
                return new TransitionAuthor('33333333-3333-4333-8333-333333333333', Role::Sender);
            }
        });

        $component = self::getContainer()->get(DispatcherQueue::class);
        self::assertInstanceOf(DispatcherQueue::class, $component);

        $statuses = array_map(
            static fn (OrderListItem $item): string => $item->status->value,
            $component->orders(),
        );
        self::assertNotEmpty($statuses, 'Очередь читается read-моделью');
        self::assertContains('created', $statuses);

        // Заказ без валидного снимка цены домен не примет: компонент обязан
        // сообщить об этом ключом перевода, а не исключением.
        $component->assign(self::uuid('a7'));

        self::assertNotNull($component->errorKey, 'Ошибка сценария доходит до интерфейса');
        self::assertStringStartsWith('problem.', (string) $component->errorKey);
        self::assertSame(0, (int) $connection->fetchOne(
            'SELECT count(*) FROM assignments WHERE order_id = :id',
            ['id' => self::uuid('a7')],
        ));
    }
}
