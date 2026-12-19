# Liga KG — платформа футбольных лиг

Мультилиговый сайт для местных лиг (первая — Кемин-лига). Mobile-first: и публичный сайт, и админка рассчитаны на телефон.

```
backend/   Symfony 8.1 (PHP 8.4) + API Platform 4, PostgreSQL 16 — только API
frontend/  Next.js 16 (App Router, SSR) — публичный сайт /{lang}/{league} и админка /{lang}/admin
docker/    конфиг nginx
compose.yaml  PostgreSQL, Redis, PHP-FPM, Mercure, Next.js, nginx
```

## Локальный запуск

```bash
# backend
cd backend
composer install
php bin/console lexik:jwt:generate-keypair
# DATABASE_URL в .env.local, по умолчанию postgresql://app:app@127.0.0.1:5432/liga
php bin/console doctrine:migrations:migrate -n
php bin/console doctrine:fixtures:load -n   # демо: root/root (суперадмин), kemin/kemin (админ лиги)
php -S 127.0.0.1:8000 -t public   # нужен PHP 8.4 (Symfony 8.1)

# frontend
cd frontend
npm install
npm run dev     # http://localhost:3000, /api проксируется на API_INTERNAL_URL (по умолчанию 127.0.0.1:8000)
```

Учётки без UI: `bin/console app:user:create <login> <password> [--super] [--league=kemin]`.

Тесты: `cd backend && php bin/phpunit` (нужна БД `liga_test`: `bin/console doctrine:migrations:migrate -n --env=test`).

OpenAPI: `GET /api/docs` (HTML) или `bin/console api:openapi:export`.

## Прод (VPS)

```bash
cp .env.example .env   # заполнить секреты
docker compose up -d --build
docker compose run --rm php bin/console lexik:jwt:generate-keypair --skip-if-exists
docker compose run --rm php bin/console doctrine:migrations:migrate -n
```

## Что есть

- **Публичный сайт** (`/{ru|ky}/…`): список лиг (последняя открытая запоминается), лига с турнирами и новостями, турнир: таблица / календарь / сетка / бомбардиры / регламент, страница матча (события, видео, карта, форма команд, кто не играет, OG-превью), профиль игрока по всем лигам, живое обновление через Mercure.
- **Админка** (`/{lang}/admin`): мастер турнира с превью, стадии, генерация расписания и жеребьёвка, правка матча в шторке, публикация туров, импорт составов из Excel с «это тот же игрок?», фото с камеры и пачкой по номерам, ссылки судьям, протокол, дисквалификации, награды, завершение и архив сезона, новости, настройки лиги (брендинг, дивизионы, площадки), журнал правок. Суперадмин: новые лиги и админы, объединение дублей, удаление персональных данных.
- **Судья** (`/ref/{token}`): PWA-протокол (онлайн) — заявка, гол → команда → номер → ассистент, карточки, отмена, проверка и закрытие.

- **Вторая версия**: картинки для Instagram (шаблоны суперадмина → Twig в песочнице → Gotenberg, сторис 1080×1920 и пост 1080×1080), фотогалерея матча/тура, офлайн-режим судьи (IndexedDB + пакетная отправка, service worker), кыргызский язык админки и протокола (`src/lib/admin-i18n-ky.ts`, черновой перевод — нужна вычитка носителем).

Не сделано: саморегистрация команд и логины игроков (модель заложена, интерфейса нет).

## Ключевые решения

- **Мультилиговость**: одна БД, `league_id` у таблиц; лига в URL по слагу (`LeagueRepository::findOneBySlug` — единая точка для будущих поддоменов). Команды и игроки глобальные.
- **Удаления нет**: `DELETE` ставит `archived_at`, архивные строки скрывает Doctrine SQL-фильтр `archived`.
- **Журнал**: `AuditListener` пишет каждое изменение (кто/что/когда), причина — заголовок `X-Audit-Reason` (URL-encoded). Исправление уже внесённого счёта без причины отклоняется.
- **Доступ**: JWT в httpOnly-куке `BEARER` (15 мин) + refresh-кука; voter'ы `LEAGUE_EDIT`, `COMPETITION_EDIT`, `COMPETITION_STRUCTURE_EDIT` (только черновик), `TEAM_EDIT`, `PLAYER_EDIT`. Черновики лиг/турниров и неопубликованные туры скрыты от публики (`VisibilityExtension`).
- **Турниры**: регламент — embeddable `Regulation` (заморожен после старта); стадии круг/группы/плей-офф; генератор круга (circle method), таблица с настраиваемым порядком тай-брейков (личные встречи → разница → забитые → … → жребий), посев плей-офф 1–4/2–3 и A1–B2, автоматический проход победителя пары, шаблоны и «создать на основе».
