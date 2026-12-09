<script setup lang="ts">
import {computed} from 'vue'

interface TwitterAuthor {
    displayName: string | null
    handle: string | null
    profileUrl: string
    websiteUrl: string | null
    description: string | null
    location: string | null
    avatarUrl: string | null
    verified: boolean | null
    registeredAt: string | null
    followersCount: number | null
    followingCount: number | null
    postsCount: number | null
}

interface TwitterMedia {
    externalMediaId: string | null
    sourceUrl: string | null
    previewUrl: string | null
    altText: string | null
    position: number
}

interface TwitterMetrics {
    replies: number | null
    reposts: number | null
    quotes: number | null
    likes: number | null
    bookmarks: number | null
    views: number | null
}

const props = defineProps<{
    author: TwitterAuthor
    text: string | null
    hashtags: string[] | null
    mentions: string[] | null
    links: string[] | null
    media: TwitterMedia[] | null
    publishedAt: string | null
    metrics: TwitterMetrics
    isReply: boolean
    isQuotePost: boolean
    quotedPostId: string | null
    conversationId: string | null
    textTruncated?: boolean
}>()

const mediaWithSource = computed(() =>
    (props.media ?? []).filter((item) => item.previewUrl || item.sourceUrl)
)

const authorInitial = computed(() =>
    (props.author.displayName ?? props.author.handle ?? 'X').trim().charAt(0).toUpperCase()
)

const formatDate = (value: string | null) => {
    if (!value) return 'Дата недоступна'

    const date = new Date(value)
    return Number.isNaN(date.getTime())
        ? value
        : new Intl.DateTimeFormat('ru-RU', {
            day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
        }).format(date)
}

const formatMetric = (value: number | null) => {
    if (value === null) return '—'
    return new Intl.NumberFormat('ru-RU', {notation: 'compact', maximumFractionDigits: 1}).format(value)
}

const normalizedHashtag = (tag: string) => `#${tag.replace(/^#/, '')}`

const availableAuthorStats = computed(() => [
    {label: 'читателей', value: props.author.followersCount},
    {label: 'читаемых', value: props.author.followingCount},
    {label: 'публикаций', value: props.author.postsCount},
].filter((item): item is { label: string; value: number } => item.value !== null))
</script>

