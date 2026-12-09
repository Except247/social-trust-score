export interface TwitterAuthorResponse {
    externalId: string | null
    username: string
    handle: string
    displayName: string
    profileUrl: string
    websiteUrl: string | null
    description: string | null
    location: string | null
    avatarUrl: string | null
    bannerUrl: string | null
    verified: boolean | null
    official: boolean | null
    protected: boolean | null
    registeredAt: string | null
    followersCount: number | null
    followingCount: number | null
    postsCount: number | null
    likesCount: number | null
    mediaCount: number | null
    listedCount: number | null
}

export interface TwitterMediaResponse {
    externalMediaId: string | null
    type: string
    sourceUrl: string
    previewUrl: string | null
    mimeType: string | null
    width: number | null
    height: number | null
    durationMs: number | null
    altText: string | null
    position: number
    isPreview: boolean
}

export interface TwitterPostMetricsResponse {
    replies: number | null
    reposts: number | null
    quotes: number | null
    likes: number | null
    bookmarks: number | null
    views: number | null
}

export interface TwitterPostDetailsResponse {
    type: 'twitter'
    author: TwitterAuthorResponse
    metrics: TwitterPostMetricsResponse
    hashtags: string[]
    mentions: string[]
    links: string[]
    isReply: boolean
    isQuotePost: boolean
    quotedPostId: string | null
    conversationId: string | null
}

export type ClaimVerificationStatus = 'pending' | 'processing' | 'completed' | 'failed'
export type ClaimVerdict = 'confirmed' | 'refuted' | 'unresolved'

export interface ClaimVerification {
    status: ClaimVerificationStatus
    verdict: ClaimVerdict | null
    confidence: number | null
    checkedAt: string | null
}

export interface ClaimSubject {
    id: number
    name: string
}

export interface ClaimAnalysis {
    id: number
    textClaim: string
    normalizedClaim: string
    subject: ClaimSubject | null
    verification: ClaimVerification
}

export interface SocialPostAnalysis {
    claims: ClaimAnalysis[]
}

export interface ClaimAnalysisViewModel {
    id: number
    text: string
    normalizedText: string
    subjectName: string | null
    verification: {
        statusLabel: string
        verdictLabel: string | null
        confidence: number | null
        checkedAt: string | null
    }
}

export interface SocialPostAnalysisViewModel {
    claims: ClaimAnalysisViewModel[]
}

export interface SocialPostResponse {
    platform: string
    externalPostId: string
    url: string
    textContent: string
    publishDate: string | null
    language: string | null
    media: TwitterMediaResponse[]
    platformDetails: TwitterPostDetailsResponse
    analysis?: SocialPostAnalysis | null
}

export interface ParseSocialPostResponse {
    status: 'completed'
    source: SocialPostResponse
}

export interface SocialPostViewModel {
    analysis: SocialPostAnalysisViewModel | null
    analyzedAt: string
    platform: string
    text: string
    details: TwitterPostDetailsResponse
    media: TwitterMediaResponse[]
    publishedAt: string | null
    language: string | null
    textLength: number
}
