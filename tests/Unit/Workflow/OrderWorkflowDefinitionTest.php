<?php

declare(strict_types=1);

namespace App\Tests\Unit\Workflow;

use App\Domain\Order\OrderStatus;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Конфигурация Workflow повторяет таблицу переходов домена.
 *
 * Правило «какая пара разрешена» описано дважды: в домене (инвариант) и в YAML
 * (маршрутизация и guards). Тест не даёт им разойтись.
 */
final class OrderWorkflowDefinitionTest extends KernelTestCase
{
    #[Test]
    public function itDeclaresEveryDomainStatusAsPlace(): void
    {
        self::bootKernel();

        $places = array_keys($this->workflow()->getDefinition()->getPlaces());
        $expected = array_map(static fn (OrderStatus $status): string => $status->value, OrderStatus::cases());

        sort($places);
        sort($expected);

        self::assertSame($expected, $places);
    }

    #[Test]
    public function itDeclaresExactlyTheDomainTransitions(): void
    {
        self::bootKernel();

        $declared = [];

        foreach ($this->workflow()->getDefinition()->getTransitions() as $transition) {
            foreach ($transition->getFroms() as $from) {
                foreach ($transition->getTos() as $to) {
                    $declared[] = $from.' → '.$to;
                }
            }
        }

        $expected = [];

        foreach (OrderStatus::cases() as $from) {
            foreach ($from->targets() as $to) {
                $expected[] = $from->value.' → '.$to->value;
            }
        }

        sort($declared);
        sort($expected);

        self::assertSame($expected, $declared, 'Конфигурация Workflow обязана совпадать с таблицей домена.');
    }

    private function workflow(): WorkflowInterface
    {
        $workflow = self::getContainer()->get('state_machine.order');
        self::assertInstanceOf(WorkflowInterface::class, $workflow);

        return $workflow;
    }
}
