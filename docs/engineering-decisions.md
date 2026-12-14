# Карта инженерных решений

[README](../README.md) · [Архитектура](architecture.md) · [Модель данных](data-model.md) · [Текущие ограничения](current-limitations.md)

Каждый кейс описывает правило действующего кода и способ проверить его на изолированных данных. Варианты для сравнения служат для разбора компромиссов. История их обсуждения не предполагается. Сценарии описывают ожидаемое поведение, автоматических тестов для них в репозитории нет.

| Кейс | Контрольный вопрос | Где проверять результат |
|---|---|---|
| [Data Versioning Under Incomplete Observations](cases/data-versioning-under-incomplete-observations.md) | Что произойдёт при A → B → A или потере данных о медиа? | version_number, content_hash, normalized_data и current_version_id |
| [Data Consistency Across External API Calls](cases/data-consistency-across-external-api-calls.md) | Что произойдёт, если пост изменится до ответа модели? | claim_occurrences.social_post_version_id |
| [Safe Database Schema Evolution](cases/safe-database-schema-evolution.md) | При каких старых данных миграция остановится? | claims.subject_id и проверки до удаления subject |
| [Semantic Deduplication and Evidence Retrieval](cases/semantic-deduplication-and-evidence-retrieval.md) | Какой вектор используется после слияния? | ID канонического Claim и список соседей |
| [Controlled External Data Ingestion](cases/controlled-external-data-ingestion.md) | Когда потребуется X API и как проверяются переходы? | Число HTTP-вызовов, ID автора и исключения |
| [Deterministic Decision Logic and AI Integration](cases/deterministic-decision-logic-and-ai-integration.md) | Что произойдёт при одновременной поддержке и опровержении? | verdict и reason агрегатора до сохранения |
| [Relational Modeling of Versioned Assets](cases/relational-modeling-of-versioned-assets.md) | Можно ли поменять порядок без копирования активов? | social_post_version_media.position и metadata |

## Пример сквозной проверки

Пусть в первой полной версии записано «Открытие состоится в мае». Во время извлечения появляется полная версия с текстом «Открытие состоится в июне».

1. [Версионирование](cases/data-versioning-under-incomplete-observations.md) даёт второй номер и обновляет указатель текущего снимка.
2. [Привязка результата](cases/data-consistency-across-external-api-calls.md) сохраняет упоминание «в мае» с ID первой версии. Для проверки этого шага можно подменить извлечение и генерацию векторов контролируемыми ответами.
3. [Семантический поиск](cases/semantic-deduplication-and-evidence-retrieval.md) при обработке второй версии может объединить формулировки, если совпадает тема и пройден высокий порог. При разных Claim и достаточной близости первая формулировка может стать кандидатом для второй.
4. [Агрегация](cases/deterministic-decision-logic-and-ai-integration.md) получает только отношения из классификации. Если список содержит только contradicts, результат будет refuted. Фактическое отношение модели по этим двум строкам заранее неизвестно.

Пример разделяет три вопроса. К какой редакции относится фраза? Являются ли два тезиса одним Claim? Какие оценки дошли до агрегатора? Корректная ссылка на версию не гарантирует правильность двух последующих решений.
