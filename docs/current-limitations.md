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

- [Разбор HTML](cases/controlled-external-data-ingestion.md) зависит от разметки X. Превью не гарантирует полноту вложений. При неизвестном составе текущая версия сохраняется даже после изменения текста. Файлы медиа не загружаются, анализа изображений нет.
- [TwitterPostHtmlLoader::load](../src/app/Services/Social/Parsers/Twitter/TwitterPostHtmlLoader.php#L34) проверяет лимит после чтения тела. [NativePublicHostResolver](../src/app/Services/Social/Security/NativePublicHostResolver.php) использует IPv4. Проверка DNS и само соединение разделены. Загрузка профиля реализована отдельно.
- Поиск автора через X API может вернуть 404. Тогда ID может остаться пустым и регистрация завершится исключением. [SourceAnalysisController::analyze](../src/app/Http/Controllers/Api/SourceAnalysisController.php#L25) явно преобразует ошибки HTML и входных данных. Для остальных исключений, включая сбои AI, в этом методе нет единого прикладного ответа.
- [AiClaimExtractor::extract](../src/app/Services/Social/Claim/Extraction/Extractors/AiClaimExtractor.php#L35) проверяет text, но читает normalized и subject без равноценной проверки типов. [AiClaimEvidenceAnalyzer::parseResponse](../src/app/Services/Social/Claim/Evidence/Analyzers/AiClaimEvidenceAnalyzer.php#L92) сверяет приведённый ID со списком, не проверяя полноту и уникальность результатов. Если из двух оценок дошла только поддержка, конфликт может остаться незамеченным.

## Повтор и конкуренция

1. [SocialPostRegistrationService::registerPost](../src/app/Services/Social/SocialPostRegistrationService.php#L124) блокирует строку поста. Порядок захвата блокировки не определяет, какая страница была получена раньше.
2. [ClaimRegistrationService::register](../src/app/Services/Social/Claim/ClaimRegistrationService.php#L28) выполняет поиск и создание в транзакции. Две транзакции могут не увидеть совпадения и создать разные Claims. Уникальность пары с версией защищает только при совпадающем ID.
3. [ClaimVerificationService::getOrStart](../src/app/Services/Social/Claim/Verification/ClaimVerificationService.php#L15) читает текущую проверку перед транзакцией создания. Возможны две начальные записи или конкурирующие обновления одной. При повторном запуске markAsProcessing и fail не очищают предыдущий вердикт. Нельзя трактовать старое значение при Failed как итог новой проверки.
4. Пост и предыдущие тезисы могут сохраниться до ошибки следующего вызова. Аварийное завершение может оставить Processing. Механизма автоматического возобновления этого сценария в основном пути нет.

## Стоимость и эксплуатация

При совпадении текста и успешной обработке N тезисов выполняется один вызов извлечения, N генераций embedding и от нуля до N запросов классификации без учёта сетевых повторов. Вектор нужен и для повторного поиска. [ClaimEvidenceSearchService::search](../src/app/Services/Social/Claim/Evidence/ClaimEvidenceSearchService.php#L17) ограничивает список 20 записями. Это не ограничение числа токенов или объёма чтения БД.

[OpenAiClient::generate](../src/app/Services/Ai/OpenAi/OpenAiClient.php#L17) переносит usage в DTO. В [маршруте анализа](../src/routes/api.php) и [AnalyzeSourceRequest::authorize](../src/app/Http/Requests/AnalyzeSourceRequest.php#L12) не видны индивидуальная квота или обязательная аутентификация. Контроль общего бюджета в сценарии не реализован. [Векторная схема](data-model.md) не содержит ANN-индекса Claims. Измерений точности порогов и задержек под нагрузкой в репозитории нет.

[Compose](../docker-compose.yml) предназначен для локальной работы. Порты PostgreSQL и Redis опубликованы без привязки к loopback. В [tests](../src/tests/) присутствует базовый TestCase, прикладные тесты и конфигурация CI/CD в дереве не представлены.

## Эксперименты и планы

- [TwitterApiPostPayloadProvider](../src/app/Services/Social/PayloadProviders/TwitterApiPostPayloadProvider.php) — отдельная реализация получения публикации. Основной [TwitterPostParserService::parse](../src/app/Services/Social/Parsers/Twitter/TwitterPostParserService.php#L18) использует HTML и уточнение автора.
- [Kafka learning](../README.md#kafka-learning) — демонстрация публикации, чтения и подтверждения сообщений. Обработчик не записывает результат анализа в БД. Фоновая проверка запланирована. Дедупликация событий и восстановление бизнес-операций через Kafka отсутствуют.
- Redis доступен как сервис. В [шаблоне окружения](../src/.env.example) очередь и кэш используют database. Запрос анализа не отправляет задачи в очередь.