<template>
    <article class="twitter-preview" aria-label="Предпросмотр публикации Twitter/X">
        <header class="twitter-preview__header">
            <img
                v-if="author.avatarUrl"
                class="twitter-preview__avatar"
                :src="author.avatarUrl"
                :alt="`Аватар ${author.displayName ?? author.handle ?? 'автора'}`"
                loading="lazy"
            >
            <div v-else class="twitter-preview__avatar twitter-preview__avatar--fallback">
                {{ authorInitial }}
            </div>

            <div class="twitter-preview__identity">
                <strong>
                    {{ author.displayName ?? 'Неизвестный автор' }}
                    <span v-if="author.verified" class="twitter-preview__verified"
                          title="Подтверждённый аккаунт">✓</span>
                </strong>
                <span>{{ author.handle ?? 'Имя пользователя недоступно' }}</span>
            </div>

            <span class="twitter-preview__x" aria-hidden="true">𝕏</span>
        </header>

        <div
            v-if="author.description || author.location || author.websiteUrl || author.registeredAt || availableAuthorStats.length"
            class="twitter-preview__profile">
            <p v-if="author.description">{{ author.description }}</p>
            <div v-if="author.location || author.websiteUrl || author.registeredAt"
                 class="twitter-preview__profile-meta">
                <span v-if="author.location">{{ author.location }}</span>
                <a v-if="author.websiteUrl" :href="author.websiteUrl" target="_blank"
                   rel="noopener noreferrer">{{ author.websiteUrl }}</a>
                <span v-if="author.registeredAt">На X с {{ formatDate(author.registeredAt) }}</span>
            </div>
            <div v-if="availableAuthorStats.length" class="twitter-preview__profile-stats">
                <span v-for="stat in availableAuthorStats" :key="stat.label"><strong>{{
                        formatMetric(stat.value)
                    }}</strong> {{ stat.label }}</span>
            </div>
        </div>

        <p class="twitter-preview__text">{{ text ?? 'Текст публикации недоступен' }}</p>
        <p v-if="textTruncated" class="twitter-preview__notice">Текст публикации может быть сокращён.</p>

        <div v-if="hashtags?.length" class="twitter-preview__hashtags">
            <span v-for="tag in hashtags" :key="tag">{{ normalizedHashtag(tag) }}</span>
        </div>

        <div v-if="mentions?.length" class="twitter-preview__hashtags">
            <span v-for="mention in mentions" :key="mention">@{{ mention.replace(/^@/, '') }}</span>
        </div>

        <div v-if="links?.length" class="twitter-preview__links">
            <a v-for="link in links" :key="link" :href="link" target="_blank" rel="noopener noreferrer">{{ link }}</a>
        </div>

        <p v-if="isReply || isQuotePost" class="twitter-preview__notice">
            {{ isReply ? `Ответ${conversationId ? ` в обсуждении ${conversationId}` : ''}` : '' }}
            {{ isReply && isQuotePost ? ' · ' : '' }}
            {{ isQuotePost ? `Цитирует публикацию${quotedPostId ? ` ${quotedPostId}` : ''}` : '' }}
        </p>

        <div v-if="mediaWithSource.length" class="twitter-preview__media"
             :class="`twitter-preview__media--${Math.min(mediaWithSource.length, 4)}`">
            <img
                v-for="item in mediaWithSource"
                :key="item.externalMediaId ?? item.previewUrl ?? item.sourceUrl ?? item.position"
                :src="item.previewUrl ?? item.sourceUrl ?? undefined"
                :alt="item.altText ?? 'Медиа публикации'"
                loading="lazy"
            >
        </div>

        <div class="twitter-preview__meta">
            <time :datetime="publishedAt ?? undefined">{{ formatDate(publishedAt) }}</time>
            <template v-if="metrics.views !== null">
                <span>·</span>
                <strong>{{ formatMetric(metrics.views) }}</strong> просмотров
            </template>
        </div>

        <footer class="twitter-preview__metrics">
            <span class="twitter-preview__metric" title="Ответы">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path d="M115.9 448.9C83.3 408.6 64 358.4 64 304C64 171.5 178.6 64 320 64C461.4 64 576 171.5 576 304C576 436.5 461.4 544 320 544C283.5 544 248.8 536.8 217.4 524L101 573.9C97.3 575.5 93.5 576 89.5 576C75.4 576 64 564.6 64 550.5C64 546.2 65.1 542 67.1 538.3L115.9 448.9zM153.2 418.7C165.4 433.8 167.3 454.8 158 471.9L140 505L198.5 479.9C210.3 474.8 223.7 474.7 235.6 479.6C261.3 490.1 289.8 496 319.9 496C437.7 496 527.9 407.2 527.9 304C527.9 200.8 437.8 112 320 112C202.2 112 112 200.8 112 304C112 346.8 127.1 386.4 153.2 418.7z"/></svg>
                <span class="twitter-preview__metric-label">Ответы: </span>{{ formatMetric(metrics.replies) }}
            </span>
            <span class="twitter-preview__metric" title="Репосты">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path d="M150.6 105.4C138.1 92.9 117.8 92.9 105.3 105.4L41.3 169.4C32.1 178.6 29.4 192.3 34.4 204.3C39.4 216.3 51.1 224 64 224L96 224L96 448C96 501 139 544 192 544L320 544C337.7 544 352 529.7 352 512C352 494.3 337.7 480 320 480L192 480C174.3 480 160 465.7 160 448L160 224L192 224C204.9 224 216.6 216.2 221.6 204.2C226.6 192.2 223.8 178.5 214.7 169.3L150.7 105.3zM489.4 534.6C501.9 547.1 522.2 547.1 534.7 534.6L598.7 470.6C607.9 461.4 610.6 447.7 605.6 435.7C600.6 423.7 588.9 416 576 416L544 416L544 192C544 139 501 96 448 96L320 96C302.3 96 288 110.3 288 128C288 145.7 302.3 160 320 160L448 160C465.7 160 480 174.3 480 192L480 416L448 416C435.1 416 423.4 423.8 418.4 435.8C413.4 447.8 416.2 461.5 425.3 470.7L489.3 534.7z"/></svg>
                <span class="twitter-preview__metric-label">Репосты: </span>{{ formatMetric(metrics.reposts) }}
            </span>
            <span class="twitter-preview__metric" title="Лайки">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path d="M442.9 144C415.6 144 389.9 157.1 373.9 179.2L339.5 226.8C335 233 327.8 236.7 320.1 236.7C312.4 236.7 305.2 233 300.7 226.8L266.3 179.2C250.3 157.1 224.6 144 197.3 144C150.3 144 112.2 182.1 112.2 229.1C112.2 279 144.2 327.5 180.3 371.4C221.4 421.4 271.7 465.4 306.2 491.7C309.4 494.1 314.1 495.9 320.2 495.9C326.3 495.9 331 494.1 334.2 491.7C368.7 465.4 419 421.3 460.1 371.4C496.3 327.5 528.2 279 528.2 229.1C528.2 182.1 490.1 144 443.1 144zM335 151.1C360 116.5 400.2 96 442.9 96C516.4 96 576 155.6 576 229.1C576 297.7 533.1 358 496.9 401.9C452.8 455.5 399.6 502 363.1 529.8C350.8 539.2 335.6 543.9 320 543.9C304.4 543.9 289.2 539.2 276.9 529.8C240.4 502 187.2 455.5 143.1 402C106.9 358.1 64 297.7 64 229.1C64 155.6 123.6 96 197.1 96C239.8 96 280 116.5 305 151.1L320 171.8L335 151.1z"/></svg>
                <span class="twitter-preview__metric-label">Лайки: </span>{{ formatMetric(metrics.likes) }}
            </span>
            <span class="twitter-preview__metric" title="Просмотры">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 640"><path d="M96 96C113.7 96 128 110.3 128 128L128 464C128 472.8 135.2 480 144 480L544 480C561.7 480 576 494.3 576 512C576 529.7 561.7 544 544 544L144 544C99.8 544 64 508.2 64 464L64 128C64 110.3 78.3 96 96 96zM208 288C225.7 288 240 302.3 240 320L240 384C240 401.7 225.7 416 208 416C190.3 416 176 401.7 176 384L176 320C176 302.3 190.3 288 208 288zM352 224L352 384C352 401.7 337.7 416 320 416C302.3 416 288 401.7 288 384L288 224C288 206.3 302.3 192 320 192C337.7 192 352 206.3 352 224zM432 256C449.7 256 464 270.3 464 288L464 384C464 401.7 449.7 416 432 416C414.3 416 400 401.7 400 384L400 288C400 270.3 414.3 256 432 256zM576 160L576 384C576 401.7 561.7 416 544 416C526.3 416 512 401.7 512 384L512 160C512 142.3 526.3 128 544 128C561.7 128 576 142.3 576 160z"/></svg>
                <span class="twitter-preview__metric-label">Просмотры: </span>{{ formatMetric(metrics.views) }}
            </span>
        </footer>
    </article>
