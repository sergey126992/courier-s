<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Заказы на доставку и история их статусов.
 *
 * Заказ хранит зафиксированные цену, валюту и разбивку (FR-ORD-103), адреса
 * и посылку — структурами `jsonb`, время — `timestamptz`. Номер выдаёт
 * последовательность базы (FR-ORD-105), код трекинга уникален и не связан
 * с номером (FR-ORD-106). История статусов — только для добавления,
 * с BRIN-индексом по времени (дешёвая выборка по свежим записям).
 */
final class Version20261122153000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Таблицы orders и order_status_history, последовательность номеров заказов';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE SEQUENCE order_number_seq START 1 INCREMENT 1');

        $this->addSql('CREATE TABLE orders (id UUID NOT NULL, number VARCHAR(16) NOT NULL, tracking_code VARCHAR(40) NOT NULL, status VARCHAR(20) NOT NULL, transport_type VARCHAR(20) NOT NULL, light_transport_kind VARCHAR(20) DEFAULT NULL, pickup_address JSONB NOT NULL, dropoff_address JSONB NOT NULL, parcel JSONB NOT NULL, price_amount BIGINT NOT NULL, price_currency VARCHAR(3) NOT NULL, price_breakdown JSONB NOT NULL, distance_km NUMERIC(8, 3) NOT NULL, eta_minutes INT NOT NULL, requested_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, cancelled_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, version INT DEFAULT 1 NOT NULL, sender_id UUID NOT NULL, zone_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_orders_number ON orders (number)');
        $this->addSql('CREATE UNIQUE INDEX uniq_orders_tracking_code ON orders (tracking_code)');
        $this->addSql('CREATE INDEX idx_orders_sender_created ON orders (sender_id, created_at)');
        $this->addSql('CREATE INDEX idx_orders_status_created ON orders (status, created_at)');
        $this->addSql('CREATE INDEX idx_orders_transport_status ON orders (transport_type, status)');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT fk_orders_sender FOREIGN KEY (sender_id) REFERENCES users (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT fk_orders_zone FOREIGN KEY (zone_id) REFERENCES zones (id) ON DELETE RESTRICT NOT DEFERRABLE');
        $this->addSql("ALTER TABLE orders ADD CONSTRAINT chk_orders_status CHECK (status IN ('created', 'assigned', 'accepted', 'picked_up', 'delivered', 'closed', 'cancelled', 'failed'))");
        $this->addSql("ALTER TABLE orders ADD CONSTRAINT chk_orders_transport CHECK (transport_type IN ('on_foot', 'light', 'car'))");
        $this->addSql("ALTER TABLE orders ADD CONSTRAINT chk_orders_light_kind CHECK (light_transport_kind IS NULL OR light_transport_kind IN ('bicycle', 'scooter', 'e_scooter', 'e_bike'))");
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_price CHECK (price_amount >= 0)');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_distance CHECK (distance_km > 0)');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_eta CHECK (eta_minutes > 0)');
        $this->addSql('ALTER TABLE orders ADD CONSTRAINT chk_orders_currency CHECK (price_currency ~ \'^[A-Z]{3}$\')');

        $this->addSql('CREATE TABLE order_status_history (id UUID NOT NULL, from_status VARCHAR(20) DEFAULT NULL, to_status VARCHAR(20) NOT NULL, reason TEXT DEFAULT NULL, occurred_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, order_id UUID NOT NULL, author_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_order_status_history_order_occurred ON order_status_history (order_id, occurred_at)');
        $this->addSql('CREATE INDEX idx_order_status_history_occurred_brin ON order_status_history USING brin (occurred_at)');
        $this->addSql('ALTER TABLE order_status_history ADD CONSTRAINT fk_order_status_history_order FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE order_status_history ADD CONSTRAINT fk_order_status_history_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql("ALTER TABLE order_status_history ADD CONSTRAINT chk_order_status_history_to CHECK (to_status IN ('created', 'assigned', 'accepted', 'picked_up', 'delivered', 'closed', 'cancelled', 'failed'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE order_status_history DROP CONSTRAINT chk_order_status_history_to');
        $this->addSql('ALTER TABLE order_status_history DROP CONSTRAINT fk_order_status_history_author');
        $this->addSql('ALTER TABLE order_status_history DROP CONSTRAINT fk_order_status_history_order');
        $this->addSql('DROP TABLE order_status_history');

        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_currency');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_eta');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_distance');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_price');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_light_kind');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_transport');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT chk_orders_status');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT fk_orders_zone');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT fk_orders_sender');
        $this->addSql('DROP TABLE orders');

        $this->addSql('DROP SEQUENCE order_number_seq');
    }
}
