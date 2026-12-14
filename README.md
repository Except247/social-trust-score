# Social Trust Score

Social Trust Score помогает извлекать проверяемые утверждения из публичных публикаций X/Twitter и показывать результаты их проверки. Результат отражает доступные системе сведения и ограничения подбора доказательств.

Стек: PHP 8.4 и Laravel 13, Filament, Laravel AI SDK и OpenAI, PostgreSQL 17 с pgvector, Redis, Vue 3, TypeScript, Vite и SCSS. Nginx и PHP работают в Docker Compose. Kafka и Kafka UI доступны отдельно для учебных сценариев. Позже планируется подключение Kafka для фоновой проверки утверждений.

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

## Как проходит анализ

`POST /api/sources/analyze` запускает получение публичного HTML и регистрацию поста. Известные вложения сохраняются как метаданные и связи с конкретной версией. Регистрация возвращает ID выбранной версии до обращения к AI. Извлечённое утверждение переиспользует семантически близкий канонический Claim в пределах Subject или создаёт новый. ClaimOccurrence сохраняет исходную формулировку и ссылку на выбранную версию. Верификация подбирает близкие Claims, оценивает их отношение к утверждению и возвращает вердикт или недостаточность данных.

Ограничения:

- HTML не гарантирует полный состав вложений. Open Graph может показать превью при неизвестном составе. Файлы медиа не скачиваются и не сохраняются локально. AI-анализ изображений отсутствует.
- Поиск evidence использует близкие Claims без подтверждения независимости источников. Использованный набор evidence не сохраняется. Полноценная проверка официальных источников ещё не реализована.
- Параллельная регистрация может создать семантический дубль Claim. Конкурентные запуски проверки могут создать две начальные записи или перезаписать вердикт.
- Действующий X API fallback получает ID автора. Экспериментальный полный X API в текущий маршрут не подключён.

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
