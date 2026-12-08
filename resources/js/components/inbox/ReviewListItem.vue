<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import RatingStars from '@/components/inbox/RatingStars.vue';
import ReplyStateBadge from '@/components/inbox/ReplyStateBadge.vue';
import SiteBadge from '@/components/inbox/SiteBadge.vue';
import { initials, shortDate } from '@/lib/inbox';
import type { ReviewSummary } from '@/types/inbox';

defineProps<{
    review: ReviewSummary;
    href: string;
    active: boolean;
}>();
</script>

<template>
    <Link
        :href="href"
        preserve-scroll
        class="group relative flex gap-3 px-4 py-3.5 transition-colors outline-none focus-visible:bg-accent/60"
        :class="active ? 'bg-accent/70' : 'hover:bg-accent/40'"
        :dusk="`review-${review.id}`"
        :aria-current="active ? 'true' : undefined"
    >
        <span
            v-if="active"
            class="absolute inset-y-2 left-0 w-0.5 rounded-full bg-primary"
            aria-hidden="true"
        />
        <span
            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-muted-foreground ring-1 ring-border ring-inset"
            aria-hidden="true"
        >
            {{ initials(review.reviewer) }}
        </span>
        <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2">
                <span class="truncate text-sm font-medium">
                    {{ review.reviewer || 'Anonymous' }}
                </span>
                <span class="shrink-0 text-xs text-muted-foreground">
                    {{ shortDate(review.reviewed_at) }}
                </span>
            </span>
            <span class="mt-1 flex flex-wrap items-center gap-2">
                <RatingStars :rating="review.rating" />
                <SiteBadge :site="review.site" />
            </span>
            <span
                class="mt-1.5 line-clamp-2 text-sm leading-5 text-muted-foreground"
            >
                <template v-if="review.excerpt">{{ review.excerpt }}</template>
                <span v-else class="italic">Rating only, no text</span>
            </span>
            <span class="mt-2 flex flex-wrap items-center gap-2">
                <ReplyStateBadge :state="review.state" />
                <span
                    v-if="review.blocked_message"
                    class="truncate text-xs text-muted-foreground"
                >
                    {{ review.blocked_message }}
                </span>
            </span>
        </span>
    </Link>
</template>
