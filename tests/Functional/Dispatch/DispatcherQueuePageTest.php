<?php

declare(strict_types=1);

namespace App\Tests\Functional\Dispatch;

use App\Domain\Identity\Role;
use App\Presentation\Twig\Component\DispatcherQueue;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Экран очереди диспетчера (пункт 32, фаза 4).
 *
 * Доступ закрыт для остальных ролей, очередь читается read-моделью, а
 * пагинация курсорная: вторая страница не пересекается с первой.
 */
final class DispatcherQueuePageTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itForbidsSender(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'queue-sender@example.com', Role::Sender);

        $client->request('GET', '/dispatcher/queue');

        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function itRendersQueueWithFilters(): void
    {
        $client = static::createClient();
        $senderId = $this->actor('queue-owner@example.com', Role::Sender);
        $this->signIn($client, 'queue-dispatcher@example.com', Role::Dispatcher);
        $this->zone('center');
        $this->createOrder($senderId);

        $crawler = $client->request('GET', '/dispatcher/queue');

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Очередь заказов', $html);
        self::assertStringContainsString('С даты', $html);
        self::assertStringContainsString('По дату', $html);
        self::assertStringContainsString('data-model="status"', $html);

        // Тело карточки заказа (`<twig:ui:card>…</twig:ui:card>`) обязано быть
        // разметкой внутри карточки, а не значением HTML-атрибута `content`.
        $details = $crawler->filter('dl');
        self::assertGreaterThan(0, $details->count(), 'Тело карточки заказа отрисовано');
        self::assertStringContainsString('Номер', $details->first()->text());
        self::assertStringContainsString('Транспорт', $details->first()->text());

        $card = $details->first()->closest('section');
        self::assertNotNull($card, 'Карточка заказа — секция');
        self::assertSame(1, $card->filter('h2')->count(), 'У карточки один заголовок');
        self::assertStringContainsString('Карточка заказа', $card->filter('h2')->text());

        // История статусов внутри карточки — тоже тело блока прокрутки.
        $region = $card->filter('[role="region"]');
        self::assertSame(1, $region->count(), 'Область истории отрисована');
        self::assertNull($region->attr('content'), 'Содержимое не уходит в атрибут');
        self::assertStringNotContainsString('content="&lt;', $html, 'Содержимое не уходит в атрибут');
    }

    #[Test]
    public function itPaginatesWithoutOverlap(): void
    {
        $client = static::createClient();
        $senderId = $this->actor('queue-many@example.com', Role::Sender);
        $this->signIn($client, 'queue-pages@example.com', Role::Dispatcher);
        $this->zone('center');

        for ($index = 0; $index < 11; ++$index) {
            $this->createOrder($senderId);
        }

        $component = self::getContainer()->get(DispatcherQueue::class);
        self::assertInstanceOf(DispatcherQueue::class, $component);

        $first = array_map(static fn ($item): string => $item->id, $component->orders());
        self::assertCount(10, $first, 'Первая страница ограничена лимитом');

        $pagination = $component->pagination();
        self::assertNotNull($pagination['next'], 'Курсор следующей страницы существует');

        $component->cursor = $pagination['next'];
        $second = array_map(static fn ($item): string => $item->id, $component->orders());

        self::assertNotEmpty($second);
        self::assertSame([], array_intersect($first, $second), 'Страницы не пересекаются');
    }

    private function signIn(KernelBrowser $client, string $email, Role $role): string
    {
        $userId = $this->actor($email, $role);

        $user = self::getContainer()->get('doctrine')->getManager()
            ->getRepository(\App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord::class)
            ->find($userId);
        self::assertNotNull($user);

        $client->loginUser($user);

        return $userId;
    }
}
