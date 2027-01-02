<script setup lang="ts">
import { computed } from 'vue';
import type { Reaction } from '@/lib/reaction';
import { findReaction } from '@/lib/reaction';

const props = defineProps<{ reaction: Reaction }>();

const details = computed(() => findReaction(props.reaction));
</script>

<template>
    <span
        v-if="details"
        class="inline-flex items-center gap-1.5 text-sm font-medium"
        :class="details.colour"
        data-test="reaction"
    >
        <component
            :is="details.icon"
            class="size-4 text-current"
            aria-hidden="true"
        />
        {{ details.label }}
    </span>
</template>
