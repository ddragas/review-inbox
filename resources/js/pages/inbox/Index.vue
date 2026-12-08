<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    ArrowLeft,
    ChevronLeft,
    ChevronRight,
    Inbox,
    MessageSquareText,
    Search,
    TriangleAlert,
    X,
} from '@lucide/vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, reactive, watch } from 'vue';
import ReplyPanel from '@/components/inbox/ReplyPanel.vue';
import ReviewListItem from '@/components/inbox/ReviewListItem.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { index, show } from '@/routes/inbox';
import type {
    InboxFilters,
    Review,
    ReviewPage,
    SiteConnection,
} from '@/types/inbox';

const props = defineProps<{
    reviews: ReviewPage;
    sites: SiteConnection[];
    selected: Review | null;
    filters: InboxFilters;
    tones: string[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Review inbox', href: index() }],
    },
});

const form = reactive({
    state: props.filters.state ?? '',
    site: props.filters.site ? String(props.filters.site) : '',
    rating: props.filters.rating ? String(props.filters.rating) : '',
    search: props.filters.search ?? '',
    answerable: ['1', 1, true, 'true'].includes(
        props.filters.answerable ?? false,
    ),
});

const disconnected = computed(() =>
    props.sites.filter((site) => !site.posting_active),
);

function query(page?: number): Record<string, string> {
    const values: Record<string, string> = {};

    if (form.state) {
        values.state = form.state;
    }

    if (form.site) {
        values.site = form.site;
    }

    if (form.rating) {
        values.rating = form.rating;
    }

    if (form.search.trim()) {
        values.search = form.search.trim();
    }

    if (form.answerable) {
        values.answerable = '1';
    }

    if (page !== undefined && page > 1) {
        values.page = String(page);
    }

    return values;
}

function url(reviewId: number | null, page?: number): string {
    const options = { query: query(page) };

    return reviewId === null ? index(options).url : show(reviewId, options).url;
}

function applyFilters(): void {
    router.get(
        url(props.selected?.id ?? null),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            // Only the list changes: the opened review and the sites stay as they are.
            only: ['reviews', 'filters'],
        },
    );
}

// Search as you type: from three characters on, one second after the last key.
// An emptied box shows everything again; Enter searches at once.
const MIN_SEARCH_LENGTH = 3;
const searchSoon = useDebounceFn(() => {
    const length = form.search.trim().length;

    if (length === 0 || length >= MIN_SEARCH_LENGTH) {
        applyFilters();
    }
}, 1000);

watch(() => form.search, searchSoon);

function clearFilters(): void {
    form.state = '';
    form.site = '';
    form.rating = '';
    form.search = '';
    form.answerable = false;
    applyFilters();
}

const hasFilters = computed(() => Object.keys(query()).length > 0);
const selectClass =
    'h-9 rounded-lg border bg-background px-2.5 text-sm shadow-xs outline-none transition-shadow focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50';
const pageLink =
    'inline-flex size-8 items-center justify-center rounded-lg border bg-background shadow-xs transition-colors hover:bg-accent';
</script>

