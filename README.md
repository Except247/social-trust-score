# Social Trust Score

Приложение извлекает проверяемые утверждения из публичных публикаций X/Twitter и сопоставляет их с тезисами, уже сохранёнными по той же теме. Вердикт относится к отдельному утверждению. Совпадение с другими публикациями само по себе не подтверждает достоверность сведений.

## Как проходит анализ

1. Пользователь вводит URL в [SPA](http://localhost:8080/sources/create). [POST /api/sources/analyze](src/routes/api.php) принимает `inputType` со значением `url` и поле `url`.
2. [IngestSocialPostService](src/app/Application/Social/IngestSocialPostService.php) получает HTML, при необходимости уточняет ID автора через X API и регистрирует пост с выбранной версией в PostgreSQL.
3. [AnalyzeSocialPostService](src/app/Application/Social/AnalyzeSocialPostService.php) при совпадении текста с версией извлекает утверждения. Для каждого тезиса система ищет или создаёт канонический Claim в пределах темы Subject и связывает исходную формулировку с версией через ClaimOccurrence.
4. Система подбирает близкие Claims, оценивает их отношение к тезису и применяет правило вердикта. [Контроллер](src/app/Http/Controllers/Api/SourceAnalysisController.php) возвращает JSON в том же запросе. В Filament доступны публикации, Claims и Subjects.

Если список утверждений пуст, ответ содержит такой фрагмент.

```json
{"status":"completed","source":{"analysis":{"claims":[]}}}
```

Пустой список возможен и при пропуске извлечения, если новый текст не совпал с сохранённой версией. [Формат ответа](src/app/Http/Mappers/SocialPostResponseMapper.php) не содержит причины пропуска.

## Key Engineering Decisions

| Подробный кейс | Правило | Реализация |
|---|---|---|
| [Версии поста](docs/cases/data-versioning-under-incomplete-observations.md) | При неизвестном составе вложений существующая версия сохраняется. Для полных данных сравниваются текст и порядок ID медиа. | [registerVersion()](src/app/Services/Social/SocialPostRegistrationService.php#L164) |
| [Привязка результата](docs/cases/data-consistency-across-external-api-calls.md) | После извлечения сверяются выбранная версия, текст, внешний ID и платформа. | [assertVersionMatchesPost()](src/app/Services/Social/Claim/ClaimRegistrationService.php#L66) |
| [Изменение схемы](docs/cases/safe-database-schema-evolution.md) | Миграция останавливается при конфликте старого названия темы и связи. | [Миграция темы](src/database/migrations/2026_12_04_153205_consolidate_claim_subject.php#L12) |
| [Два порога поиска](docs/cases/semantic-deduplication-and-evidence-retrieval.md) | Для повторного использования Claim задано 0,95, для контекста — 0,75 и до 20 соседей. | [findSimilar()](src/app/Services/Social/Claim/ClaimSimilaritySearchService.php#L16) и [search()](src/app/Services/Social/Claim/Evidence/ClaimEvidenceSearchService.php#L17) |
| [Получение HTML](docs/cases/controlled-external-data-ingestion.md) | Загрузчик проверяет адреса и переходы. Поиск автора через X API нужен только при отсутствии ID. | [load()](src/app/Services/Social/Parsers/Twitter/TwitterPostHtmlLoader.php#L34) и [parse()](src/app/Services/Social/Parsers/Twitter/TwitterApiParserService.php#L15) |
| [Правило вердикта](docs/cases/deterministic-decision-logic-and-ai-integration.md) | Модель оценивает пары. PHP возвращает unresolved при конфликте поддержки и опровержения. | [aggregate()](src/app/Services/Social/Claim/Evidence/ClaimEvidenceAggregationService.php#L18) |
| [Медиа в версиях](docs/cases/relational-modeling-of-versioned-assets.md) | Актив переиспользуется, позиция и метаданные хранятся в связи с версией. | [registerMedia()](src/app/Services/Social/SocialPostRegistrationService.php#L216) |

## Архитектура и стек

Одно Laravel-приложение обслуживает API и Filament. Основной сценарий синхронный. Транзакция регистрации поста завершается до вызовов AI.

- [Backend](src/composer.json) — PHP 8.4, Laravel 13, Filament, Laravel AI SDK для embeddings и [HTTP-клиент OpenAI](src/app/Services/Ai/OpenAi/OpenAiClient.php) для текста.
- [Хранение и окружение](docker-compose.yml) — PostgreSQL 17 с pgvector, Nginx и PHP в Docker Compose. Redis доступен в Compose. [Пример окружения](src/.env.example) использует database для кэша и очереди.
- [Frontend](src/package.json) — Vue 3, TypeScript, Vite и SCSS.
- Kafka и Kafka UI вынесены в учебный профиль. Фоновая проверка через Kafka остаётся планом.

[Архитектура и последовательность вызовов](docs/architecture.md) · [Модель данных и ER](docs/data-model.md) · [Карта решений](docs/engineering-decisions.md) · [Текущие ограничения](docs/current-limitations.md)

## Границы результата

- HTML может содержать только превью. Медиа не скачиваются и не анализируются моделью.
- Система не проверяет независимость источников и не сохраняет набор evidence. Полноценная проверка официальных источников отсутствует.
- Параллельные запросы могут дублировать Claims и проверки или перезаписывать вердикт. Повторный анализ может снова вызвать платные API.
- Экспериментальный провайдер полного X API не подключён к основному маршруту.

## Локальный запуск

Нужны Docker с Compose v2, Node.js 24 и npm. Composer установлен в PHP-контейнере. Команды рассчитаны на запуск из корня проекта.

1. Для нового окружения скопируйте шаблоны, не перезаписывая существующие файлы.

   ```bash
   cp -n .env.example .env
   cp -n src/.env.example src/.env
   ```

2. Задайте одинаковый локальный пароль PostgreSQL в `DB_PASSWORD` обоих файлов. Корневой `.env` читает Compose, `src/.env` — Laravel. Укажите `OPENAI_API_KEY` в Laravel для извлечения, embeddings и проверки утверждений. `TWITTER_BEARER` нужен, если ID автора не удалось получить из HTML и используется X API fallback. Учетные данные хранятся только в локальных env-файлах.

3. Запустите основной стек и дождитесь готовности PostgreSQL к подключениям.

   ```bash
   docker compose up -d --build
   docker compose exec -T postgres pg_isready -U ai_kb_user -d ai_kb
   ```

   Если PostgreSQL ещё не готов, повторите проверку перед продолжением.

   При создании нового каталога данных PostgreSQL запускает [init-скрипт pgvector](docker/postgres/init/01-vector.sql). На уже инициализированном volume скрипт повторно не запускается. Если расширение отсутствует в целевой базе, пользователь с соответствующими правами должен выполнить `CREATE EXTENSION IF NOT EXISTS vector;` перед первой миграцией, которая использует этот тип. Существующий volume для этого не нужно пересоздавать.

4. Установите PHP-зависимости по lock-файлу и подготовьте Laravel. Ключ приложения генерируется один раз на новом окружении.

   ```bash
   docker compose exec -T php composer install
   docker compose exec -T php php artisan key:generate
   docker compose exec -T php php artisan migrate
   docker compose exec -T php php artisan db:seed --class=SocialPlatformSeeder
   docker compose exec -T php php artisan optimize:clear
   ```

   Очистку кэшей выполняйте после миграций: при использовании database cache таблица `cache` должна уже существовать.

5. Создайте первого пользователя Filament.

   ```bash
   docker compose exec php php artisan make:filament-user
   ```

6. Соберите SPA по lock-файлу.

   ```bash
   cd src
   npm ci
   npm run typecheck
   npm run build
   cd ..
   ```

7. Проверьте доступность приложения и страницы авторизации Filament.

   ```bash
   curl -f http://localhost:8080/up
   curl -f -o /dev/null http://localhost:8080/admin/login
   curl -f -o /dev/null http://localhost:8080/sources/create
   ```

Приложение доступно на `http://localhost:8080/sources/create`, Filament — на `http://localhost:8080/admin`. Панель работает с публикациями, Claims и Subjects. Ресурсы Filament автоматически публикуются через Composer-хук post-autoload-dump.

## Kafka learning

Основной анализ работает без брокера. Чтобы запустить отдельный учебный профиль, используйте:

```bash
docker compose --profile learning up -d kafka kafka-ui
docker compose exec -T kafka /opt/kafka/bin/kafka-topics.sh \
  --bootstrap-server kafka:29092 --create --if-not-exists \
  --topic learning.social-posts --partitions 1 --replication-factor 1
docker compose exec -T php php artisan learning:kafka:produce
docker compose exec php php artisan learning:kafka:consume
```

Kafka UI доступен на `http://localhost:8081`. Для другого имени топика используйте то же имя при создании и в `KAFKA_TOPIC_SOCIAL_POSTS`.
