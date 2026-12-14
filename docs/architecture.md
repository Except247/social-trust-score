# Архитектура анализа публикаций

[README](../README.md) · [Модель данных](data-model.md) · [Инженерные решения](engineering-decisions.md) · [Ограничения](current-limitations.md)

## Компоненты

В одном процессе обработки HTTP-запроса Laravel последовательно выполняет регистрацию и анализ. Узлы внутри приложения обозначают группы классов. Внешние зависимости основного сценария — X, OpenAI и PostgreSQL.

```mermaid
flowchart LR
    UI[Vue SPA] --> N[Nginx]
    Admin[Браузер администратора] --> N
    subgraph Laravel
        C[SourceAnalysisController] --> I[IngestSocialPostService]
        C --> A[AnalyzeSocialPostService]
        I --> P[Парсеры Twitter]
        I --> R[Регистрация поста]
        A --> E[Извлечение]
        A --> G[Регистрация Claim]
        A --> V[Проверка Claim]
        E --> T[OpenAiClient]
        V --> T
        G --> B[Laravel AI Embeddings]
        F[Filament]
    end
    N --> C
    N --> F
    P --> X[HTML X и поиск ID через X API]
    T --> O[OpenAI]
    B --> O
    R --> D[(PostgreSQL с pgvector)]
    G --> D
    V --> D
    F --> D
```

[Маршрут API](../src/routes/api.php) направляет запрос в [SourceAnalysisController::analyze](../src/app/Http/Controllers/Api/SourceAnalysisController.php#L25). [AnalyzeSourceRequest::rules](../src/app/Http/Requests/AnalyzeSourceRequest.php#L18) принимает только тип ввода url. [IngestSocialPostService::execute](../src/app/Application/Social/IngestSocialPostService.php#L22) выбирает платформу, вызывает парсер и возвращает [RegisteredSocialPostData](../src/app/Data/Social/RegisteredSocialPostData.php). [AnalyzeSocialPostService::execute](../src/app/Application/Social/AnalyzeSocialPostService.php#L31) формирует результат для [SocialPostResponseMapper::map](../src/app/Http/Mappers/SocialPostResponseMapper.php#L20).

## Последовательность обработки

Диаграмма показывает успешные ветви. Каждый проход цикла заканчивается до начала следующего. Клиент получает один ответ.

```mermaid
sequenceDiagram
    participant U as Клиент
    participant C as Контроллер
    participant I as Ingest
    participant X as X
    participant D as PostgreSQL
    participant A as Analyze
    participant M as OpenAI
    U->>C: POST /api/sources/analyze
    C->>I: Проверенные поля
    I->>X: HTML публикации и данные профиля
    opt Нет ID автора после разбора
        I->>X: ID по имени через API
    end
    I->>D: Транзакция регистрации поста и версии
    I-->>C: post, versionId, matchesVersionText
    C->>A: Зарегистрированный пост
    alt Текст совпадает
        A->>M: Извлечь утверждения
        loop Для каждого утверждения
            A->>D: Проверить принадлежность версии и текст
            A->>M: Вектор нормализованного текста
            A->>D: Транзакция Subject, Claim, ClaimOccurrence
            A->>D: Получить или создать проверку, поставить Processing
            opt Есть тема
                A->>D: Найти похожие Claims
                opt Есть кандидаты
                    A->>M: Классифицировать пары одним запросом
                end
            end
            A->>D: Завершить проверку с вердиктом
        end
    else Текст отличается
        Note over A: Извлечение пропущено, список пуст
    end
    A-->>C: SocialPostData с анализом
    C-->>U: JSON со статусом completed
```

Регистрация поста и регистрация каждого тезиса фиксируются отдельно. При ошибке второго тезиса первый уже может быть сохранён. Исключение из блока анализа в [ClaimVerificationAnalysisService::analyze](../src/app/Services/Social/Claim/Verification/ClaimVerificationAnalysisService.php#L24) приводит к попытке записать Failed и пробрасывается дальше. Успешные предыдущие записи не откатываются.

## Точки подключения

[Провайдеры Laravel](../src/bootstrap/providers.php) связывают следующие зависимости.

| Граница | Действующая реализация | Что остаётся связанным |
|---|---|---|
| [SocialServiceProvider](../src/app/Providers/SocialServiceProvider.php) | [SocialPostParserResolver](../src/app/Services/Social/Parsers/SocialPostParserResolver.php) выбирает [TwitterPostParserService](../src/app/Services/Social/Parsers/Twitter/TwitterPostParserService.php). Для проверки хоста используется [NativePublicHostResolver](../src/app/Services/Social/Security/NativePublicHostResolver.php) | Реестр содержит Twitter. Регистрация и HTTP-маппер знают типы Twitter |
| [ClaimServiceProvider](../src/app/Providers/ClaimServiceProvider.php) | [AiClaimExtractor](../src/app/Services/Social/Claim/Extraction/Extractors/AiClaimExtractor.php) и [AiClaimEvidenceAnalyzer](../src/app/Services/Social/Claim/Evidence/Analyzers/AiClaimEvidenceAnalyzer.php) реализуют разные контракты | [ClaimEvidenceAnalyzerInterface](../src/app/Domain/Claims/Contracts/ClaimEvidenceAnalyzerInterface.php) принимает модель и коллекцию Eloquent |
| [AiServiceProvider](../src/app/Providers/AiServiceProvider.php) | [LanguageModelClientInterface](../src/app/Services/Ai/Contracts/LanguageModelClientInterface.php) связан с [OpenAiClient](../src/app/Services/Ai/OpenAi/OpenAiClient.php) для текстовых запросов | [ClaimEmbeddingService::generate](../src/app/Services/Social/Claim/ClaimEmbeddingService.php#L18) выбирает OpenAI и модель напрямую |

В [учебном профиле Compose](../docker-compose.yml) [SocialPostProducer::publish](../src/app/Learning/Kafka/Producers/SocialPostProducer.php#L71) проверяет доставку и flush. [LearningKafkaConsumeCommand::handle](../src/app/Console/Commands/LearningKafkaConsumeCommand.php#L15) декодирует и печатает сообщение перед commit offset. Вызова Ingest или Analyze там нет. Отключение этого профиля не меняет описанную последовательность.
