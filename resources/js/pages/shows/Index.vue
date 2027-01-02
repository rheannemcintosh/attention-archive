<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import StatusBadge from '@/components/media/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import type { MediaStatus, StatusDetails } from '@/lib/mediaStatus';
import { describeDates, statusLabels } from '@/lib/mediaStatus';
import { index, search, show as showPage } from '@/routes/shows';

defineProps<{
    shows: {
        id: number;
        title: string;
        firstAirYear: number | null;
        status: StatusDetails;
    }[];
    status: MediaStatus | null;
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'My shows',
                href: index(),
            },
        ],
    },
});

const filters: { value: MediaStatus | null; label: string }[] = [
    { value: null, label: 'All' },
    { value: 'started', label: statusLabels.started },
    { value: 'finished', label: statusLabels.finished },
    { value: 'dropped', label: statusLabels.dropped },
];

function filterHref(value: MediaStatus | null) {
    return value === null ? index() : index({ query: { status: value } });
}
</script>

<template>
    <Head title="My shows" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <Heading
            title="My shows"
            description="The shows in your archive, and where you are with each."
        />

        <nav class="flex flex-wrap gap-2" aria-label="Filter by status">
            <Button
                v-for="filter in filters"
                :key="filter.label"
                :variant="filter.value === status ? 'default' : 'outline'"
                size="sm"
                as-child
            >
                <Link
                    :href="filterHref(filter.value)"
                    :aria-current="filter.value === status ? 'page' : undefined"
                    :data-test="`filter-${filter.value ?? 'all'}`"
                    preserve-scroll
                >
                    {{ filter.label }}
                </Link>
            </Button>
        </nav>

        <div
            v-if="shows.length === 0"
            class="text-muted-foreground flex flex-col items-start gap-3 text-sm"
            data-test="no-shows"
        >
            <template v-if="status === null">
                <p>You haven't added any shows yet.</p>
                <Button variant="outline" as-child>
                    <Link :href="search()">
                        <Search />
                        Search for a TV show
                    </Link>
                </Button>
            </template>
            <p v-else>
                None of your shows are marked as
                {{ statusLabels[status] }}.
            </p>
        </div>

        <ul v-else class="divide-y rounded-xl border" data-test="shows">
            <li v-for="show in shows" :key="show.id">
                <Link
                    :href="showPage(show.id)"
                    class="hover:bg-muted/50 focus-visible:ring-ring/50 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-3 outline-none focus-visible:ring-[3px]"
                    data-test="show"
                >
                    <span class="flex flex-wrap items-baseline gap-x-2">
                        <span class="font-medium">{{ show.title }}</span>
                        <span class="text-muted-foreground text-sm">
                            {{ show.firstAirYear ?? 'Year unknown' }}
                        </span>
                    </span>
                    <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="text-muted-foreground text-sm">
                            {{ describeDates(show.status) }}
                        </span>
                        <StatusBadge :status="show.status.value" />
                    </span>
                </Link>
            </li>
        </ul>
    </div>
</template>
