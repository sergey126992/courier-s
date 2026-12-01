<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Schema;

use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;
use Doctrine\ORM\Tools\ToolEvents;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Объявляет ручные индексы PostgreSQL в схеме, которую строит Doctrine.
 *
 * `SchemaTool` собирает «идеальную» схему из маппинга и сравнивает её с базой.
 * Индексы, созданные миграцией вручную (частичный уникальный, ограничение
 * исключения, покрывающий и keyset), маппингом не выражаются, поэтому без
 * этого слушателя и `doctrine:schema:validate`, и `doctrine:migrations:diff`
 * предлагали бы их удалить. Слушатель добавляет их в генерируемую схему ровно
 * с теми именами и колонками, которые видит интроспектор базы.
 */
#[AutoconfigureTag('doctrine.event_listener', ['event' => ToolEvents::postGenerateSchema])]
final readonly class ManualSchemaIndexesListener
{
    /**
     * Предикат частичного индекса в том виде, в каком его нормализует PostgreSQL.
     */
    private const string ACTIVE_ASSIGNMENT_PREDICATE = "((status)::text = ANY ((ARRAY['assigned'::character varying, 'accepted'::character varying, 'picked_up'::character varying])::text[]))";

    public function __invoke(GenerateSchemaEventArgs $event): void
    {
        $schema = $event->getSchema();

        if (!$schema->hasTable('assignments')) {
            return;
        }

        // Один активный заказ на курьера (FR-DSP-134): частичная уникальность.
        $schema->getTable('assignments')->addUniqueIndex(
            ['courier_id'],
            'assignments_one_active_per_courier',
            ['where' => self::ACTIVE_ASSIGNMENT_PREDICATE],
        );

        // Ограничение исключения `courier_shifts_no_overlap` опирается на индекс
        // по курьеру; интроспектор базы видит именно его (FR-DSP-103).
        $schema->getTable('courier_shifts')->addIndex(['courier_id'], 'courier_shifts_no_overlap');

        // Покрывающий индекс очереди: интроспектор отдаёт ключи и включённые
        // колонки одним списком, поэтому объявление повторяет этот порядок.
        $schema->getTable('orders')->addIndex(
            ['status', 'created_at', 'transport_type', 'price_amount'],
            'orders_queue_covering',
        );

        // Keyset-пагинация списка отправителя (направление сортировки DBAL не сравнивает).
        $schema->getTable('orders')->addIndex(['sender_id', 'created_at', 'id'], 'orders_sender_keyset');

        // Индексы отчёта (пункт 29): покрывающие и частичные, маппингом не выражаются.
        // Включённые колонки интроспектор отдаёт одним списком с ключевыми,
        // предикат частичного индекса — в нормализованном виде PostgreSQL.
        $schema->getTable('orders')->addIndex(
            ['requested_at', 'transport_type', 'price_amount', 'price_currency', 'eta_minutes'],
            'orders_requested_covering',
        );
        $schema->getTable('orders')->addIndex(
            ['cancelled_at', 'price_currency'],
            'orders_cancelled_at_covering',
            [],
            ['where' => '(cancelled_at IS NOT NULL)'],
        );
        $schema->getTable('order_status_history')->addIndex(
            ['occurred_at', 'order_id'],
            'order_status_history_delivered_covering',
            [],
            ['where' => "((to_status)::text = 'delivered'::text)"],
        );
        $schema->getTable('assignments')->addIndex(
            ['order_id', 'courier_id'],
            'assignments_delivered_covering',
            [],
            ['where' => "((status)::text = 'delivered'::text)"],
        );
    }
}
