<?php

declare(strict_types=1);

namespace App\Tests\Support\Reporting;

use Doctrine\DBAL\Connection;

/**
 * Набор данных для проверки агрегатов отчёта.
 *
 * Строки пишутся напрямую в таблицы чтения: отчёт — это read-модель, и его
 * задача проверяется на точных числах, а не на побочных эффектах сценариев
 * создания заказа. Границы периода выбраны так, чтобы в один набор попали
 * все крайние случаи: ровно на левой границе, ровно на правой, до периода,
 * после периода, отмена, открытая смена и смена через левую границу.
 */
trait ReportDatasetTrait
{
    public const string PERIOD_FROM = '2026-11-01T00:00:00+03:00';
    public const string PERIOD_TO = '2026-12-01T00:00:00+03:00';

    private const string SENDER = '11111111-1111-4111-8111-111111111111';
    private const string COURIER_ONE = '22222222-2222-4222-8222-222222222222';
    private const string COURIER_TWO = '33333333-3333-4333-8333-333333333333';
    private const string COURIER_THREE = '44444444-4444-4444-8444-444444444444';
    private const string ZONE = '55555555-5555-4555-8555-555555555555';

    private function seedReportDataset(): void
    {
        $connection = $this->reportConnection();

        foreach ([
            [self::SENDER, 'report-sender@example.com', 'sender'],
            [self::COURIER_ONE, 'report-courier-1@example.com', 'courier'],
            [self::COURIER_TWO, 'report-courier-2@example.com', 'courier'],
            [self::COURIER_THREE, 'report-courier-3@example.com', 'courier'],
        ] as [$id, $email, $role]) {
            $connection->executeStatement(
                'INSERT INTO users (id, email, password, name, role, email_verified_at, token_version, created_at, updated_at)
                 VALUES (:id, :email, :password, :name, :role, NOW(), 0, NOW(), NOW())',
                ['id' => $id, 'email' => $email, 'password' => 'x', 'name' => $role, 'role' => $role],
            );
        }

        $connection->executeStatement(
            'INSERT INTO zones (id, code, name, boundary, base_fee_amount, currency, is_active, created_at, updated_at)
             VALUES (:id, :code, :name, CAST(:boundary AS jsonb), 0, :currency, true, NOW(), NOW())',
            ['id' => self::ZONE, 'code' => 'report-zone', 'name' => 'Зона отчёта', 'boundary' => '{"type":"Polygon","coordinates":[]}', 'currency' => 'RUB'],
        );

        // Заказ 1: создан и вручён в периоде, пеший, 10 000.
        $this->reportOrder('a1', 'on_foot', 10000, 30, '2026-11-02T10:00:00+03:00', 'delivered', null);
        $this->reportDelivery('a1', '2026-11-05T12:00:00+03:00', self::COURIER_ONE);

        // Заказ 2: создан и вручён в периоде, пеший, 20 000 — тот же курьер.
        $this->reportOrder('a2', 'on_foot', 20000, 50, '2026-11-03T10:00:00+03:00', 'delivered', null);
        $this->reportDelivery('a2', '2026-11-06T12:00:00+03:00', self::COURIER_ONE);

        // Заказ 3: создан и вручён в периоде, лёгкий, 30 000 — другой курьер.
        $this->reportOrder('a3', 'light', 30000, 40, '2026-11-04T10:00:00+03:00', 'delivered', null);
        $this->reportDelivery('a3', '2026-11-06T15:00:00+03:00', self::COURIER_TWO);

        // Заказ 4: создан в периоде, вручён после периода — в выручку не входит.
        $this->reportOrder('a4', 'car', 40000, 60, '2026-11-08T10:00:00+03:00', 'delivered', null);
        $this->reportDelivery('a4', '2026-12-02T12:00:00+03:00', self::COURIER_TWO);

        // Заказ 5: создан и отменён в периоде, автомобиль, 50 000.
        $this->reportOrder('a5', 'car', 50000, 20, '2026-11-09T10:00:00+03:00', 'cancelled', '2026-11-10T09:00:00+03:00');

        // Заказ 6: создан до периода, вручён в периоде — попадает в свой вид транспорта.
        $this->reportOrder('a6', 'light', 60000, 25, '2026-10-31T10:00:00+03:00', 'delivered', null);
        $this->reportDelivery('a6', '2026-11-07T12:00:00+03:00', self::COURIER_THREE);

        // Заказ 7: ровно на левой границе — включается.
        $this->reportOrder('a7', 'on_foot', 70000, 30, self::PERIOD_FROM, 'created', null);

        // Заказ 8: ровно на правой границе — не включается.
        $this->reportOrder('a8', 'on_foot', 80000, 30, self::PERIOD_TO, 'created', null);

        // Смены: открытая (обрезается правой границей), обычная и через левую границу.
        $this->reportShift('s1', self::COURIER_ONE, '2026-11-29T22:00:00+03:00', null);
        $this->reportShift('s2', self::COURIER_TWO, '2026-11-30T10:00:00+03:00', '2026-11-30T13:30:00+03:00');
        $this->reportShift('s3', self::COURIER_THREE, '2026-10-31T20:00:00+03:00', '2026-11-01T03:00:00+03:00');
    }

