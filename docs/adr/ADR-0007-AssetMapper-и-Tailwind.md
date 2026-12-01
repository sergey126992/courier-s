# ADR-0007. AssetMapper + Tailwind bundle без Node

- **Статус:** принято
- **Дата:** 2026-11-24
- **Этап:** S9 (пункт 30 плана)

## Контекст

Интерфейс собран из Twig-компонентов, LiveComponent, Stimulus-контроллеров и
Tailwind-стилей. Окружение проекта — только Docker: на машине разработчика нет
ни PHP, ни Node. Нужна сборка стилей и раздача JS без цепочки npm.

## Решение

1. Статика — AssetMapper (`config/packages/asset_mapper.yaml`,
   `missing_import_mode: strict` в dev/test).
2. JS-библиотеки лежат в `assets/vendor` (Stimulus, Turbo), контроллеры —
   `assets/controllers`, инициализация — `assets/stimulus_bootstrap.js`.
3. Tailwind собирается standalone-бинаря через `symfonycasts/tailwind-bundle`;
   версия зафиксирована в `config/packages/symfonycasts_tailwind.yaml`,
   сборка — `make assets` (`tailwind:build`), в CI — отдельный шаг.
4. Разметка компонентов использует токены из `assets/styles/app.css`
   (`bg-surface`, `text-ink`, `bg-status-*`), тексты — только ключи переводов.

## Альтернативы

1. **Vite + npm.** Отвергнуто: добавляет Node-цепочку и второй lock-файл, хотя
   JS в проекте минимален.
2. **Webpack Encore.** Отвергнуто: та же цена Node плюс конфигурация сборки,
   которая проекту не нужна.
3. **Tailwind через CDN.** Отвергнуто: нет сборки и purge, стили зависят от
   внешней сети; в CI нельзя проверить результат.
4. **Свой CSS без Tailwind.** Отвергнуто: библиотека компонентов и тёмная тема
   на токенах уже построены на утилитах Tailwind.

## Последствия

### Что получили

- Нет Node, npm и второго lock-файла; `docker compose` — единственное окружение.
- Стили собираются и в CI, и локально одной командой.

### Чем платим

- Standalone-бинарь Tailwind скачивается при сборке — нужен кэш и фиксированная
  версия (как в CI).
- Нет полноценного бандлера: вендорные файлы лежат в репозитории, а импорты
  ограничены возможностями AssetMapper.
- Ошибка пути в импорте ломает сборку (`missing_import_mode: strict`), что
  правильно, но требует дисциплины в путях.

## Ссылки

- `config/packages/asset_mapper.yaml`, `config/packages/symfonycasts_tailwind.yaml`
- `assets/`, `templates/components/ui`, `docs/components/ui/README.md`
- [../architecture.md](../architecture.md), [ADR-0001](ADR-0001-Каркас-Symfony-и-PostgreSQL.md)
