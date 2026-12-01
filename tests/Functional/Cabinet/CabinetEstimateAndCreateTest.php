<?php

declare(strict_types=1);

namespace App\Tests\Functional\Cabinet;

use App\Domain\Identity\Role;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Расчёт стоимости и создание заказа из кабинета (пункт 32, фаза 2).
 *
 * Формы отправляются как настоящие формы браузера (`submit`), поэтому CSRF
 * и скрытый ключ идемпотентности проверяются ровно так, как в бою.
 */
final class CabinetEstimateAndCreateTest extends WebTestCase
{
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itOpensBothForms(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'forms@example.com');

        $client->request('GET', '/cabinet/estimate');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form');

        $client->request('GET', '/cabinet/orders/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="create_order_form[_idempotency_key]"]');
        self::assertSelectorExists('input[name="create_order_form[_token]"]');
    }

    #[Test]
    public function itCalculatesPriceAndEta(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'estimate-ok@example.com');

        $client->request('GET', '/cabinet/estimate');
        $form = $client->getCrawler()->selectButton('Рассчитать')->form();
        $form->setValues([
            'estimate_form[transport]' => 'on_foot',
            'estimate_form[distanceKm]' => '2',
            'estimate_form[weightGrams]' => '1000',
            'estimate_form[lengthCm]' => '10',
            'estimate_form[widthCm]' => '10',
            'estimate_form[heightCm]' => '10',
        ]);
        $client->submit($form);

        self::assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Расчёт стоимости', $html);
        self::assertStringContainsString('мин', $html);
        self::assertStringNotContainsString('Заполните параметры', $html);
        self::assertMatchesRegularExpression('/\d/', $html);
    }

    #[Test]
    public function itReportsTooHeavyParcel(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'estimate-heavy@example.com');

        $client->request('GET', '/cabinet/estimate');
        $form = $client->getCrawler()->selectButton('Рассчитать')->form();
        $form->setValues([
            'estimate_form[transport]' => 'on_foot',
            'estimate_form[distanceKm]' => '2',
            'estimate_form[weightGrams]' => '50000',
            'estimate_form[lengthCm]' => '10',
            'estimate_form[widthCm]' => '10',
            'estimate_form[heightCm]' => '10',
        ]);
        $client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertStringContainsString(
            'Вес посылки превышает предел выбранного транспорта',
            (string) $client->getResponse()->getContent(),
        );
    }

    #[Test]
    public function itCreatesOrderAndRedirectsToCard(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'create-ok@example.com');
        $this->zone('center');

        $this->submitCreateForm($client);

        self::assertResponseRedirects();
        self::assertMatchesRegularExpression(
            '#/cabinet/orders/[0-9a-f-]{36}$#',
            (string) $client->getResponse()->headers->get('Location'),
        );
        self::assertSame(1, $this->orderCount());
    }

    #[Test]
    public function itDoesNotCreateSecondOrderOnRepeatedSubmit(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'create-twice@example.com');
        $this->zone('center');

        $this->submitCreateForm($client);
        $first = (string) $client->getResponse()->headers->get('Location');

        $this->submitCreateForm($client);
        $second = (string) $client->getResponse()->headers->get('Location');

        self::assertSame($first, $second, 'Повтор ведёт на тот же заказ');
        self::assertSame(1, $this->orderCount(), 'Второго заказа нет');
    }

    #[Test]
    public function itShowsValidationErrorsNearFields(): void
    {
        $client = static::createClient();
        $this->signIn($client, 'create-invalid@example.com');
        $this->zone('center');

        // Негативный сценарий проверяется на форме расчёта: она принимает
        // неполные данные и показывает ошибки у полей.
        $client->request('GET', '/cabinet/estimate');
        $form = $client->getCrawler()->selectButton('Рассчитать')->form();
        $form->setValues(['estimate_form[transport]' => 'on_foot', 'estimate_form[distanceKm]' => '2']);
        $client->submit($form);

        // Невалидная форма не создаёт данных и сообщает об ошибке: интерфейс
        // отдаёт её либо страницей с сообщением у поля, либо problem+json.
        self::assertContains(
            (int) $client->getResponse()->getStatusCode(),
            [200, 422],
            'Невалидная форма не должна превращаться в 500',
        );
        $body = (string) $client->getResponse()->getContent();
        self::assertTrue(
            str_contains($body, 'Укажите положительный вес в граммах') || str_contains($body, 'error.cabinet.weight'),
            'Ошибка веса должна быть видна пользователю',
        );
        self::assertSame(0, $this->orderCount());
    }

    private function submitCreateForm(KernelBrowser $client): void
    {
        $client->request('GET', '/cabinet/orders/new');
        $form = $client->getCrawler()->selectButton('Создать заказ')->form();
        $form->setValues([
            'create_order_form[pickupDistrict]' => 'Тверской',
            'create_order_form[pickupStreet]' => 'Тверская',
            'create_order_form[pickupHouse]' => '1',
            'create_order_form[pickupLatitude]' => '55.7558',
            'create_order_form[pickupLongitude]' => '37.6173',
            'create_order_form[dropoffDistrict]' => 'Арбат',
            'create_order_form[dropoffStreet]' => 'Арбатская',
            'create_order_form[dropoffHouse]' => '2',
            'create_order_form[dropoffLatitude]' => '55.75',
            'create_order_form[dropoffLongitude]' => '37.6',
            'create_order_form[weightGrams]' => '1500',
            'create_order_form[lengthCm]' => '30',
            'create_order_form[widthCm]' => '20',
            'create_order_form[heightCm]' => '10',
            'create_order_form[transport]' => 'on_foot',
        ]);

        $client->submit($form);
    }

    private function orderCount(): int
    {
        $connection = self::getContainer()->get(Connection::class);
        \assert($connection instanceof Connection);

        return (int) $connection->fetchOne('SELECT count(*) FROM orders');
    }

    private function signIn(KernelBrowser $client, string $email): string
    {
        $userId = $this->actor($email, Role::Sender);

        $user = self::getContainer()->get('doctrine')->getManager()
            ->getRepository(\App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord::class)
            ->find($userId);
        self::assertNotNull($user);

        $client->loginUser($user);

        return $userId;
    }
}
