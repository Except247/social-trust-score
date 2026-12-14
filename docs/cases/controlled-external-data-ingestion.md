# Controlled External Data Ingestion

[Карта решений](../engineering-decisions.md) · [Модель данных](../data-model.md) · [Ограничения](../current-limitations.md)

## Постановка задачи

Получить текст именно указанной публикации и собрать данные автора из доступных источников.

## Техническая проблема

HTTP-ответ может перенаправить на вход, содержать другой пост или превью. У автора может отсутствовать внешний ID, необходимый для регистрации.

## Требования и инварианты

Загрузчик поста допускает HTTPS на x.com и twitter.com с вариантами www, без явного порта и учётных данных. При каждом переходе сохраняется ID публикации. API поиска пользователя вызывается только при отсутствии ID после HTML.

## Реализация и ссылки на код

1. [TwitterPostParserService::parse](../../src/app/Services/Social/Parsers/Twitter/TwitterPostParserService.php#L18) разбирает URL, получает HTML-данные и передаёт их на дополнительную обработку.
2. [TwitterPostHtmlLoader::load](../../src/app/Services/Social/Parsers/Twitter/TwitterPostHtmlLoader.php#L34) переводит http в https и проверяет URL. [NativePublicHostResolver::resolvesOnlyToPublicAddresses](../../src/app/Services/Social/Security/NativePublicHostResolver.php#L11) проверяет полученные IPv4. Автоматические переходы отключены. [TwitterPostHtmlLoader::redirectUrl](../../src/app/Services/Social/Parsers/Twitter/TwitterPostHtmlLoader.php#L108) разрешает относительный адрес и повторно сверяет назначение. Допустимо до трёх переходов.
3. При успешном ответе проверяются тип HTML или XHTML, размер и непустое тело. [TwitterHtmlParserService::parseHtml](../../src/app/Services/Social/Parsers/Twitter/TwitterHtmlParserService.php#L44) проверяет доступность страницы и заявленный ID, извлекает текст и метаданные. [TwitterAuthorHtmlParserService::parse](../../src/app/Services/Social/Parsers/Twitter/TwitterAuthorHtmlParserService.php#L35) отдельно обрабатывает профиль.
4. [TwitterApiParserService::parse](../../src/app/Services/Social/Parsers/Twitter/TwitterApiParserService.php#L15) оставляет уже известный ID. Иначе [TwitterApiService::findUserIdByUsername](../../src/app/Services/Social/Parsers/Twitter/TwitterApiService.php#L16) обращается к X API. При 404 возвращается null, исходные данные остаются без ID, а [SocialPostRegistrationService::registerAccount](../../src/app/Services/Social/SocialPostRegistrationService.php#L88) отклоняет их.

## Вариант для сравнения

Можно использовать официальный API публикаций как основной источник при доступном тарифе и лимитах. В текущем маршруте [TwitterApiPostPayloadProvider](../../src/app/Services/Social/PayloadProviders/TwitterApiPostPayloadProvider.php) не участвует.

## Преимущества и ограничения

При известном ID экономится запрос к X API. HTML зависит от разметки платформы. Тайм-ауты подключения и запроса загрузчика поста составляют 10 и 20 секунд. Проверка размера выполняется после получения тела. У профиля отдельный путь загрузки, гарантии загрузчика поста к нему автоматически не применяются.

## Инженерные компетенции

HTTP-интеграции, нормализация данных, контроль переходов и разграничение ошибок поставщиков.

## Сценарии проверки корректности

В изолированной проверке подменить HTTP-ответы и [PublicHostResolverInterface](../../src/app/Domain/Social/Contracts/PublicHostResolverInterface.php). Не требуется действующий ключ.

| Условие | Ожидание |
|---|---|
| Переход на иной ID публикации | UnsupportedTwitterHtmlRedirectException до загрузки другой публикации |
| Ответ 429 загрузчика поста | TwitterHtmlRateLimitException |
| HTML уже содержит ID автора | Нет вызова поиска пользователя через X API |
| ID отсутствует и поиск вернул 404 | DTO без ID, регистрация отклонена |
