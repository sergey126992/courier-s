# Библиотека элементов интерфейса

Компоненты живут в `src/Presentation/Twig/Component/` и `templates/components/ui/*.twig`.
Цвета берутся только из токенов `assets/styles/app.css` (`bg-surface`, `text-ink`,
`border-line`, `bg-status-*`), поэтому обе темы работают без правок разметки.
Тексты — ключи переводов (`|trans`), ни одной строки в шаблоне.

## Токены

| Роль | Переменная | Где использовать |
|---|---|---|
| Фон страницы | `--ui-bg` | `bg-bg` |
| Поверхность | `--ui-surface` | `bg-surface` |
| Текст | `--ui-ink` / `--ui-ink-muted` | `text-ink`, `text-ink-muted` |
| Граница | `--ui-line` / `--ui-line-strong` | `border-line`, `border-line-strong` |
| Акцент | `--ui-accent`, `--ui-accent-ink`, `--ui-accent-soft` | `bg-accent`, `text-accent-ink`, `hover:bg-accent-soft` |
| Фокус | `--ui-focus` | `:focus-visible` в `@layer base` |
| Статусы | `--ui-status-*` | `bg-status-delivered-soft`, `text-status-delivered` |
| Семантика | `--ui-success/-warning/-danger/-info` (+ `-soft`) | уведомления |

Тёмная тема — атрибут `data-theme="dark"` на `<html>` (Stimulus-контроллер `theme`,
выбор в `localStorage`).

## Компоненты

| Компонент | Props | Слоты/варианты | Ограничения |
|---|---|---|---|
| `ui:button` | `variant` (primary/secondary/ghost/danger), `type`, `size` (sm/md/lg), `block`, `disabled`, `labelKey` | `content` вместо `labelKey` | Иконки не входят в набор |
| `ui:field` | `labelKey`, `name`, `hintKey`, `error`, `required` | `content` — контрол | Подпись всегда связана через `for`; ошибка — `role="alert"` |
| `ui:input` | `name`, `type`, `id`, `value`, `placeholderKey`, `ariaLabelKey`, `describedBy`, `required`, `invalid` | — | Без `ariaLabelKey` поле обязано быть внутри `ui:field` |
| `ui:select` | `name`, `value`, `options` (значение → ключ перевода), `ariaLabelKey`, `required`, `invalid` | — | Мультивыбора нет |
| `ui:textarea` | `name`, `value`, `rows`, `ariaLabelKey`, `required` | — | — |
| `ui:checkbox` | `name`, `labelKey`, `value`, `checked`, `disabled` | — | Только одиночный флажок |
| `ui:modal` | `id`, `titleKey`, `size` (sm/md/lg), `open` | `content` | Размер фиксирован, прокрутка — только внутри `ui:scroll_area` |
| `ui:card` | `titleKey`, `muted` | `content`, `header` | — |
| `ui:status_badge` | `status` | — | Ключ перевода `order_status.<status>` |
| `ui:empty_state` | `titleKey`, `descriptionKey` | — | — |
| `ui:pagination` | `prevUrl`, `nextUrl`, `limit` | — | Только курсорная пагинация |
| `ui:scroll_area` | `maxHeight` (sm/md/lg), `ariaLabelKey` | `content` | Единственный разрешённый способ прокрутки |
| `ui:alert` | `tone` (info/success/warning/danger), `titleKey`, `messageKey`, `live` | — | `aria-live` обязателен |
| `ui:loading` | `labelKey`, `size` | — | `role="status"` |
| `ui:tabs` | `tabs` (key + labelKey), `active` | панели рисует страница | Переключение — Stimulus `tabs` |

## Экраны

| Экран | Маршруты | Карточка |
|---|---|---|
| Журнал уведомлений сервиса (только `REPORT_VIEW`) | `GET /admin/notifications`, `POST /admin/notifications/{id}/retry` | `NotificationJournal.md` (каноническая карточка — `.github/components/ui/NotificationJournal.md`) |

## Живые компоненты

| Компонент | Данные | Действия |
|---|---|---|
| `DispatcherQueue` | read-модель `ListOrders` | `assign` (сценарий `AssignCourier`), `refresh` |
| `OrderCard` | `OrderRepository`, `OrderTimelineReader`, `FindCouriers` | `loadCandidates`, `assign`, `reassign` |
| `NotificationPreferences` | порт `NotificationPreferences` (`GET/PATCH /api/v1/preferences` сервиса оповещений) и порт `NotificationChannelBindings` | `toggleChannel`, `save`, `startTelegram`, `refresh` |
| `AddressAutocomplete` | порт `AddressDirectory` (заглушка, TODO пункт 32) | `search`, `choose(value)` |

Правила подбора, статусов и прав живут в домене и приложении: компоненты только
вызывают сценарии и читают read-модели.

## Stimulus-контроллеры

`theme` (переключение и сохранение темы), `modal` (фокус-ловушка, Escape),
`autocomplete` (стрелки/Enter/Escape), `tabs` (стрелки, `aria-selected`).

## Проверки

- `php bin/console lint:twig templates` — синтаксис шаблонов;
- `tests/Functional/Ui/ComponentLibraryTest` — рендер витрины `/ui` и доступность;
- `tests/Arch/Ui/TemplatePolicyTest` — нет hex/rgb/палитры Tailwind и литеральных
  текстов в шаблонах интерфейса (письма исключены до этапа оповещений).