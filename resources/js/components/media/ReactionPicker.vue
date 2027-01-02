<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Check, SmilePlus } from '@lucide/vue';
import { ref } from 'vue';
import ReactionLabel from '@/components/media/ReactionLabel.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Reaction } from '@/lib/reaction';
import { findReaction, reactions } from '@/lib/reaction';
import { destroy, update } from '@/routes/shows/reactions';

/**
 * The user's reaction to a show, or to one of its seasons or episodes, with a
 * menu to choose, change or clear it.
 */
const props = withDefaults(
    defineProps<{
        showId: number;
        item: { id: number; title: string };
        reaction: Reaction | null;
        variant?: 'ghost' | 'outline';
    }>(),
    { variant: 'ghost' },
);

const busy = ref(false);

function visitOptions() {
    busy.value = true;

    return {
        preserveScroll: true,
        onFinish: () => (busy.value = false),
    };
}

function choose(reaction: Reaction): void {
    if (reaction === props.reaction) {
        return;
    }

    router.put(
        update.url({ show: props.showId, item: props.item.id }),
        { reaction },
        visitOptions(),
    );
}

function clear(): void {
    router.delete(
        destroy.url({ show: props.showId, item: props.item.id }),
        visitOptions(),
    );
}
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button
                :variant="variant"
                size="sm"
                :disabled="busy"
                :aria-label="
                    reaction
                        ? `Change your reaction to ${item.title}, now ${findReaction(reaction)?.label}`
                        : `React to ${item.title}`
                "
                data-test="react"
            >
                <ReactionLabel v-if="reaction" :reaction="reaction" />
                <span
                    v-else
                    class="text-muted-foreground inline-flex items-center gap-1.5"
                >
                    <SmilePlus aria-hidden="true" />
                    React
                </span>
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="start">
            <DropdownMenuItem
                v-for="option in reactions"
                :key="option.value"
                :data-test="`react-${option.value}`"
                @select="choose(option.value)"
            >
                <ReactionLabel :reaction="option.value" />
                <template v-if="option.value === reaction">
                    <Check class="ml-auto" aria-hidden="true" />
                    <span class="sr-only">(chosen)</span>
                </template>
            </DropdownMenuItem>
            <template v-if="reaction">
                <DropdownMenuSeparator />
                <DropdownMenuItem data-test="clear-reaction" @select="clear">
                    Clear reaction
                </DropdownMenuItem>
            </template>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