    /**
     * Заказ в состоянии, достаточном для чтения отчёта.
     */
    private function reportOrder(
        string $suffix,
        string $transport,
        int $priceMinor,
        int $etaMinutes,
        string $requestedAt,
        string $status,
        ?string $cancelledAt,
        string $currency = 'RUB',
    ): void {
        $id = self::uuid($suffix);

        $this->reportConnection()->executeStatement(
            'INSERT INTO orders (id, number, tracking_code, status, transport_type, light_transport_kind,
                                 pickup_address, dropoff_address, parcel, price_amount, price_currency,
                                 price_breakdown, distance_km, eta_minutes, requested_at,
                                 created_at, updated_at, cancelled_at, version, sender_id, zone_id)
             VALUES (:id, :number, :tracking, :status, :transport, NULL,
                     CAST(:pickup AS jsonb), CAST(:dropoff AS jsonb), CAST(:parcel AS jsonb),
                     :price, :currency, CAST(:breakdown AS jsonb), 5.0, :eta, CAST(:requested AS timestamptz),
                     CAST(:requested AS timestamptz), CAST(:requested AS timestamptz),
                     CAST(:cancelled AS timestamptz), 1, :sender, :zone)',
            [
                'id' => $id,
                'number' => 'CRG-2026-'.str_pad((string) (crc32($suffix) % 1000000), 6, '0', STR_PAD_LEFT),
                'tracking' => 'trk_'.str_pad(dechex(crc32($suffix)), 8, '0'),
                'status' => $status,
                'transport' => $transport,
                'pickup' => '{"district":"Тверской","street":"Тверская","house":"1","latitude":55.7558,"longitude":37.6173}',
                'dropoff' => '{"district":"Арбат","street":"Арбатская","house":"2","latitude":55.75,"longitude":37.6}',
                'parcel' => '{"weight_grams":1500,"dimensions":{"length":30,"width":20,"height":10}}',
                'price' => $priceMinor,
                'currency' => $currency,
                'breakdown' => '[]',
                'eta' => $etaMinutes,
                'requested' => $requestedAt,
                'cancelled' => $cancelledAt,
                'sender' => self::SENDER,
                'zone' => self::ZONE,
            ],
        );
    }

    /**
     * Вручение: закрытое назначение и запись истории о переходе в «delivered».
     */
    private function reportDelivery(string $suffix, string $deliveredAt, string $courierId): void
    {
        $orderId = self::uuid($suffix);

        $this->reportConnection()->executeStatement(
            'INSERT INTO assignments (id, status, strategy, distance_to_pickup_km, assigned_at, created_at, updated_at, order_id, courier_id)
             VALUES (:id, :status, :strategy, 1.5, CAST(:at AS timestamptz), CAST(:at AS timestamptz), CAST(:at AS timestamptz), :order_id, :courier_id)',
            [
                'id' => self::uuid($suffix.'-assignment'),
                'status' => 'delivered',
                'strategy' => 'nearest',
                'at' => $deliveredAt,
                'order_id' => $orderId,
                'courier_id' => $courierId,
            ],
        );

        $this->reportConnection()->executeStatement(
            'INSERT INTO order_status_history (id, from_status, to_status, reason, occurred_at, order_id, author_id)
             VALUES (:id, :from, :to, NULL, CAST(:at AS timestamptz), :order_id, :author)',
            [
                'id' => self::uuid($suffix.'-history'),
                'from' => 'picked_up',
                'to' => 'delivered',
                'at' => $deliveredAt,
                'order_id' => $orderId,
                'author' => $courierId,
            ],
        );
    }

    private function reportShift(string $suffix, string $courierId, string $startedAt, ?string $endedAt): void
    {
        $this->reportConnection()->executeStatement(
            'INSERT INTO courier_shifts (id, started_at, ended_at, created_at, updated_at, courier_id, zone_id)
             VALUES (:id, CAST(:started AS timestamptz), CAST(:ended AS timestamptz), CAST(:started AS timestamptz), CAST(:started AS timestamptz), :courier, :zone)',
            [
                'id' => self::uuid($suffix),
                'started' => $startedAt,
                'ended' => $endedAt,
                'courier' => $courierId,
                'zone' => self::ZONE,
            ],
        );
    }

    private function reportConnection(): Connection
    {
        $connection = self::getContainer()->get('doctrine')->getConnection();
        \assert($connection instanceof Connection);

        return $connection;
    }

    /**
     * Детерминированный UUID по короткому ключу набора.
     */
    private static function uuid(string $suffix): string
    {
        return \sprintf('aaaa%s-0000-4000-8000-000000000000', str_pad(substr(md5($suffix), 0, 4), 4, '0'));
    }
}
