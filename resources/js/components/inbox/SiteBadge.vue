<script setup lang="ts">
import { computed } from 'vue';
import type { ReviewSite } from '@/types/inbox';

const props = defineProps<{
    site: Omit<ReviewSite, 'id'>;
}>();

const color = computed(() => props.site.color ?? '#9ca3af');
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap text-foreground/80"
        :style="{
            backgroundColor: `color-mix(in srgb, ${color} 9%, transparent)`,
            borderColor: `color-mix(in srgb, ${color} 28%, transparent)`,
        }"
        :data-site="site.slug"
    >
        <span
            class="size-1.5 rounded-full"
            :style="{ backgroundColor: color }"
            aria-hidden="true"
        />
        {{ site.name }}
    </span>
</template>
