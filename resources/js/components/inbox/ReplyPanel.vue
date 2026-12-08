<script setup lang="ts">
import { router, usePage, usePoll } from '@inertiajs/vue3';
import {
    Ban,
    CircleAlert,
    CircleCheck,
    Clock,
    ExternalLink,
    Save,
    Send,
    Sparkles,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import AuditTrail from '@/components/inbox/AuditTrail.vue';
import RatingStars from '@/components/inbox/RatingStars.vue';
import ReplyStateBadge from '@/components/inbox/ReplyStateBadge.vue';
import SiteBadge from '@/components/inbox/SiteBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { daysLeft, fullDate, initials } from '@/lib/inbox';
import aiDraft from '@/routes/inbox/ai-draft';
import approval from '@/routes/inbox/approval';
import draftRoutes from '@/routes/inbox/draft';
import status from '@/routes/inbox/status';
import type { Review } from '@/types/inbox';

const props = defineProps<{
    review: Review;
    tones: string[];
}>();

const page = usePage();
const errors = computed(() => page.props.errors as Record<string, string>);

const text = ref(props.review.draft?.body ?? '');
const tone = ref('professional');
const busy = ref<null | 'ai' | 'save' | 'approve' | 'check'>(null);
const confirming = ref(false);

// Another review was opened, or the server has a new text (AI draft, saved edit).
watch(
    () => [props.review.id, props.review.draft?.body] as const,
    ([, body]) => {
        text.value = body ?? '';
    },
);

const draft = computed(() => props.review.draft);
const rules = computed(() => props.review.rules);
const site = computed(() => props.review.site.name);

// The review platform counts trimmed UTF-16 units, which is exactly String.length:
// an emoji counts as 2. The server checks again with the same rule.
const length = computed(() => text.value.trim().length);
const tooLong = computed(() => length.value > rules.value.max_length);
const tooShort = computed(
    () => length.value > 0 && length.value < rules.value.min_length,
);
const dirty = computed(() => text.value.trim() !== (draft.value?.body ?? ''));

const inFlight = computed(
    () =>
        draft.value?.status === 'approved' || draft.value?.status === 'posting',
);
const editable = computed(
    () =>
        props.review.can_reply.allowed &&
        (draft.value === null || draft.value.is_editable),
);
const canApprove = computed(
    () =>
        editable.value &&
        length.value > 0 &&
        !tooLong.value &&
        !tooShort.value &&
        busy.value === null,
);

const blockedTitle = computed(() => {
    switch (props.review.can_reply.code) {
        case 'reply_window_closed':
            return 'The reply window is closed';
        case 'reply_already_sent':
            return 'This review already has a reply';
        case 'reply_rejected':
            return `${site.value} rejected a reply to this review`;
        case 'site_not_connected':
            return `${site.value} is not connected`;
        case 'reply_in_progress':
            return 'A reply is being posted';
        default:
            return 'A reply is not possible right now';
    }
});

// While a reply is on its way the server is asked every two seconds, until the
// review site answers or the server stops checking.
const { start, stop } = usePoll(
    2000,
    { only: ['selected', 'reviews'] },
    { autoStart: false },
);

watch(
    () => inFlight.value && draft.value?.still_posting !== true,
    (shouldPoll) => (shouldPoll ? start() : stop()),
    { immediate: true },
);

const done = { onFinish: () => (busy.value = null) };

function generate(): void {
    busy.value = 'ai';
    router.post(
        aiDraft.store(props.review.id).url,
        { tone: tone.value },
        { preserveScroll: true, ...done },
    );
}

function save(): void {
    busy.value = 'save';
    router.put(
        draftRoutes.update(props.review.id).url,
        { body: text.value },
        { preserveScroll: true, ...done },
    );
}

function sendApproval(): void {
    const id = props.review.draft?.id;

    if (id === undefined) {
        busy.value = null;

        return;
    }

    router.post(
        approval.store(id).url,
        { body: text.value },
        { preserveScroll: true, ...done },
    );
}

// Approve posts exactly the text on the screen: unsaved edits are saved first,
// and the server refuses the approval if the saved text differs from this one.
function approve(): void {
    confirming.value = false;
    busy.value = 'approve';

    if (!dirty.value && draft.value !== null) {
        sendApproval();

        return;
    }

    router.put(
        draftRoutes.update(props.review.id).url,
        { body: text.value },
        {
            preserveScroll: true,
            onSuccess: sendApproval,
            onError: () => (busy.value = null),
        },
    );
}

function checkAgain(): void {
    const id = draft.value?.id;

    if (id === undefined) {
        return;
    }

    busy.value = 'check';
    router.post(status.store(id).url, {}, { preserveScroll: true, ...done });
}

const stalled = computed(
    () =>
        draft.value?.still_posting === true ||
        draft.value?.waiting_for_worker === true,
);
const fill = computed(() =>
    Math.min(100, Math.round((length.value / rules.value.max_length) * 100)),
);
const remaining = computed(() =>
    daysLeft(props.review.reviewed_at, rules.value.reply_window_days),
);

const banner = 'flex items-start gap-3 rounded-xl border p-4 text-sm';
const tints = {
    red: 'border-red-200 bg-red-50 text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100',
    green: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/60 dark:bg-emerald-950/40 dark:text-emerald-100',
    orange: 'border-orange-200 bg-orange-50 text-orange-900 dark:border-orange-900/60 dark:bg-orange-950/40 dark:text-orange-100',
    indigo: 'border-indigo-200 bg-indigo-50 text-indigo-900 dark:border-indigo-900/60 dark:bg-indigo-950/40 dark:text-indigo-100',
    neutral: 'border-border bg-muted/50 text-foreground',
};
</script>

<template>
    <section dusk="reply-panel">
        <header class="flex items-start gap-3 border-b p-5">
            <span
                class="flex size-11 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-semibold text-muted-foreground ring-1 ring-border ring-inset"
                aria-hidden="true"
            >
                {{ initials(review.reviewer) }}
            </span>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <h2 class="truncate text-base font-semibold tracking-tight">
                        {{ review.reviewer || 'Anonymous' }}
                    </h2>
                    <ReplyStateBadge :state="review.state" />
                </div>
                <div
                    class="mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-muted-foreground"
                >
                    <RatingStars :rating="review.rating" size="md" />
                    <SiteBadge :site="review.site" />
                    <span>{{ fullDate(review.reviewed_at) }}</span>
                    <a
                        v-if="review.url"
                        :href="review.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 font-medium text-foreground/70 underline-offset-4 hover:text-foreground hover:underline"
                    >
                        View on {{ site }}
                        <ExternalLink class="size-3" aria-hidden="true" />
                    </a>
                </div>
            </div>
        </header>

        <div class="space-y-5 p-5">
            <!-- Review text is somebody else's input: rendered as text, never as HTML. -->
            <blockquote
                v-if="review.has_text"
                class="border-l-2 border-border pl-4 text-[15px] leading-relaxed whitespace-pre-line text-foreground/90"
                dusk="review-text"
            >
                {{ review.text }}
            </blockquote>
            <p v-else class="text-sm text-muted-foreground italic">
                This review is a rating only, with no text.
            </p>

            <div
                v-if="errors.reply"
                :class="[banner, tints.red]"
                role="alert"
                dusk="reply-error"
            >
                <CircleAlert
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <div>
                    <p class="font-medium">That did not go through</p>
                    <p class="mt-0.5 opacity-90">{{ errors.reply }}</p>
                </div>
            </div>

            <!-- Posted -->
            <div
                v-if="draft?.status === 'posted'"
                :class="[banner, tints.green]"
                dusk="reply-posted"
            >
                <CircleCheck
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <div class="min-w-0">
                    <p class="font-medium">Posted on {{ site }}</p>
                    <p class="mt-1 whitespace-pre-line opacity-90">
                        {{ draft.body }}
                    </p>
                </div>
            </div>

            <!-- On its way -->
            <div
                v-else-if="inFlight"
                :class="[banner, stalled ? tints.neutral : tints.indigo]"
                dusk="reply-posting"
            >
                <Clock
                    v-if="stalled"
                    class="mt-0.5 size-4 shrink-0"
                    aria-hidden="true"
                />
                <Spinner v-else class="mt-0.5 shrink-0" />
                <div class="min-w-0">
                    <p class="font-medium">
                        {{
                            draft?.still_posting
                                ? `${site} has not confirmed the reply yet`
                                : draft?.waiting_for_worker
                                  ? 'Approved. Waiting to be sent'
                                  : `Approved. Posting to ${site}…`
                        }}
                    </p>
                    <p class="mt-1 whitespace-pre-line opacity-90">
                        {{ draft?.body }}
                    </p>
                    <p v-if="draft?.waiting_for_worker" class="mt-2 opacity-90">
                        The background worker has not picked it up yet. It will
                        be sent once, as soon as the worker runs; this page
                        updates by itself.
                    </p>
                    <p v-if="draft?.still_posting" class="mt-2 opacity-90">
                        It was sent, and it may still appear. It will not be
                        sent a second time.
                    </p>
                    <Button
                        v-if="draft?.still_posting"
                        size="sm"
                        variant="outline"
                        class="mt-3"
                        :disabled="busy !== null"
                        dusk="check-again"
                        @click="checkAgain"
                    >
                        <Spinner v-if="busy === 'check'" />
                        Check again
                    </Button>
                </div>
            </div>

            <!-- Final refusal by the site after we tried -->
            <div
                v-else-if="draft?.status === 'blocked'"
                :class="[banner, tints.red]"
                role="alert"
                dusk="reply-blocked"
            >
                <Ban class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <div>
                    <p class="font-medium">
                        {{ site }} did not accept this reply
                    </p>
                    <p class="mt-0.5 opacity-90">
                        {{ draft.problem_message }} Nothing was posted, and this
                        review can no longer be answered from here.
                    </p>
                </div>
            </div>

            <!-- The review cannot be answered (window closed, already replied, not connected) -->
            <div
                v-else-if="!review.can_reply.allowed"
                :class="[
                    banner,
                    review.can_reply.final ? tints.red : tints.neutral,
                ]"
                dusk="cannot-reply"
            >
                <Ban class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
                <div>
                    <p class="font-medium">{{ blockedTitle }}</p>
                    <p class="mt-0.5 opacity-90">
                        {{ review.can_reply.message }}
                    </p>
                </div>
            </div>

            <!-- The reply that is on the site already (written elsewhere) -->
            <div
                v-if="review.platform_reply && draft?.status !== 'posted'"
                class="rounded-xl border bg-muted/30 p-4 text-sm"
            >
                <p
                    class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    Reply on {{ site }} · {{ review.platform_reply.status }}
                </p>
                <p class="mt-1.5 leading-relaxed whitespace-pre-line">
                    {{ review.platform_reply.text || '(empty reply)' }}
                </p>
            </div>

            <!-- Editor -->
            <div v-if="editable" class="space-y-4">
                <div
                    v-if="draft?.status === 'needs_changes'"
                    :class="[banner, tints.orange]"
                    role="alert"
                    dusk="reply-needs-changes"
                >
                    <CircleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium">{{ site }} refused this text</p>
                        <p class="mt-0.5 opacity-90">
                            {{ draft.problem_message }} Nothing was posted. Edit
                            the text and approve again.
                        </p>
                    </div>
                </div>

                <div
                    v-if="draft?.status === 'failed'"
                    :class="[banner, tints.red]"
                    role="alert"
                    dusk="reply-failed"
                >
                    <CircleAlert
                        class="mt-0.5 size-4 shrink-0"
                        aria-hidden="true"
                    />
                    <div>
                        <p class="font-medium">Posting failed</p>
                        <p class="mt-0.5 opacity-90">
                            {{ draft.problem_message }} Nothing was posted.
                            Retry with the same text, or edit it first.
                        </p>
                    </div>
                </div>

                <div
                    class="overflow-hidden rounded-xl border bg-background shadow-xs transition-shadow focus-within:ring-[3px] focus-within:ring-ring/40"
                    :class="{
                        'border-destructive':
                            tooLong || tooShort || errors.body,
                    }"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 border-b bg-muted/30 px-3 py-2"
                    >
                        <label
                            for="reply-text"
                            class="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                            >Your reply</label
                        >
                        <div class="flex flex-wrap items-center gap-2">
                            <select
                                v-model="tone"
                                aria-label="Tone of the AI draft"
                                class="h-8 rounded-lg border bg-background px-2 text-xs font-medium capitalize shadow-xs outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                dusk="ai-tone"
                            >
                                <option v-for="option in tones" :key="option">
                                    {{ option }}
                                </option>
                            </select>
                            <Button
                                size="sm"
                                variant="outline"
                                :disabled="busy !== null || !review.has_text"
                                dusk="ai-draft"
                                @click="generate"
                            >
                                <Spinner v-if="busy === 'ai'" />
                                <Sparkles v-else class="text-violet-500" />
                                {{
                                    text
                                        ? 'Replace with AI draft'
                                        : 'Draft with AI'
                                }}
                            </Button>
                        </div>
                    </div>

                    <textarea
                        id="reply-text"
                        v-model="text"
                        rows="8"
                        class="block w-full resize-y bg-transparent px-4 py-3 text-[15px] leading-relaxed outline-none placeholder:text-muted-foreground/70"
                        :aria-invalid="tooLong || tooShort"
                        aria-describedby="reply-counter"
                        placeholder="Write the reply, or start from an AI draft."
                        dusk="reply-text"
                    />

                    <div class="h-0.5 bg-muted" aria-hidden="true">
                        <div
                            class="h-full transition-all duration-200"
                            :class="
                                tooLong || tooShort
                                    ? 'bg-destructive'
                                    : fill >= 90
                                      ? 'bg-amber-500'
                                      : 'bg-emerald-500'
                            "
                            :style="{ width: `${fill}%` }"
                        />
                    </div>
                    <div
                        class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs"
                    >
                        <p class="text-muted-foreground">
                            <template v-if="draft?.from_ai">
                                {{
                                    draft.edited_after_ai || dirty
                                        ? 'AI draft, edited by you.'
                                        : 'AI draft, not edited.'
                                }}
                            </template>
                            <span
                                v-if="dirty"
                                class="font-medium text-amber-600 dark:text-amber-400"
                            >
                                Unsaved changes.
                            </span>
                            <template v-if="!review.has_text">
                                No AI draft for a review without text.
                            </template>
                        </p>
                        <p
                            id="reply-counter"
                            class="font-medium tabular-nums"
                            :class="
                                tooLong || tooShort
                                    ? 'text-destructive'
                                    : 'text-muted-foreground'
                            "
                            aria-live="polite"
                            dusk="reply-counter"
                        >
                            {{ length }} / {{ rules.max_length }}
                            <template v-if="tooLong">
                                · {{ length - rules.max_length }} too many
                            </template>
                            <template v-else-if="tooShort">
                                · at least {{ rules.min_length }} characters
                            </template>
                        </p>
                    </div>
                </div>
                <p
                    v-if="errors.body"
                    class="text-sm text-destructive"
                    dusk="body-error"
                >
                    {{ errors.body }}
                </p>

                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        :disabled="!canApprove"
                        dusk="approve"
                        @click="confirming = true"
                    >
                        <Spinner v-if="busy === 'approve'" />
                        <Send v-else />
                        {{
                            draft?.status === 'failed' && !dirty
                                ? 'Retry posting'
                                : 'Approve and post'
                        }}
                    </Button>
                    <Button
                        variant="outline"
                        :disabled="
                            busy !== null || length === 0 || !dirty || tooShort
                        "
                        dusk="save-draft"
                        @click="save"
                    >
                        <Spinner v-if="busy === 'save'" />
                        <Save v-else />
                        Save draft
                    </Button>
                    <p class="ml-auto text-xs text-muted-foreground">
                        Nothing is posted until you approve.
                        <template v-if="remaining !== null && remaining > 0">
                            {{ site }} accepts a reply for {{ remaining }} more
                            {{ remaining === 1 ? 'day' : 'days' }}.
                        </template>
                    </p>
                </div>
            </div>

            <div v-if="review.history.length > 0" class="border-t pt-5">
                <h3
                    class="mb-3 text-[11px] font-semibold tracking-wider text-muted-foreground uppercase"
                >
                    History
                </h3>
                <AuditTrail :entries="review.history" />
            </div>
        </div>

        <Dialog v-model:open="confirming">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Post this reply on {{ site }}?</DialogTitle>
                    <DialogDescription>
                        It will be public.
                        <template v-if="rules.reply_window_days">
                            {{ site }} allows one reply per review, so it cannot
                            be changed afterwards.
                        </template>
                    </DialogDescription>
                </DialogHeader>
                <p
                    class="max-h-60 overflow-y-auto rounded-lg border bg-muted/40 p-3 text-sm leading-relaxed whitespace-pre-line"
                    dusk="confirm-text"
                >
                    {{ text.trim() }}
                </p>
                <DialogFooter>
                    <Button variant="outline" @click="confirming = false">
                        Keep editing
                    </Button>
                    <Button dusk="confirm-approve" @click="approve">
                        <Send />
                        Approve and post
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </section>
</template>
