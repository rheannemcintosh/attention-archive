<script setup lang="ts">
import { Check, CircleDashed, Play, X } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import type { MediaStatus } from '@/lib/mediaStatus';
import { statusLabels } from '@/lib/mediaStatus';

defineProps<{ status: MediaStatus }>();

const icons = {
    planned: CircleDashed,
    started: Play,
    finished: Check,
    dropped: X,
};

const variants = {
    planned: 'outline',
    started: 'default',
    finished: 'secondary',
    dropped: 'outline',
} as const;
</script>

<template>
    <Badge :variant="variants[status]" data-test="status">
        <component :is="icons[status]" aria-hidden="true" />
        {{ statusLabels[status] }}
    </Badge>
</template>
