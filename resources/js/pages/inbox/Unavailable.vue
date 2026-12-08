<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { index } from '@/routes/inbox';

defineProps<{
    reason: 'key' | 'outage';
    message: string;
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Review inbox', href: index() }],
    },
});
</script>

<template>
    <Head title="Review inbox unavailable" />

    <div class="p-4">
        <Alert variant="destructive" dusk="inbox-unavailable">
            <AlertTitle>
                {{
                    reason === 'key'
                        ? 'The review platform rejected our API key'
                        : 'The review platform cannot be reached right now'
                }}
            </AlertTitle>
            <AlertDescription>
                <p>{{ message }}</p>
                <p>
                    Your drafts are safe. Nothing was posted.
                    <Link :href="index()" class="underline">Try again</Link>
                </p>
            </AlertDescription>
        </Alert>
    </div>
</template>
