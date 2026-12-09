<script setup lang="ts">
import { computed, ref } from 'vue'
import axios from 'axios'
import TwitterPostPreview from '../components/sources/TwitterPostPreview.vue'
import { mapSourceAnalysisResponse } from '../sources/map-source-analysis-response'
import type { ParseSocialPostResponse, SocialPostViewModel } from '../types/source-analysis'

type SourceInputType = 'url' | 'file' | 'manual'
type AnalysisStatus = 'idle' | 'loading' | 'completed' | 'error'
type Language = 'auto' | 'en' | 'ru'
type PlannedTask = 'full' | 'trust' | 'contradictions' | 'claims'

const activeInputType = ref<SourceInputType>('url')
const analysisStatus = ref<AnalysisStatus>('idle')
const showAdvanced = ref(false)

const sourceUrl = ref('')
const manualText = ref('')
const selectedFile = ref<File | null>(null)

const language = ref<Language>('auto')
const plannedTask = ref<PlannedTask>('full')
const errorMessage = ref('')

const analysisResult = ref<SocialPostViewModel | null>(null)

const canSubmit = computed(() => {
    if (analysisStatus.value === 'loading') {
        return false
    }

    if (activeInputType.value === 'url') {
        return sourceUrl.value.trim().length > 0
    }

    if (activeInputType.value === 'file') {
        return selectedFile.value !== null
    }

    if (activeInputType.value === 'manual') {
        return manualText.value.trim().length > 0
    }

    return false
})

const detectedSourceType = computed(() => {
    if (activeInputType.value === 'manual') {
        return 'Ручной ввод'
    }

    if (activeInputType.value === 'file') {
        return selectedFile.value?.name ?? 'Файл'
    }

    const url = sourceUrl.value.trim().toLowerCase()

    if (!url) {
        return 'Не определено'
    }

    if (url.includes('twitter.com') || url.includes('x.com')) {
        return 'Twitter/X Post'
    }

    if (url.includes('reddit.com')) {
        return 'Reddit Post'
    }

    if (url.includes('youtube.com') || url.includes('youtu.be')) {
        return 'YouTube'
    }

    try {
        const hostname = new URL(sourceUrl.value).hostname

        return hostname.replace(/^www\./, '')
    } catch {
        return 'Веб-страница'
    }
})

const sourceTypeConfidence = computed(() => {
    if (detectedSourceType.value === 'Не определено') {
        return 'Ожидает данных'
    }

    return 'Высокая уверенность'
})

const resetResult = () => {
    analysisStatus.value = 'idle'
    analysisResult.value = null
    errorMessage.value = ''
}

const setInputType = (type: SourceInputType) => {
    activeInputType.value = type
    resetResult()
}

const handleFileChange = (event: Event) => {
    const input = event.target as HTMLInputElement

    selectedFile.value = input.files?.[0] ?? null
    resetResult()
}

const analyzeSource = async () => {
    if (!canSubmit.value) {
        return
    }

    analysisStatus.value = 'loading'
    errorMessage.value = ''
    analysisResult.value = null

    try {
        const payload = {
            inputType: activeInputType.value,
            url: activeInputType.value === 'url' ? sourceUrl.value : null,
            text: activeInputType.value === 'manual' ? manualText.value : null,
            sourceType: detectedSourceType.value,
            language: language.value,
            taskType: plannedTask.value,
        }

        const response = await axios.post<ParseSocialPostResponse>(
            '/api/sources/analyze',
            payload,
            {
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                },
            }
        )

        analysisResult.value = mapSourceAnalysisResponse(response.data)
        analysisStatus.value = 'completed'
    } catch (error) {
        analysisStatus.value = 'error'
        errorMessage.value = axios.isAxiosError(error)
            ? error.response?.data?.message ?? 'Не удалось проанализировать источник. Попробуйте ещё раз.'
            : 'Не удалось проанализировать источник. Попробуйте ещё раз.'
    }
}

const importFromFile = () => {
    activeInputType.value = 'file'
}

const addSource = () => {
    resetResult()
    sourceUrl.value = ''
    manualText.value = ''
    selectedFile.value = null
    activeInputType.value = 'url'
}
</script>

