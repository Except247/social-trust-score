# Текущие ограничения

[README](../README.md) · [Архитектура](architecture.md) · [Модель данных](data-model.md) · [Кейсы](engineering-decisions.md)

## Интерпретация ответа

| Наблюдение | Что можно заключить |
|---|---|
| completed и пустой claims | Модель могла не извлечь утверждений либо извлечение пропущено из-за несовпадения текста версии. [AnalyzeSocialPostService::execute](../src/app/Application/Social/AnalyzeSocialPostService.php#L31) и [SocialPostResponseMapper::map](../src/app/Http/Mappers/SocialPostResponseMapper.php#L20) не разделяют эти исходы в JSON |
| confirmed или refuted | [ClaimEvidenceAggregationService::aggregate](../src/app/Services/Social/Claim/Evidence/ClaimEvidenceAggregationService.php#L18) обнаружил поддержку или опровержение без противоположного сигнала. Одной оценки достаточно. Кандидаты могут происходить из одной публикации |
| unresolved | Возможны отсутствие темы, пустая выборка, только insufficient или конфликт. [ClaimVerificationAnalysisService::analyze](../src/app/Services/Social/Claim/Verification/ClaimVerificationAnalysisService.php#L24) не сохраняет reason, список кандидатов и объяснения |
| confidence равен null | Оценки отдельных пар не суммируются. Вызов [ClaimVerificationService::complete](../src/app/Services/Social/Claim/Verification/ClaimVerificationService.php#L58) в этом сценарии оставляет значение по умолчанию |

Официальные источники Subject не участвуют в поиске evidence. Канонический текст может отличаться от новой формулировки. Поле original_text приходит от модели, его дословное присутствие в посте отдельно не проверяется. Итог относится к Claim, повторно используемому между версиями.

## Неполные данные и интеграции

- [TwitterPostParserService](../src/app/Services/Social/Parsers/Twitter/TwitterPostParserService.php) временно работает в режиме API-only. [Провайдер X API v2](../src/app/Services/Social/PayloadProviders/TwitterApiPostPayloadProvider.php) запрашивает публикацию, автора и медиа одним запросом. Для длинных публикаций приоритет имеют `note_tweet.text` и `note_tweet.entities`. Отдельного запроса автора и переключения на HTML нет.
- Независимо от источника [регистрация версии](../src/app/Services/Social/SocialPostRegistrationService.php#L175) при `hasCompleteMedia = false` сохраняет текущую версию, если она есть. Если текст изменился, извлечение утверждений может быть пропущено. Для первой версии неполный набор медиа не записывается. Бинарные файлы не загружаются, анализа изображений нет.
- [HTML-парсер](cases/controlled-external-data-ingestion.md) сохранён, но временно отключён. Перед его возвратом нужно учесть зависимость от разметки и неполноту превью. [TwitterPostHtmlLoader](../src/app/Services/Social/Parsers/Twitter/TwitterPostHtmlLoader.php#L34) проверяет размер после чтения тела. [NativePublicHostResolver](../src/app/Services/Social/Security/NativePublicHostResolver.php) использует IPv4. Проверка DNS и соединение разделены. Загрузка профиля реализована отдельно.
- [Контроллер анализа](../src/app/Http/Controllers/Api/SourceAnalysisController.php) возвращает сообщение и HTTP-статус [доменной ошибки X API](../src/app/Domain/Social/Exceptions/TwitterApi/). Отсутствие токена, отказ авторизации X (401/403), сбой соединения и ошибки X 5xx дают клиенту 503. Лимит X даёт 429, отсутствие публикации — 404, некорректный ответ — 422. Ошибка `resource-not-found` без данных публикации распознаётся и при HTTP 200 от X. Для сбоев AI единого прикладного ответа в контроллере нет.
- [AiClaimExtractor::extract](../src/app/Services/Social/Claim/Extraction/Extractors/AiClaimExtractor.php#L35) проверяет text, но читает normalized и subject без равноценной проверки типов. [AiClaimEvidenceAnalyzer::parseResponse](../src/app/Services/Social/Claim/Evidence/Analyzers/AiClaimEvidenceAnalyzer.php#L92) сверяет приведённый ID со списком, не проверяя полноту и уникальность результатов. Если из двух оценок дошла только поддержка, конфликт может остаться незамеченным.

## Повтор и конкуренция

1. [SocialPostRegistrationService::registerPost](../src/app/Services/Social/SocialPostRegistrationService.php#L124) блокирует строку поста. Порядок захвата блокировки не определяет, какая страница была получена раньше.
2. [ClaimRegistrationService::register](../src/app/Services/Social/Claim/ClaimRegistrationService.php#L28) повторно проверяет точное совпадение в транзакции. [Уникальность точного ключа](adr/0001-claim-uniqueness-expression-index.md) не исключает создания разных Claims для семантически близких формулировок при параллельной регистрации.
3. [ClaimVerificationService::getOrStart](../src/app/Services/Social/Claim/Verification/ClaimVerificationService.php#L15) читает текущую проверку перед транзакцией создания. Возможны две начальные записи или конкурирующие обновления одной. При повторном запуске markAsProcessing и fail не очищают предыдущий вердикт. Нельзя трактовать старое значение при Failed как итог новой проверки.
4. Пост и предыдущие тезисы могут сохраниться до ошибки следующего вызова. Аварийное завершение может оставить Processing. Механизма автоматического возобновления этого сценария в основном пути нет.

## Длительный анализ и HTTP 504

Запрос `POST /api/sources/analyze` ожидает завершения всего анализа. При последовательной проверке большого числа утверждений клиент может получить HTTP 504 Gateway Timeout даже после успешного получения публикации и извлечения утверждений. Обработка может продолжаться, поэтому повторная отправка способна вызвать дополнительные расходы. Переход на асинхронную обработку запланирован на февраль 2027 года.

## Стоимость и эксплуатация

При совпадении текста версии и успешной обработке N тезисов выполняется один вызов извлечения, от нуля до N генераций эмбеддингов и от нуля до N запросов классификации без учёта повторов. С [47ec086](https://github.com/Except247/social-trust-score/commit/47ec0865a08d791e466fe17624ed20ca8fe3066c) регистрация сначала проверяет полный нормализованный текст Claim в рамках Subject. При точном совпадении генерация эмбеддинга и векторный поиск похожего Claim пропускаются. На этапе верификации [поиск evidence](../src/app/Services/Social/Claim/Evidence/ClaimEvidenceSearchService.php#L17) требует сохранённого эмбеддинга и ограничивает выборку 20 кандидатами. Это не ограничивает число токенов или объём чтения БД.

[OpenAiClient::generate](../src/app/Services/Ai/OpenAi/OpenAiClient.php#L17) переносит usage в DTO. В [маршруте анализа](../src/routes/api.php) и [AnalyzeSourceRequest::authorize](../src/app/Http/Requests/AnalyzeSourceRequest.php#L12) не видны индивидуальная квота или обязательная аутентификация. Контроль общего бюджета в сценарии не реализован. [Векторная схема](data-model.md) не содержит ANN-индекса Claims. [Измерения L05](../src/benchmarks/claims/L05.md) относятся к регистрации Claims. По ним нельзя оценить точность порогов или задержку полного анализа под нагрузкой.

[Compose](../docker-compose.yml) предназначен для локальной работы. Порты PostgreSQL и Redis опубликованы без привязки к loopback. Есть прикладные тесты [маршрутизации](../src/tests/Unit/Services/Social/SocialRouterServiceTest.php), [API-only](../src/tests/Feature/Services/Social/TwitterApiOnlyTest.php), [регистрации Claims](../src/tests/Feature/ClaimRegistrationTest.php) и [конкурентных операций](../src/tests/Feature/Concurrency/). Конфигурация CI/CD в дереве не представлена.

## Эксперименты и планы

- [Kafka learning](../README.md#kafka-learning) — демонстрация публикации, чтения и подтверждения сообщений. Обработчик не записывает результат анализа в БД. Фоновая проверка запланирована. Дедупликация событий и восстановление бизнес-операций через Kafka отсутствуют.
- Redis доступен как сервис. В [шаблоне окружения](../src/.env.example) очередь и кэш используют database. Запрос анализа не отправляет задачи в очередь.
