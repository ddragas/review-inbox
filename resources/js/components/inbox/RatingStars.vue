<script setup lang="ts">
import { Star } from '@lucide/vue';

withDefaults(
    defineProps<{
        rating: number;
        size?: 'sm' | 'md';
    }>(),
    { size: 'sm' },
);
</script>

<template>
    <span
        v-if="rating > 0"
        class="inline-flex items-center gap-0.5 whitespace-nowrap"
        :aria-label="`${rating} out of 5 stars`"
        role="img"
    >
        <Star
            v-for="star in 5"
            :key="star"
            :class="[
                size === 'md' ? 'size-4' : 'size-3.5',
                star <= rating
                    ? 'fill-amber-400 text-amber-400'
                    : 'fill-muted text-muted-foreground/25',
            ]"
            aria-hidden="true"
        />
    </span>
    <span v-else class="text-xs text-muted-foreground">No rating</span>
</template>
