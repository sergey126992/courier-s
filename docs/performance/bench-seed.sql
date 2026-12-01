-- Набор для замеров планов отчёта (пункт 29 плана).
-- Запускается в локальной базе: 
--   docker compose exec -T pgsql psql -U courier_s -d courier_s -v ON_ERROR_STOP=1 -f /tmp/bench-seed.sql
-- Удаляется обратным скриптом ench-cleanup.sql.

-- Набор для замеров планов (пункт 29): 100 000 заказов, вручения, смены.
INSERT INTO users (id, email, password, name, role, email_verified_at, token_version, created_at, updated_at)
VALUES ('b0000000-0000-4000-8000-000000000001', 'bench-sender@example.com', 'x', 'Bench Sender', 'sender', NOW(), 0, NOW(), NOW()),
       ('b0000000-0000-4000-8000-000000000002', 'bench-courier@example.com', 'x', 'Bench Courier', 'courier', NOW(), 0, NOW(), NOW())
ON CONFLICT (id) DO NOTHING;

INSERT INTO zones (id, code, name, boundary, base_fee_amount, currency, is_active, created_at, updated_at)
VALUES ('b0000000-0000-4000-8000-000000000003', 'bench-zone', 'Bench zone', '{"type":"Polygon","coordinates":[]}'::jsonb, 0, 'RUB', true, NOW(), NOW())
ON CONFLICT (id) DO NOTHING;

INSERT INTO courier_profiles (id, transport_type, light_transport_kind, is_active, created_at, updated_at, user_id)
VALUES ('b0000000-0000-4000-8000-000000000004', 'car', NULL, true, NOW(), NOW(), 'b0000000-0000-4000-8000-000000000002')
ON CONFLICT (id) DO NOTHING;

INSERT INTO orders (id, number, tracking_code, status, transport_type, light_transport_kind,
                    pickup_address, dropoff_address, parcel, price_amount, price_currency, price_breakdown,
                    distance_km, eta_minutes, requested_at, created_at, updated_at, cancelled_at, version,
                    sender_id, zone_id)
SELECT gen_random_uuid(),
       'B' || lpad(g::text, 9, '0'),
       'bench-' || g,
       CASE WHEN g % 7 = 0 THEN 'cancelled' WHEN g % 3 = 0 THEN 'delivered' ELSE 'created' END,
       (ARRAY['on_foot','light','car'])[1 + (g % 3)],
       NULL,
       '{"district":"A","street":"B","house":"1","latitude":55.75,"longitude":37.6}'::jsonb,
       '{"district":"A","street":"B","house":"2","latitude":55.76,"longitude":37.62}'::jsonb,
       '{"weight_grams":1000,"dimensions":{"length":10,"width":10,"height":10}}'::jsonb,
       10000 + (g % 500) * 100,
       'RUB',
       '[]'::jsonb,
       5.5,
       30 + (g % 40),
       timestamptz '2026-01-01 00:00:00+03' + (g || ' minutes')::interval,
       timestamptz '2026-01-01 00:00:00+03' + (g || ' minutes')::interval,
       timestamptz '2026-01-01 00:00:00+03' + (g || ' minutes')::interval,
       CASE WHEN g % 7 = 0 THEN timestamptz '2026-01-01 00:00:00+03' + ((g + 5) || ' minutes')::interval END,
       1,
       'b0000000-0000-4000-8000-000000000001',
       'b0000000-0000-4000-8000-000000000003'
FROM generate_series(1, 100000) g;

INSERT INTO order_status_history (id, from_status, to_status, reason, occurred_at, order_id, author_id)
SELECT gen_random_uuid(), 'picked_up', 'delivered', NULL, o.requested_at + interval '40 minutes', o.id,
       'b0000000-0000-4000-8000-000000000002'
FROM orders o WHERE o.status = 'delivered';

INSERT INTO assignments (id, status, strategy, distance_to_pickup_km, assigned_at, created_at, updated_at, order_id, courier_id)
SELECT gen_random_uuid(), 'delivered', 'nearest', 1.5, o.requested_at + interval '10 minutes',
       o.requested_at + interval '10 minutes', o.requested_at + interval '40 minutes', o.id,
       'b0000000-0000-4000-8000-000000000002'
FROM orders o WHERE o.status = 'delivered';

INSERT INTO courier_shifts (id, started_at, ended_at, created_at, updated_at, courier_id, zone_id)
SELECT gen_random_uuid(), ts, ts + interval '6 hours', ts, ts,
       'b0000000-0000-4000-8000-000000000002',
       'b0000000-0000-4000-8000-000000000003'
FROM (SELECT timestamptz '2026-01-01 00:00:00+03' + (g * interval '12 hours') AS ts FROM generate_series(0, 137) g) s;

ANALYZE orders;
ANALYZE order_status_history;
ANALYZE assignments;
ANALYZE courier_shifts;