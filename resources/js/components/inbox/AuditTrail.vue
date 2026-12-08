<script setup lang="ts">
import type { AuditEntry } from '@/types/inbox';

defineProps<{
    entries: AuditEntry[];
}>();

const labels: Record<string, string> = {
    ai_drafted: 'AI draft created',
    manually_drafted: 'Draft written',
    edited: 'Draft edited',
    approved: 'Approved for posting',
    sent_to_platform: 'Sent to the review platform',
    send_unconfirmed: 'Sent, but the platform did not confirm receipt',
    posted: 'Posted on the review site',
    needs_changes: 'Refused: the text needs changes',
    blocked: 'Blocked by the review site',
    failed: 'Posting failed',
    still_pending: 'Still waiting for the review site',
    retry_requested: 'Retry requested',
};

const dots: Record<string, string> = {
    posted: 'bg-emerald-500',
    approved: 'bg-indigo-500',
    sent_to_platform: 'bg-indigo-500',
    needs_changes: 'bg-orange-500',
    blocked: 'bg-red-500',
    failed: 'bg-red-500',
    send_unconfirmed: 'bg-amber-500',
    still_pending: 'bg-amber-500',
};

function time(value: string | null): string {
    return value === null
        ? ''
        : new Date(value).toLocaleString(undefined, {
              dateStyle: 'medium',
              timeStyle: 'medium',
          });
}
</script>

<template>
    <ol class="text-sm" dusk="audit-trail">
        <li
            v-for="(entry, index) in entries"
            :key="index"
            class="relative pb-4 pl-6 last:pb-0"
        >
            <span
                v-if="index < entries.length - 1"
                class="absolute top-3 bottom-0 left-[4.5px] w-px bg-border"
                aria-hidden="true"
            />
            <span
                class="absolute top-1.5 left-0 size-2.5 rounded-full ring-4 ring-card"
                :class="dots[entry.event] ?? 'bg-muted-foreground/40'"
                aria-hidden="true"
            />
            <p class="leading-5 font-medium">
                {{ labels[entry.event] ?? entry.event }}
            </p>
            <p class="text-xs text-muted-foreground">
                {{ entry.by }} · {{ time(entry.at) }}
                <template v-if="entry.detail"> · {{ entry.detail }}</template>
            </p>
        </li>
    </ol>
</template>
