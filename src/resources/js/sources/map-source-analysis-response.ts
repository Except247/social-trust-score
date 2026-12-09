import type {
    ClaimVerificationStatus,
    ClaimVerdict,
    ParseSocialPostResponse,
    SocialPostViewModel,
} from '../types/source-analysis'

const verificationStatusLabels: Record<ClaimVerificationStatus, string> = {
    pending: 'Ожидает проверки',
    processing: 'Проверяется',
    completed: 'Проверка завершена',
    failed: 'Ошибка проверки',
}

const verdictLabels: Record<ClaimVerdict, string> = {
    confirmed: 'Подтверждено',
    refuted: 'Опровергнуто',
    unresolved: 'Недостаточно данных',
}

export const mapSourceAnalysisResponse = (data: ParseSocialPostResponse): SocialPostViewModel => {
    if (data.source.platformDetails.type !== 'twitter') {
        throw new Error(`Unsupported social post details: ${data.source.platformDetails.type}`)
    }

    return {
        analysis: data.source.analysis == null ? null : {
            claims: data.source.analysis.claims.map((claim) => ({
                id: claim.id,
                text: claim.textClaim,
                normalizedText: claim.normalizedClaim,
                subjectName: claim.subject?.name ?? null,
                verification: {
                    statusLabel: verificationStatusLabels[claim.verification.status],
                    verdictLabel: claim.verification.verdict === null
                        ? null
                        : verdictLabels[claim.verification.verdict],
                    confidence: claim.verification.confidence,
                    checkedAt: claim.verification.checkedAt === null
                        ? null
                        : new Date(claim.verification.checkedAt).toLocaleString('ru-RU'),
                },
            })),
        },
        analyzedAt: new Date().toLocaleString('ru-RU'),
        platform: data.source.platform,
        text: data.source.textContent,
        details: data.source.platformDetails,
        media: data.source.media ?? [],
        publishedAt: data.source.publishDate,
        language: data.source.language,
        textLength: data.source.textContent.length,
    }
}
