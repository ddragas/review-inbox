<script setup lang="ts">
import { computed } from 'vue';
import type { ReplyState } from '@/types/inbox';

const props = defineProps<{
    state: ReplyState;
}>();

const neutral = {
    tone: 'bg-muted text-muted-foreground ring-border',
    dot: 'bg-muted-foreground/50',
};
const red = {
    tone: 'bg-red-50 text-red-700 ring-red-600/15 dark:bg-red-950/60 dark:text-red-300 dark:ring-red-400/20',
    dot: 'bg-red-500',
};
const indigo = {
    tone: 'bg-indigo-50 text-indigo-700 ring-indigo-600/15 dark:bg-indigo-950/60 dark:text-indigo-300 dark:ring-indigo-400/20',
    dot: 'bg-indigo-500 animate-pulse',
};

const states: Record<ReplyState, { label: string; tone: string; dot: string }> =
    {
        awaiting: {
            label: 'Awaiting reply',
            tone: 'bg-sky-50 text-sky-700 ring-sky-600/15 dark:bg-sky-950/60 dark:text-sky-300 dark:ring-sky-400/20',
            dot: 'bg-sky-500',
        },
        cannot_reply: { label: 'Cannot reply', ...neutral },
        replied: { label: 'Replied on site', ...neutral },
        draft: {
            label: 'Draft',
            tone: 'bg-amber-50 text-amber-800 ring-amber-600/20 dark:bg-amber-950/60 dark:text-amber-300 dark:ring-amber-400/20',
            dot: 'bg-amber-500',
        },
        approved: { label: 'Approved', ...indigo },
        posting: { label: 'Posting…', ...indigo },
        posted: {
            label: 'Posted',
            tone: 'bg-emerald-50 text-emerald-700 ring-emerald-600/15 dark:bg-emerald-950/60 dark:text-emerald-300 dark:ring-emerald-400/20',
            dot: 'bg-emerald-500',
        },
        needs_changes: {
            label: 'Needs changes',
            tone: 'bg-orange-50 text-orange-800 ring-orange-600/20 dark:bg-orange-950/60 dark:text-orange-300 dark:ring-orange-400/20',
            dot: 'bg-orange-500',
        },
        blocked: { label: 'Blocked', ...red },
        failed: { label: 'Failed', ...red },
    };

const current = computed(() => states[props.state]);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap ring-1 ring-inset"
        :class="current.tone"
        :data-state="state"
    >
        <span
            class="size-1.5 rounded-full"
            :class="current.dot"
            aria-hidden="true"
        />
        {{ current.label }}
    </span>
</template>
