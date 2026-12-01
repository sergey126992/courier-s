<?php

declare(strict_types=1);

namespace App\Tests\Functional\Dispatch;

use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderApiTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Этапы назначения и синхронизация заказа (FR-DSP-141…150, ЧТЗ 8.1).
 */
final class AssignmentStagesTest extends WebTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderApiTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itPassesAllStagesAndSyncsOrderStatus(): void
    {
        $client = static::createClient();
        [$token, $courierId, $assignmentId] = $this->assignment($client, 'stages-flow@example.com');

        $this->stage($client, $assignmentId, 'accept', $token);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('accepted', $this->decode($client)['data']['status']);
        self::assertSame('accepted', $this->decode($client)['data']['order_status']);

        $this->stage($client, $assignmentId, 'pickup', $token);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('picked_up', $this->decode($client)['data']['status']);
        self::assertSame('picked_up', $this->decode($client)['data']['order_status']);

        $this->stage($client, $assignmentId, 'deliver', $token);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('delivered', $this->decode($client)['data']['status']);
        self::assertSame('delivered', $this->decode($client)['data']['order_status']);
        self::assertSame(1, $this->orderHistoryCountByStatus('picked_up'));
        self::assertSame(1, $this->orderHistoryCountByStatus('delivered'));
    }

    #[Test]
    public function itRejectsRepeatedAndOutOfOrderStages(): void
    {
        $client = static::createClient();
        [$token, , $assignmentId] = $this->assignment($client, 'stages-repeat@example.com');

        $this->stage($client, $assignmentId, 'accept', $token);
        self::assertResponseStatusCodeSame(200);

        $this->stage($client, $assignmentId, 'accept', $token);
        self::assertResponseStatusCodeSame(409);
        $body = $this->decode($client);
        self::assertSame('ORDER_STATUS_TRANSITION_NOT_ALLOWED', $body['code']);
        self::assertSame('accepted', $body['errors'][0]['current_status']);

        // Этап через один тоже недопустим.
        $this->stage($client, $assignmentId, 'deliver', $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(1, $this->orderHistoryCountByStatus('accepted'));
    }

    #[Test]
    public function itRejectsStageOnCompletedAssignment(): void
    {
        $client = static::createClient();
        [$token, , $assignmentId] = $this->assignment($client, 'stages-completed@example.com');

        $this->stage($client, $assignmentId, 'accept', $token);
        $this->stage($client, $assignmentId, 'pickup', $token);
        $this->stage($client, $assignmentId, 'deliver', $token);
        self::assertResponseStatusCodeSame(200);

        $this->stage($client, $assignmentId, 'pickup', $token);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('ASSIGNMENT_NOT_ACTIVE', $this->decode($client)['code']);
    }

    #[Test]
    public function itFailsWithReasonAndRecordsItInHistory(): void
    {
        $client = static::createClient();
        [$token, , $assignmentId] = $this->assignment($client, 'stages-fail@example.com');

        $this->stage($client, $assignmentId, 'accept', $token);
        $this->stage($client, $assignmentId, 'pickup', $token);

        $this->stage($client, $assignmentId, 'fail', $token, []);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('VALIDATION_FAILED', $this->decode($client)['code']);

        $this->stage($client, $assignmentId, 'fail', $token, ['reason' => 'recipient_unavailable', 'comment' => 'Домофон не отвечает']);
        self::assertResponseStatusCodeSame(200);
        self::assertSame('failed', $this->decode($client)['data']['status']);
        self::assertSame('failed', $this->decode($client)['data']['order_status']);
        self::assertStringContainsString('recipient_unavailable: Домофон не отвечает', $this->lastOrderHistoryReason());
    }

    #[Test]
    public function itHidesForeignAssignment(): void
    {
        $client = static::createClient();
        [, , $assignmentId] = $this->assignment($client, 'stages-owner@example.com');
        $this->courierWithProfile('stages-stranger@example.com');
        $strangerToken = $this->login($client, 'stages-stranger@example.com');

        $this->stage($client, $assignmentId, 'accept', $strangerToken);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('ASSIGNMENT_NOT_FOUND', $this->decode($client)['code']);

        $client->request('GET', '/api/v1/assignments/'.$assignmentId, server: $this->authHeaders($strangerToken));
        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function itListsOwnAssignmentsWithActiveFirst(): void
    {
        $client = static::createClient();
        [$token, $courierId] = $this->assignment($client, 'stages-list@example.com');

        // Вторая попытка в истории: завершённое назначение по другому заказу.
        $olderOrder = $this->createOrderViaApi($client, $this->tokenFor($client, 'sender-history@example.com'));
        $this->activeAssignment((string) $olderOrder['id'], $courierId, 'delivered');

        $client->request('GET', '/api/v1/assignments?limit=1', server: $this->authHeaders($token));

        self::assertResponseStatusCodeSame(200);
        $body = $this->decode($client);
        // Активное назначение идёт первым, дальше — история по курсору.
        self::assertSame('assigned', $body['data'][0]['status']);
        self::assertSame(1, $body['pagination']['per_page']);
        self::assertContains('delivered', array_column($body['data'], 'status'));
    }

    /**
     * @return array{string, string, string}
     */
    private function assignment(KernelBrowser $client, string $email): array
    {
        $this->zone('center');
        $senderToken = $this->tokenFor($client, 'sender-'.$email);
        $order = $this->createOrderViaApi($client, $senderToken);

        $courierId = $this->courierWithProfile($email);
        $this->openShift($courierId, 'center');
        $this->activeAssignment((string) $order['id'], $courierId, 'assigned');

        // Назначение подразумевает, что заказ уже в статусе «назначен».
        $this->dispatchEntityManager()->getConnection()->executeStatement(
            "UPDATE orders SET status = 'assigned' WHERE id = :id",
            ['id' => (string) $order['id']],
        );

        $assignmentId = (string) $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM assignments WHERE order_id = :order AND courier_id = :courier',
            ['order' => (string) $order['id'], 'courier' => $courierId],
        );

        return [$this->login($client, $email), $courierId, $assignmentId];
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function stage(KernelBrowser $client, string $assignmentId, string $action, string $token, array $payload = []): void
    {
        $client->request(
            'POST',
            '/api/v1/assignments/'.$assignmentId.'/'.$action,
            server: $this->authHeaders($token),
            content: json_encode([] === $payload ? new \stdClass() : $payload, \JSON_THROW_ON_ERROR),
        );
    }

    private function orderHistoryCountByStatus(string $status): int
    {
        return (int) $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT count(*) FROM order_status_history WHERE to_status = :status',
            ['status' => $status],
        );
    }

    private function lastOrderHistoryReason(): string
    {
        return (string) $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT reason FROM order_status_history ORDER BY occurred_at DESC, id DESC LIMIT 1',
        );
    }
}
