<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronRight, ExternalLink } from '@lucide/vue';
import { reactive } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { Spinner } from '@/components/ui/spinner';
import { search } from '@/routes/shows';
import { show as episodePage } from '@/routes/shows/episodes';

type Episode = {
    id: number;
    number: number | null;
    title: string;
    releasedOn: string | null;
};

type Season = {
    id: number;
    number: number | null;
    title: string;
    episodes: Episode[];
};

const props = defineProps<{
    show: {
        id: number;
        title: string;
        firstAirYear: number | null;
        imdbUrl: string | null;
    };
    seasons: Season[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Search for a TV show',
                href: search(),
            },
        ],
    },
});

type Details =
    | { state: 'loading' }
    | { state: 'loaded'; overview: string | null }
    | { state: 'unavailable' };

// Descriptions aren't kept in the archive, so each is fetched the first time
// its episode is opened and remembered for as long as the page is open.
const details = reactive<Record<number, Details>>({});

async function loadDetails(episode: Episode): Promise<void> {
    const current = details[episode.id];

    if (current && current.state !== 'unavailable') {
        return;
    }

    details[episode.id] = { state: 'loading' };

    try {
        const response = await fetch(
            episodePage.url({ show: props.show.id, episode: episode.id }),
            { headers: { Accept: 'application/json' } },
        );

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        const body = (await response.json()) as {
            overview: string | null;
            unavailable: boolean;
        };

        details[episode.id] = body.unavailable
            ? { state: 'unavailable' }
            : { state: 'loaded', overview: body.overview };
    } catch {
        details[episode.id] = { state: 'unavailable' };
    }
}

function describe(detail: Details | undefined): string {
    if (detail?.state === 'unavailable') {
        return "We couldn't load the description right now. Close and open the episode to try again.";
    }

    if (detail?.state === 'loaded') {
        return detail.overview ?? 'TMDB has no description for this episode.';
    }

    return '';
}

const dateFormat = new Intl.DateTimeFormat(undefined, {
    dateStyle: 'medium',
    timeZone: 'UTC',
});

function formatDate(date: string | null): string {
    return date === null
        ? 'Release date unknown'
        : dateFormat.format(new Date(`${date}T00:00:00Z`));
}
</script>

<template>
    <Head :title="show.title" />

    <div class="flex max-w-3xl flex-col gap-6 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="show.title"
                :description="
                    show.firstAirYear
                        ? `First aired in ${show.firstAirYear}`
                        : undefined
                "
            />

            <Button v-if="show.imdbUrl" variant="outline" as-child>
                <a
                    :href="show.imdbUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-test="imdb-link"
                >
                    <ExternalLink />
                    View on IMDb
                </a>
            </Button>
        </div>

        <p
            v-if="seasons.length === 0"
            class="text-muted-foreground text-sm"
            data-test="no-seasons"
        >
            TMDB doesn't list any seasons for this show yet.
        </p>

        <section
            v-for="season in seasons"
            :key="season.id"
            class="flex flex-col gap-2"
            data-test="season"
        >
            <h3 class="font-medium">{{ season.title }}</h3>

            <p
                v-if="season.episodes.length === 0"
                class="text-muted-foreground text-sm"
            >
                No episodes yet.
            </p>

            <ol v-else class="divide-y rounded-xl border">
                <li
                    v-for="episode in season.episodes"
                    :key="episode.id"
                    data-test="episode"
                >
                    <Collapsible
                        @update:open="(open) => open && loadDetails(episode)"
                    >
                        <CollapsibleTrigger
                            class="hover:bg-muted/50 focus-visible:ring-ring/50 group flex w-full items-baseline gap-3 px-3 py-2 text-left outline-none focus-visible:ring-[3px]"
                        >
                            <ChevronRight
                                class="text-muted-foreground size-4 shrink-0 self-center transition-transform group-data-[state=open]:rotate-90"
                                aria-hidden="true"
                            />
                            <span
                                class="text-muted-foreground w-8 shrink-0 text-sm tabular-nums"
                            >
                                {{ episode.number ?? '–' }}
                            </span>
                            <span class="min-w-0 flex-1">{{
                                episode.title
                            }}</span>
                            <span
                                class="text-muted-foreground shrink-0 text-sm"
                            >
                                {{ formatDate(episode.releasedOn) }}
                            </span>
                        </CollapsibleTrigger>

                        <CollapsibleContent
                            class="text-muted-foreground px-3 pb-3 pl-[4.25rem] text-sm"
                            data-test="episode-details"
                        >
                            <span
                                v-if="
                                    (details[episode.id]?.state ??
                                        'loading') === 'loading'
                                "
                                class="flex items-center gap-2"
                            >
                                <Spinner /> Loading the description…
                            </span>
                            <template v-else>
                                {{ describe(details[episode.id]) }}
                            </template>
                        </CollapsibleContent>
                    </Collapsible>
                </li>
            </ol>
        </section>
    </div>
</template>
