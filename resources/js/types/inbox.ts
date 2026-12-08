export type ReplyState =
    | 'awaiting'
    | 'cannot_reply'
    | 'replied'
    | 'draft'
    | 'approved'
    | 'posting'
    | 'posted'
    | 'needs_changes'
    | 'blocked'
    | 'failed';

export type DraftStatus =
    | 'draft'
    | 'approved'
    | 'posting'
    | 'posted'
    | 'needs_changes'
    | 'blocked'
    | 'failed';

export type ReviewSite = {
    id: number;
    name: string;
    slug: string;
    color: string | null;
};

export type ReplyDraft = {
    id: number;
    body: string;
    status: DraftStatus;
    is_editable: boolean;
    is_final: boolean;
    from_ai: boolean;
    edited_after_ai: boolean;
    problem_code: string | null;
    problem_message: string | null;
    approved_at: string | null;
    posted_at: string | null;
    still_posting: boolean;
    waiting_for_worker: boolean;
};

export type AuditEntry = {
    event: string;
    by: string;
    from: DraftStatus | null;
    to: DraftStatus | null;
    body: string | null;
    detail: string | null;
    at: string | null;
};

export type Review = {
    id: number;
    site: ReviewSite;
    reviewer: string;
    rating: number;
    text: string;
    has_text: boolean;
    reviewed_at: string | null;
    url: string | null;
    rules: {
        min_length: number;
        max_length: number;
        reply_window_days: number | null;
    };
    can_reply: {
        allowed: boolean;
        code: string | null;
        final: boolean;
        message: string;
    };
    platform_reply: {
        status: 'pending' | 'posted' | 'failed';
        text: string;
        replied_at: string | null;
        failure_reason: string | null;
    } | null;
    draft: ReplyDraft | null;
    state: ReplyState;
    history: AuditEntry[];
};

export type ReviewSummary = {
    id: number;
    site: Omit<ReviewSite, 'id'>;
    reviewer: string;
    rating: number;
    excerpt: string;
    reviewed_at: string | null;
    state: ReplyState;
    blocked_message: string | null;
};

export type ReviewPage = {
    items: ReviewSummary[];
    total: number;
    page: number;
    per_page: number;
    last_page: number;
};

export type SiteConnection = {
    id: number;
    name: string;
    posting_active: boolean;
    problem: string | null;
    connect_url: string | null;
};

export type InboxFilters = {
    state?: string | null;
    site?: string | number | null;
    rating?: string | number | null;
    search?: string | null;
    answerable?: string | number | boolean | null;
};