<template>
    <Head title="Review inbox" />

    <div class="flex flex-1 flex-col gap-5 p-4 md:p-6">
        <header class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">
                    Review inbox
                </h1>
                <p class="mt-1 text-sm text-muted-foreground">
                    Read reviews, draft a reply and post it once you approve.
                </p>
            </div>
            <ul class="flex flex-wrap gap-1.5" aria-label="Site connections">
                <li
                    v-for="site in sites"
                    :key="site.id"
                    class="inline-flex items-center gap-1.5 rounded-full border bg-card px-2.5 py-1 text-xs font-medium shadow-xs"
                    :title="
                        site.posting_active
                            ? `${site.name}: connected`
                            : `${site.name}: not connected`
                    "
                >
                    <span
                        class="size-1.5 rounded-full"
                        :class="
                            site.posting_active
                                ? 'bg-emerald-500'
                                : 'bg-red-500'
                        "
                        aria-hidden="true"
                    />
                    {{ site.name }}
                </li>
            </ul>
        </header>

        <div
            v-for="site in disconnected"
            :key="site.id"
            class="flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-100"
            role="alert"
            dusk="site-disconnected"
        >
            <TriangleAlert class="mt-0.5 size-4 shrink-0" aria-hidden="true" />
            <div>
                <p class="font-medium">{{ site.name }} is not connected</p>
                <p class="mt-0.5 opacity-90">{{ site.problem }}</p>
                <a
                    v-if="site.connect_url"
                    :href="site.connect_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="mt-1 inline-block font-medium underline underline-offset-4"
                    >Open the connection page</a
                >
            </div>
        </div>

        <form
            class="flex flex-wrap items-center gap-2 rounded-xl border bg-card p-2.5 shadow-xs"
            :class="{ 'max-lg:hidden': selected }"
            dusk="filters"
            @submit.prevent="applyFilters"
        >
            <div class="relative min-w-48 flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    aria-hidden="true"
                />
                <input
                    v-model="form.search"
                    type="search"
                    aria-label="Search"
                    class="h-9 w-full rounded-lg border bg-background pr-3 pl-9 text-sm shadow-xs transition-shadow outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                    placeholder="Search reviewer or text"
                    dusk="filter-search"
                />
            </div>
            <select
                v-model="form.site"
                aria-label="Site"
                :class="selectClass"
                dusk="filter-site"
                @change="applyFilters"
            >
                <option value="">All sites</option>
                <option
                    v-for="site in sites"
                    :key="site.id"
                    :value="String(site.id)"
                >
                    {{ site.name }}
                </option>
            </select>
            <select
                v-model="form.rating"
                aria-label="Rating"
                :class="selectClass"
                dusk="filter-rating"
                @change="applyFilters"
            >
                <option value="">Any rating</option>
                <option
                    v-for="stars in [5, 4, 3, 2, 1]"
                    :key="stars"
                    :value="String(stars)"
                >
                    {{ stars }} {{ stars === 1 ? 'star' : 'stars' }}
                </option>
            </select>
            <select
                v-model="form.state"
                aria-label="Reply on site"
                :class="selectClass"
                :disabled="form.answerable"
                dusk="filter-state"
                @change="applyFilters"
            >
                <option value="">Any reply status</option>
                <option value="awaiting_response">No reply yet</option>
                <option value="pending">Being posted</option>
                <option value="complete">Posted</option>
                <option value="error">Failed</option>
            </select>
            <label
                class="inline-flex h-9 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm font-medium shadow-xs transition-colors select-none"
                :class="
                    form.answerable
                        ? 'border-primary bg-primary text-primary-foreground'
                        : 'bg-background hover:bg-accent'
                "
            >
                <input
                    v-model="form.answerable"
                    type="checkbox"
                    class="sr-only"
                    dusk="filter-answerable"
                    @change="applyFilters"
                />
                <MessageSquareText class="size-4" aria-hidden="true" />
                Can reply now
            </label>
            <button
                v-if="hasFilters"
                type="button"
                class="inline-flex h-9 items-center gap-1 rounded-lg px-2 text-sm text-muted-foreground transition-colors hover:text-foreground"
                dusk="filter-clear"
                @click="clearFilters"
            >
                <X class="size-3.5" aria-hidden="true" />
                Clear
            </button>
        </form>

        <div
            class="grid flex-1 items-start gap-5 lg:grid-cols-[minmax(0,25rem)_minmax(0,1fr)]"
        >
            <section
                class="overflow-hidden rounded-xl border bg-card shadow-xs"
                :class="{ 'hidden lg:block': selected }"
                aria-label="Reviews"
            >
                <div
                    class="flex items-center justify-between border-b bg-muted/30 px-4 py-2.5"
                >
                    <p class="text-sm font-medium" dusk="review-count">
                        {{ reviews.total }}
                        {{ reviews.total === 1 ? 'review' : 'reviews' }}
                        <span
                            v-if="form.answerable"
                            class="font-normal text-muted-foreground"
                        >
                            that can be answered now
                        </span>
                    </p>
                    <p
                        v-if="reviews.last_page > 1"
                        class="text-xs text-muted-foreground"
                    >
                        Page {{ reviews.page }} of {{ reviews.last_page }}
                    </p>
                </div>

                <div
                    v-if="reviews.items.length === 0"
                    class="flex flex-col items-center gap-2 px-6 py-14 text-center"
                    dusk="empty-list"
                >
                    <Inbox
                        class="size-8 text-muted-foreground/50"
                        aria-hidden="true"
                    />
                    <p class="text-sm text-muted-foreground">
                        {{
                            hasFilters
                                ? 'No reviews match these filters.'
                                : 'No reviews yet for this location.'
                        }}
                    </p>
                </div>

                <div class="divide-y">
                    <ReviewListItem
                        v-for="review in reviews.items"
                        :key="review.id"
                        :review="review"
                        :href="url(review.id, reviews.page)"
                        :active="selected?.id === review.id"
                    />
                </div>

                <nav
                    v-if="reviews.last_page > 1"
                    class="flex items-center justify-between border-t bg-muted/30 px-4 py-2.5 text-sm"
                    aria-label="Pages"
                >
                    <Link
                        v-if="reviews.page > 1"
                        :href="url(selected?.id ?? null, reviews.page - 1)"
                        :class="pageLink"
                        aria-label="Previous page"
                        dusk="page-previous"
                    >
                        <ChevronLeft class="size-4" aria-hidden="true" />
                    </Link>
                    <span v-else class="size-8" />
                    <span class="text-xs text-muted-foreground"
                        >Page {{ reviews.page }} of
                        {{ reviews.last_page }}</span
                    >
                    <Link
                        v-if="reviews.page < reviews.last_page"
                        :href="url(selected?.id ?? null, reviews.page + 1)"
                        :class="pageLink"
                        aria-label="Next page"
                        dusk="page-next"
                    >
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </Link>
                    <span v-else class="size-8" />
                </nav>
            </section>

            <div
                class="lg:sticky lg:top-4"
                :class="{ 'hidden lg:block': !selected }"
            >
                <!-- On a phone the list and the review are two screens. -->
                <Link
                    v-if="selected"
                    :href="url(null, reviews.page)"
                    class="mb-3 inline-flex items-center gap-1.5 text-sm font-medium text-muted-foreground hover:text-foreground lg:hidden"
                    dusk="back-to-list"
                >
                    <ArrowLeft class="size-4" aria-hidden="true" />
                    All reviews
                </Link>
                <div class="rounded-xl border bg-card shadow-xs">
                    <ReplyPanel
                        v-if="selected"
                        :key="selected.id"
                        :review="selected"
                        :tones="tones"
                    />
                    <div
                        v-else
                        class="flex min-h-96 flex-col items-center justify-center gap-3 p-8 text-center"
                    >
                        <span
                            class="flex size-12 items-center justify-center rounded-full bg-muted"
                        >
                            <MessageSquareText
                                class="size-5 text-muted-foreground"
                                aria-hidden="true"
                            />
                        </span>
                        <p class="text-sm font-medium">No review selected</p>
                        <p class="max-w-xs text-sm text-muted-foreground">
                            Choose a review to read it and write a reply.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
