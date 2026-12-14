# Deterministic Decision Logic and AI Integration

[Карта решений](../engineering-decisions.md) · [Модель данных](../data-model.md) · [Ограничения](../current-limitations.md)

## Постановка задачи

Получать воспроизводимый вердикт для заданного списка отношений между тезисами.

## Техническая проблема

Текстовое сходство не задаёт направление отношения. Разные соседи могут одновременно поддерживать и опровергать утверждение. Важно отличать пустой контекст от конфликта.

## Требования и инварианты

Модель возвращает отношения supports, contradicts или insufficient. Итог зависит от наличия поддержки и противоречий. Порядок оценок, число повторов одной оценки и confidence не меняют правило.

## Реализация и ссылки на код

[AiClaimExtractor::extract](../../src/app/Services/Social/Claim/Extraction/Extractors/AiClaimExtractor.php#L35) получает исходный текст. После регистрации и поиска [ClaimEvidenceAnalysisService::analyze](../../src/app/Services/Social/Claim/Evidence/ClaimEvidenceAnalysisService.php#L22) пропускает вызов при пустом списке. Иначе [AiClaimEvidenceAnalyzer::buildPrompt](../../src/app/Services/Social/Claim/Evidence/Analyzers/AiClaimEvidenceAnalyzer.php#L59) формирует JSON из нормализованного тезиса и пар id/text. [OpenAiClient::generate](../../src/app/Services/Ai/OpenAi/OpenAiClient.php#L17) вызывает Responses API. [AiClaimEvidenceAnalyzer::parseResponse](../../src/app/Services/Social/Claim/Evidence/Analyzers/AiClaimEvidenceAnalyzer.php#L92) сверяет ID с кандидатами и использует [ClaimEvidenceRelation](../../src/app/Domain/Claims/Enums/ClaimEvidenceRelation.php).

```mermaid
flowchart TD
    P[Текст публикации] --> X[Модель извлекает тезисы]
    X --> R[Регистрация и проверка Claim с темой]
    R --> C{Есть кандидаты}
    C -->|Да| M[Модель определяет отношения]
    M --> D[PHP проверяет ID и преобразует relation в enum]
    C -->|Нет| E[Пустой список]
    D --> A[Агрегатор PHP]
    E --> A
    A --> V[verdict и reason]
    V --> S[В БД передаётся verdict без reason]
```

[ClaimEvidenceAggregationService::aggregate](../../src/app/Services/Social/Claim/Evidence/ClaimEvidenceAggregationService.php#L18) за один проход выставляет два флага. [ClaimVerificationAnalysisService::analyze](../../src/app/Services/Social/Claim/Verification/ClaimVerificationAnalysisService.php#L24) передаёт вердикт в [ClaimVerificationService::complete](../../src/app/Services/Social/Claim/Verification/ClaimVerificationService.php#L58).

## Вариант для сравнения

Можно передавать весь контекст модели с просьбой вернуть единый итог. Тогда проверка правила конфликта потребует дополнительного контроля результата.

## Преимущества и ограничения

Агрегатор проверяется без сети и БД. Детерминизм относится только к фиксированному набору оценок. Ответы модели могут отличаться. Допускаются пропущенные и повторные ID. Одной поддержки достаточно для confirmed при отсутствии противоречия, даже если источник зависим.

## Инженерные компетенции

Разделение вероятностной обработки и бизнес-правил, проектирование контрактов, линейная агрегация с постоянной дополнительной памятью.

## Сценарии проверки корректности

Передать в aggregate списки [ClaimEvidenceAnalysisData](../../src/app/Data/Claims/ClaimEvidenceAnalysisData.php) и проверить обе части результата.

| Отношения | verdict | Причина в PHP |
|---|---|---|
| Пустой список | unresolved | NoEvidence |
| Только insufficient | unresolved | InsufficientEvidence |
| supports и insufficient | confirmed | SupportingEvidence |
| Только contradicts | refuted | ContradictingEvidence |
| supports и contradicts в любом порядке | unresolved | ConflictingEvidence |

Отдельно подменить текстовый клиент ответом с посторонним ID. Ожидается UnexpectedValueException до агрегации.
