<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import ReactionLabel from '@/components/media/ReactionLabel.vue';
import { Button } from '@/components/ui/button';
import type { Reaction } from '@/lib/reaction';
import { findReaction, reactions } from '@/lib/reaction';
import { index } from '@/routes/reactions';
import { show as showPage } from '@/routes/shows';

type Item = {
    id: number;
    type: 'show' | 'season' | 'episode';
    title: string;
    showId: number;
    showTitle: string;
    seasonNumber: number | null;
    seasonTitle: string | null;
    episodeNumber: number | null;
    reaction: Reaction;
};

defineProps<{
    items: Item[];
    reaction: Reaction | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'My reactions',
                href: index(),
            },
        ],
    },
});

const filters: { value: Reaction | null; label: string }[] = [
    { value: null, label: 'All' },
    ...reactions,
];

function filterHref(value: Reaction | null) {
    return value === null ? index() : index({ query: { reaction: value } });
}

/**
 * What an item is and where it belongs, such as "Episode · Severance, Season 1,
 * episode 2".
 */
function describe(item: Item): string {
    switch (item.type) {
        case 'show':
            return 'Show';
        case 'season':
            return `Season · ${item.showTitle}`;
        case 'episode':
            return `Episode · ${[
                item.showTitle,
                item.seasonTitle,
                item.episodeNumber !== null && `episode ${item.episodeNumber}`,
            ]
                .filter(Boolean)
                .join(', ')}`;
    }
}
</script>

<template>
    <Head title="My reactions" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <Heading
            title="My reactions"
            description="The shows, seasons and episodes you've reacted to."
        />

        <nav class="flex flex-wrap gap-2" aria-label="Filter by reaction">
            <Button
                v-for="filter in filters"
                :key="filter.label"
                :variant="filter.value === reaction ? 'default' : 'outline'"
                size="sm"
                as-child
            >
                <Link
                    :href="filterHref(filter.value)"
                    :aria-current="
                        filter.value === reaction ? 'page' : undefined
                    "
                    :data-test="`filter-${filter.value ?? 'all'}`"
                    preserve-scroll
                >
                    {{ filter.label }}
                </Link>
            </Button>
        </nav>

        <p
            v-if="items.length === 0"
            class="text-muted-foreground text-sm"
            data-test="no-reactions"
        >
            {{
                reaction === null
                    ? "You haven't reacted to anything yet. Open a show to react to it, or to its seasons and episodes."
                    : `You haven't given anything ${findReaction(reaction)?.label} yet.`
            }}
        </p>

        <ul v-else class="divide-y rounded-xl border" data-test="reactions">
            <li v-for="item in items" :key="item.id">
                <Link
                    :href="showPage(item.showId)"
                    class="hover:bg-muted/50 focus-visible:ring-ring/50 flex items-center justify-between gap-4 px-4 py-3 outline-none focus-visible:ring-[3px]"
                    data-test="reacted-item"
                >
                    <span class="flex min-w-0 flex-col">
                        <span class="font-medium">{{ item.title }}</span>
                        <span class="text-muted-foreground text-sm">
                            {{ describe(item) }}
                        </span>
                    </span>
                    <ReactionLabel :reaction="item.reaction" class="shrink-0" />
                </Link>
            </li>
        </ul>
    </div>
</template>
