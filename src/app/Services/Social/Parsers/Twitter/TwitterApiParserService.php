<?php

declare(strict_types=1);

namespace App\Services\Social\Parsers\Twitter;

use App\Data\Social\ParsedData\Twitter\TwitterContentPostData;

final readonly class TwitterApiParserService
{
    public function __construct(
        private TwitterApiService $apiService,
    ) {}

    public function parse(TwitterContentPostData $postData): TwitterContentPostData
    {
        // Если ID уже получен из HTML, API не вызываем.
        if ($postData->author->externalId !== null) {
            return $postData;
        }

        $externalId = $this->apiService->findUserIdByUsername(
            $postData->author->username,
        );

        // Если API не нашёл пользователя, возвращаем исходные данные.
        if ($externalId === null) {
            return $postData;
        }

        return $postData->withAuthor(
            $postData->author->withExternalId($externalId),
        );
    }
}