<template>
    <div class="sources-page">
        <div class="page-header">
            <div>
                <div class="breadcrumbs">
                    Источники <span>/</span> Добавить источник
                </div>

                <h1>Добавить новый источник</h1>
                <p>Укажите ссылку, файл или ручное описание источника для анализа системой</p>
            </div>

            <div class="page-actions">
                <button
                    class="button button-secondary"
                    type="button"
                    @click="importFromFile"
                >
                    Импорт из файла
                </button>

                <button
                    class="button button-primary"
                    type="button"
                    @click="addSource"
                >
                    + Добавить источник
                </button>
            </div>
        </div>

        <section class="card source-form-card">
            <div class="source-form-layout">
                <div class="source-form-main">
                    <div class="input-tabs">
                        <button
                            type="button"
                            :class="{ active: activeInputType === 'url' }"
                            @click="setInputType('url')"
                        >
                            URL
                        </button>

                        <button
                            type="button"
                            :class="{ active: activeInputType === 'file' }"
                            @click="setInputType('file')"
                        >
                            Файл
                        </button>

                        <button
                            type="button"
                            :class="{ active: activeInputType === 'manual' }"
                            @click="setInputType('manual')"
                        >
                            Ручной ввод
                        </button>
                    </div>

                    <div v-if="activeInputType === 'url'" class="form-group">
                        <label>URL источника</label>
                        <input
                            v-model="sourceUrl"
                            type="url"
                            placeholder="https://example.com/source"
                            @input="resetResult"
                        >

                        <p class="hint">
                            Поддерживаются: веб-страницы, Twitter/X, Reddit, YouTube, форумы, вики и другие публичные источники.
                        </p>
                    </div>

                    <div v-if="activeInputType === 'file'" class="form-group">
                        <label>Файл источника</label>
                        <input
                            type="file"
                            accept=".pdf,.doc,.docx,.txt,.md"
                            @change="handleFileChange"
                        >

                        <p v-if="selectedFile" class="hint">
                            Выбран файл: {{ selectedFile.name }}
                        </p>

                        <p v-else class="hint">
                            Поддерживаются PDF, DOCX, TXT и Markdown-файлы.
                        </p>
                    </div>

                    <div v-if="activeInputType === 'manual'" class="form-group">
                        <label>Ручное описание источника</label>
                        <textarea
                            v-model="manualText"
                            rows="7"
                            placeholder="Опишите источник, автора, контекст получения информации и саму информацию"
                            @input="resetResult"
                        />
                    </div>

                    <button
                        class="advanced-button"
                        type="button"
                        @click="showAdvanced = !showAdvanced"
                    >
                        Дополнительные параметры {{ showAdvanced ? '↑' : '↓' }}
                    </button>

                    <div v-if="showAdvanced" class="form-group">
                        <label>Комментарий к анализу</label>
                        <textarea
                            rows="4"
                            placeholder="Например: проверить только фактические утверждения, игнорировать мнение автора, найти первоисточник"
                        />
                    </div>
                </div>

                <aside class="source-settings">
                    <div class="form-group">
                        <label>Тип источника</label>

                        <div class="detected-source">
                            <span>{{ detectedSourceType }}</span>
                            <strong>{{ sourceTypeConfidence }}</strong>
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Язык содержимого</label>

                        <select v-model="language">
                            <option value="auto">Автоматически</option>
                            <option value="en">Английский</option>
                            <option value="ru">Русский</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Планируемая задача</label>

                        <select v-model="plannedTask">
                            <option value="full">Полный анализ</option>
                            <option value="trust">Только оценка доверия</option>
                            <option value="contradictions">Поиск противоречий</option>
                            <option value="claims">Извлечение утверждений</option>
                        </select>
                    </div>
                </aside>
            </div>

            <div class="form-footer">
                <button
                    class="button button-primary"
                    type="button"
                    :disabled="!canSubmit"
                    @click="analyzeSource"
                >
                    {{ analysisStatus === 'loading' ? 'Анализируем...' : 'Анализировать источник' }}
                </button>

                <span>Это может занять 15–60 секунд</span>
            </div>

            <p v-if="analysisStatus === 'error'" class="form-error">
                {{ errorMessage }}
            </p>
        </section>

        <section
            v-if="analysisStatus === 'completed' && analysisResult"
            class="card analysis-card"
        >
            <div class="analysis-header">
                <div>
                    <h2>
                        Данные публикации
                        <span class="status-badge">Публикация получена</span>
                    </h2>

                    <p>Публикация получена {{ analysisResult.analyzedAt }}</p>
                </div>

            </div>

            <div class="analysis-layout">
                <main class="analysis-main">
                    <div class="inner-card">
                        <h3>Информация о публикации</h3>
                        <div class="info-list">
                            <div><span>Платформа:</span><strong>{{ analysisResult.platform }}</strong></div>
                            <div><span>Автор:</span><strong>{{ analysisResult.details.author.displayName || analysisResult.details.author.handle }}</strong></div>
                            <div><span>Дата:</span><strong>{{ analysisResult.publishedAt ?? 'Дата недоступна' }}</strong></div>
                            <div><span>Язык:</span><strong>{{ analysisResult.language ?? 'Не определён' }}</strong></div>
                            <div><span>Длина текста:</span><strong>{{ analysisResult.textLength }} символов</strong></div>
                        </div>
                    </div>
                    <div class="inner-card summary-card">
                        <h3>Результат анализа</h3>
                        <p v-if="analysisResult.analysis === null">Анализ не выполнен</p>
                        <template v-else>
                            <p>Найдено утверждений: {{ analysisResult.analysis.claims.length }}</p>
                            <template v-if="analysisResult.analysis.claims.length === 0">
                                <p><strong>Проверяемые утверждения не обнаружены</strong></p>
                                <p>Анализ выполнен, но фактических утверждений для проверки не найдено.</p>
                            </template>
                            <div v-else class="claims-list">
                                <article
                                    v-for="(claim, index) in analysisResult.analysis.claims"
                                    :key="claim.id"
                                    class="inner-card claim-card"
                                >
                                    <h4 class="claim-card__kind">Утверждение {{ index + 1 }}</h4>
                                    <p class="claim-card__text"><strong>Исходное утверждение:</strong> {{ claim.text }}</p>
                                    <p class="claim-card__text"><strong>Нормализованное утверждение:</strong> {{ claim.normalizedText }}</p>
                                    <div class="claim-card__meta">
                                        <span>Предмет утверждения: {{ claim.subjectName ?? 'Не указан' }}</span>
                                        <span>Состояние проверки: {{ claim.verification.statusLabel }}</span>
                                        <span>Вердикт: {{ claim.verification.verdictLabel ?? 'Не вынесен' }}</span>
                                        <span v-if="claim.verification.confidence !== null">Уверенность: {{ claim.verification.confidence }}</span>
                                        <span v-if="claim.verification.checkedAt">Дата проверки: {{ claim.verification.checkedAt }}</span>
                                    </div>
                                </article>
                            </div>
                        </template>
                    </div>
                </main>

                <aside class="twitter-preview-column">
                    <TwitterPostPreview
                        :author="analysisResult.details.author"
                        :text="analysisResult.text"
                        :hashtags="analysisResult.details.hashtags"
                        :mentions="analysisResult.details.mentions"
                        :links="analysisResult.details.links"
                        :media="analysisResult.media"
                        :published-at="analysisResult.publishedAt"
                        :metrics="analysisResult.details.metrics"
                        :is-reply="analysisResult.details.isReply"
                        :is-quote-post="analysisResult.details.isQuotePost"
                        :quoted-post-id="analysisResult.details.quotedPostId"
                        :conversation-id="analysisResult.details.conversationId"
                        :text-truncated="false"
                    />
                    <p v-if="[
                        analysisResult.details.metrics.replies,
                        analysisResult.details.metrics.reposts,
                        analysisResult.details.metrics.likes,
                        analysisResult.details.metrics.views,
                    ].every((value) => value === null)" class="metrics-note">
                        Метрики публикации недоступны.
                    </p>
                </aside>
            </div>
        </section>
    </div>
</template>
