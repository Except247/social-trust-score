# Data Consistency Across External API Calls

[Карта решений](../engineering-decisions.md) · [Модель данных](../data-model.md) · [Ограничения](../current-limitations.md)

## Постановка задачи

Сохранить связь между утверждением и текстом, который действительно поступил на извлечение.

## Техническая проблема

Между регистрацией и ответом модели другой запрос может сделать текущей новую версию. Повторное чтение указателя current_version_id после внешнего вызова приписало бы старый тезис новой редакции.

## Требования и инварианты

Для извлечения нужен совпадающий текст. При регистрации Claim проверяются ID версии, текст, внешний ID поста и код платформы. Смена текущего указателя допустима. Пара Claim и версия уникальна.

## Реализация и ссылки на код

[SocialPostRegistrationService::register](../../src/app/Services/Social/SocialPostRegistrationService.php#L30) возвращает [RegisteredSocialPostData](../../src/app/Data/Social/RegisteredSocialPostData.php). [AnalyzeSocialPostService::execute](../../src/app/Application/Social/AnalyzeSocialPostService.php#L31) проверяет matchesVersionText перед вызовом модели. [ClaimRegistrationService::assertVersionMatchesPost](../../src/app/Services/Social/Claim/ClaimRegistrationService.php#L66) сверяет принадлежность через whereHas. Затем [ClaimRegistrationService::register](../../src/app/Services/Social/Claim/ClaimRegistrationService.php#L28) получает embedding и в отдельной транзакции сохраняет тему, Claim и ClaimOccurrence через firstOrCreate. Ограничение пары задано в [144705_create_claim_occurrences_table::up](../../src/database/migrations/2026_10_15_144705_create_claim_occurrences_table.php#L11).

```mermaid
sequenceDiagram
    participant A as Запрос A
    participant D as PostgreSQL
    participant M as OpenAI
    participant B as Запрос B
    A->>D: Зафиксировать версию V1
    D-->>A: V1, текст совпадает
    A->>M: Извлечь тезисы из V1
    B->>D: Зафиксировать V2, текущая теперь V2
    M-->>A: Тезис из V1
    A->>D: Существует ли V1 с исходным текстом и владельцем
    D-->>A: Да
    A->>M: Получить вектор тезиса
    A->>D: Транзакция с ClaimOccurrence для V1
```

Диаграмма показывает допустимое чередование двух HTTP-запросов. Вердикт хранится на уровне Claim. К версии привязано употребление тезиса.

## Вариант для сравнения

Можно создать запись задачи извлечения с неизменяемой ссылкой на версию и отдельными результатами каждого вызова. Это потребует учёта состояний задач и повторов.

## Преимущества и ограничения

Сетевые вызовы не удерживают блокировку поста. Проверка существования выполняется до векторизации и не блокирует удаление версии. При исчезновении записи вставку ограничивает FK. Вторая формулировка той же пары не заменяет первую. Проверка текста поста не доказывает дословность цитаты модели.

## Инженерные компетенции

Разделение транзакций, контроль происхождения данных и анализ конкурентных операций.

## Сценарии проверки корректности

1. Подменить извлечение, за время вызова записать V2, затем вернуть тезис V1. Проверить social_post_version_id у occurrence.
2. Передать в register ID версии другого поста при одинаковом тексте. Ожидается InvalidArgumentException до генерации embedding.
3. Для одной версии дважды вернуть один канонический Claim с разными формулировками. Проверить одну связь и первую original_text.
