# Данные публикации и проверки

[Архитектура](architecture.md) · [Кейсы](engineering-decisions.md) · [Миграции](../src/database/migrations/)

## ER-диаграмма прикладных таблиц

Срез после применения миграций. Показаны ключевые поля и связи сценария анализа. Служебные таблицы Laravel, аутентификации и AI SDK опущены. Связи current показывают указатели, остальные — принадлежность записей.

```mermaid
erDiagram
    social_platforms ||--o{ social_accounts : hosts
    social_platforms ||--o{ social_posts : scopes
    social_accounts ||--o{ social_posts : authors
    social_posts ||--o{ social_post_versions : owns
    social_posts }o--o| social_post_versions : current
    social_platforms ||--o{ media_assets : scopes
    social_post_versions ||--o{ social_post_version_media : orders
    media_assets ||--o{ social_post_version_media : appears
    social_post_versions ||--o{ claim_occurrences : contains
    claims ||--o{ claim_occurrences : expressed
    subjects o|--o{ claims : groups
    claims ||--o{ claim_verifications : checks
    claims }o--o| claim_verifications : current
    social_platforms {
        bigint id PK
        string code UK
    }
    social_accounts {
        bigint id PK
        bigint platform_id FK
        string external_id
    }
    social_posts {
        bigint id PK
        bigint platform_id FK
        bigint account_id FK
        string external_id
        bigint current_version_id FK
    }
    social_post_versions {
        bigint id PK
        bigint social_post_id FK
        int version_number
        string content_hash
        text text
        jsonb normalized_data
    }
    media_assets {
        bigint id PK
        bigint platform_id FK
        string external_id
        string download_status
    }
    social_post_version_media {
        bigint social_post_version_id PK, FK
        bigint media_asset_id PK, FK
        int position
        jsonb metadata
    }
    subjects {
        bigint id PK
        string normalized_name UK
    }
    claims {
        bigint id PK
        bigint subject_id FK
        text normalized_text
        vector embedding
        bigint current_verification_id FK
    }
    claim_occurrences {
        bigint id PK
        bigint claim_id FK
        bigint social_post_version_id FK
        text original_text
    }
    claim_verifications {
        bigint id PK
        bigint claim_id FK
        string status
        string verdict
        float confidence
        timestamp checked_at
    }
```

## Что определяет идентичность

| Объект | Ограничение БД | Следствие |
|---|---|---|
| Аккаунт, пост, актив | UNIQUE (platform_id, external_id) в каждой таблице | Одинаковые ID разных платформ не конфликтуют. См. [000002_create_social_accounts_table](../src/database/migrations/2026_07_20_000002_create_social_accounts_table.php), [000004_create_social_posts_table](../src/database/migrations/2026_07_20_000004_create_social_posts_table.php) и [000007_create_media_assets_table](../src/database/migrations/2026_07_20_000007_create_media_assets_table.php) |
| Версия | UNIQUE (social_post_id, version_number) | [000005_create_social_post_versions_table](../src/database/migrations/2026_07_20_000005_create_social_post_versions_table.php) вводит также уникальность хеша, но [153202_consolidate_social_post_registration](../src/database/migrations/2026_12_04_153202_consolidate_social_post_registration.php) снимает её. Возврат к прежнему содержимому может стать новой версией |
| Размещение актива | PK (social_post_version_id, media_asset_id) и UNIQUE (social_post_version_id, position) | Один актив и одна позиция встречаются по одному разу в версии. У другой версии собственный порядок |
| Тема | Уникальное normalized_name в [183137_create_subjects_table](../src/database/migrations/2026_09_09_183137_create_subjects_table.php) | [SubjectRegistrationService](../src/app/Services/Social/Subject/SubjectRegistrationService.php) применяет trim и mb_strtolower. Синонимы могут создать разные темы |
| Тезис | FK subject_id допускает NULL, [160052_add_subject_id_to_claims_table](../src/database/migrations/2026_09_17_160052_add_subject_id_to_claims_table.php) | Удаление темы обнуляет ссылку. Семантическое совпадение проверяет сервис, ограничения UNIQUE по смыслу нет |
| Упоминание | [144705_create_claim_occurrences_table](../src/database/migrations/2026_10_15_144705_create_claim_occurrences_table.php) задаёт UNIQUE (claim_id, social_post_version_id) | Повтор оставляет первую формулировку. Удаление тезиса или версии каскадно удаляет связь |

У [поста](../src/database/migrations/2026_07_20_000004_create_social_posts_table.php) также есть необязательные ссылки на другие посты для ответа, цитаты и репоста. Регистрация не строит по ним граф доказательств.

## Указатели и история

[000006_add_current_version_foreign_key_to_social_posts_table](../src/database/migrations/2026_07_20_000006_add_current_version_foreign_key_to_social_posts_table.php) и [091651_add_current_verification_id_to_claims_table](../src/database/migrations/2026_09_02_091651_add_current_verification_id_to_claims_table.php) задают ссылки на отдельные ID. Сам по себе такой FK не проверяет совпадение владельца. [SocialPostRegistrationService::registerVersion](../src/app/Services/Social/SocialPostRegistrationService.php#L164) ищет текущую версию через отношение поста. [153206_drop_unused_social_post_state](../src/database/migrations/2026_12_04_153206_drop_unused_social_post_state.php) проверяет старые указатели и удаляет дублирующий is_current.

[ClaimVerificationService::getOrStart](../src/app/Services/Social/Claim/Verification/ClaimVerificationService.php#L15) переиспользует текущую строку даже после завершения. Связь один ко многим не гарантирует отдельную историю всех запусков. В [ClaimVerification](../src/app/Models/ClaimVerification.php) сохраняются статус, вердикт, confidence и время. Ветка агрегации передаёт в complete только вердикт и объект проверки.

## Векторные данные

[131157_update_claims_table_structure](../src/database/migrations/2026_08_31_131157_update_claims_table_structure.php) добавляет nullable embedding размерности 1536. [Claim](../src/app/Models/Claim.php) приводит вектор к массиву. Старый IVFFlat относится к [134117_create_chunk_embeddings_table](../src/database/migrations/2026_03_13_134117_create_chunk_embeddings_table.php). [153201_drop_legacy_chat_and_document_rag_tables](../src/database/migrations/2026_12_04_153201_drop_legacy_chat_and_document_rag_tables.php) удаляет эту таблицу. В актуальных миграциях нет отдельного векторного индекса для claims.embedding. [Как используются векторы](cases/semantic-deduplication-and-evidence-retrieval.md).
