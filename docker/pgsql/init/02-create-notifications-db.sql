-- Роль и базы сервиса оповещений (профиль notifications-s).
-- Отдельная роль нужна, чтобы доступ к данным монолита был закрыт на уровне прав.
-- Скрипт выполняется только при инициализации пустого тома pgdata.
CREATE ROLE notifications LOGIN PASSWORD 'notifications';

CREATE DATABASE notifications OWNER notifications;
CREATE DATABASE notifications_testing OWNER notifications;

-- Роль сервиса не подключается к базам монолита: соединение закрыто для PUBLIC
-- и оставлено только владельцу роли courier_s.
REVOKE ALL ON DATABASE courier_s FROM PUBLIC;
REVOKE ALL ON DATABASE courier_s_test FROM PUBLIC;
GRANT CONNECT, TEMPORARY ON DATABASE courier_s TO courier_s;
GRANT CONNECT, TEMPORARY ON DATABASE courier_s_test TO courier_s;