</template>

<style scoped lang="scss">
.twitter-preview {
    width: 100%;
    min-width: 0;
    overflow: hidden;
    color: #e7e9ea;
    background: #000;
    border: 1px solid #2f3336;
    border-radius: 16px;
    padding: 20px;
}

.twitter-preview__header {
    display: flex;
    align-items: center;
    gap: 12px;
}

.twitter-preview__avatar {
    width: 48px;
    height: 48px;
    flex: 0 0 48px;
    border-radius: 50%;
    object-fit: cover;
}

.twitter-preview__avatar--fallback {
    display: grid;
    place-items: center;
    background: #1d9bf0;
    color: #fff;
    font-weight: 700;
}

.twitter-preview__identity {
    min-width: 0;
    display: flex;
    flex: 1;
    flex-direction: column;
    line-height: 1.25;
}

.twitter-preview__identity strong, .twitter-preview__identity > span {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.twitter-preview__identity > span {
    color: #71767b;
    font-size: 14px;
}

.twitter-preview__verified {
    display: inline-grid;
    place-items: center;
    width: 16px;
    height: 16px;
    color: #fff;
    background: #1d9bf0;
    border-radius: 50%;
    font-size: 11px;
}

.twitter-preview__x {
    align-self: flex-start;
    font-size: 22px;
}

.twitter-preview__profile {
    margin-top: 14px;
    color: #e7e9ea;
    font-size: 14px;
}

.twitter-preview__profile p {
    margin: 0;
    white-space: pre-wrap;
}

.twitter-preview__profile-meta, .twitter-preview__profile-stats {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 14px;
    margin-top: 8px;
    color: #71767b;
}

.twitter-preview__profile-meta a {
    color: #1d9bf0;
    overflow-wrap: anywhere;
}

.twitter-preview__profile-stats strong {
    color: #e7e9ea;
}

.twitter-preview__text {
    margin: 18px 0 0;
    color: inherit;
    font-size: 17px;
    line-height: 1.45;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.twitter-preview__notice {
    margin-top: 8px;
    color: #f59e0b;
    font-size: 13px;
}

.twitter-preview__hashtags {
    display: flex;
    flex-wrap: wrap;
    gap: 5px 10px;
    margin-top: 10px;
    color: #1d9bf0;
    overflow-wrap: anywhere;
}

.twitter-preview__links {
    display: grid;
    gap: 4px;
    margin-top: 10px;
}

.twitter-preview__links a {
    color: #1d9bf0;
    overflow-wrap: anywhere;
}

.twitter-preview__media {
    display: grid;
    gap: 2px;
    max-width: 100%;
    margin-top: 16px;
    overflow: hidden;
    border: 1px solid #2f3336;
    border-radius: 14px;
}

.twitter-preview__media img {
    display: block;
    width: 100%;
    max-width: 100%;
    height: auto;
    object-fit: contain;
    background: #0f0f0f;
}

.twitter-preview__media--2, .twitter-preview__media--3, .twitter-preview__media--4 {
    grid-template-columns: repeat(2, minmax(0, 1fr));
}

.twitter-preview__media--2 img, .twitter-preview__media--3 img, .twitter-preview__media--4 img {
    height: 180px;
    object-fit: cover;
}

.twitter-preview__meta {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
    margin-top: 16px;
    color: #71767b;
    font-size: 14px;
}

.twitter-preview__meta strong {
    color: #e7e9ea;
}

.twitter-preview__metrics {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    gap: 12px;
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid #2f3336;
    color: #71767b;
}

.twitter-preview__metric {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 13px;
    white-space: nowrap;
}

.twitter-preview__metric svg {
    display: block;
    width: 18px;
    height: 18px;
    flex-shrink: 0;
    fill: currentColor;
    color: #71767b;
}

.twitter-preview__metric-label {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
}

@media (max-width: 480px) {
    .twitter-preview {
        padding: 16px;
        border-radius: 12px;
    }
    .twitter-preview__metrics {
        gap: 8px;
    }
    .twitter-preview__metric {
        gap: 4px;
        font-size: 12px;
    }
    .twitter-preview__metric svg {
        width: 16px;
        height: 16px;
    }
    .twitter-preview__media--2 img, .twitter-preview__media--3 img, .twitter-preview__media--4 img {
        height: 130px;
    }
}
</style>
