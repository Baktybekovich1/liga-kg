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
php -S 127.0.0.1:8000 -t public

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

## Ключевые решения

- **Мультилиговость**: одна БД, `league_id` у таблиц; лига в URL по слагу (`LeagueRepository::findOneBySlug` — единая точка для будущих поддоменов). Команды и игроки глобальные.
- **Удаления нет**: `DELETE` ставит `archived_at`, архивные строки скрывает Doctrine SQL-фильтр `archived`.
- **Журнал**: `AuditListener` пишет каждое изменение (кто/что/когда), причина — заголовок `X-Audit-Reason` (URL-encoded). Исправление уже внесённого счёта без причины отклоняется.
- **Доступ**: JWT в httpOnly-куке `BEARER` (15 мин) + refresh-кука; voter'ы `LEAGUE_EDIT`, `COMPETITION_EDIT`, `COMPETITION_STRUCTURE_EDIT` (только черновик), `TEAM_EDIT`, `PLAYER_EDIT`. Черновики лиг/турниров и неопубликованные туры скрыты от публики (`VisibilityExtension`).
- **Турниры**: регламент — embeddable `Regulation` (заморожен после старта); стадии круг/группы/плей-офф; генератор круга (circle method), таблица с настраиваемым порядком тай-брейков (личные встречи → разница → забитые → … → жребий), посев плей-офф 1–4/2–3 и A1–B2, автоматический проход победителя пары, шаблоны и «создать на основе».
