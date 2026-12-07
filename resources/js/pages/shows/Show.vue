<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight, ExternalLink } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import WhenWatchedDialog from '@/components/media/WhenWatchedDialog.vue';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Spinner } from '@/components/ui/spinner';
import type { RoughDate } from '@/lib/roughDate';
import { formatRoughDate, today } from '@/lib/roughDate';
import { search } from '@/routes/shows';
import { show as episodePage } from '@/routes/shows/episodes';
import {
    destroy as unmarkWatched,
    update as markWatched,
} from '@/routes/shows/episodes/watched';

type Episode = {
    id: number;
    number: number | null;
    title: string;
    releasedOn: string | null;
    watched: (RoughDate & { hasReaction: boolean }) | null;
};

type Season = {
    id: number;
    number: number | null;
    title: string;
    watchedCount: number;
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

// Episodes being marked or unmarked, so their buttons can't be pressed twice.
const busy = reactive(new Set<number>());

function visitOptions(episode: Episode) {
    busy.add(episode.id);

    return {
        preserveScroll: true,
        onFinish: () => busy.delete(episode.id),
    };
}

function episodeArgs(episode: Episode) {
    return { show: props.show.id, episode: episode.id };
}

function watchedToday(episode: Episode): void {
    router.put(
        markWatched.url(episodeArgs(episode)),
        { precision: 'day', date: today() },
        visitOptions(episode),
    );
}

// The episode whose date is being chosen or changed.
const choosing = ref<Episode | null>(null);
const choosingOpen = ref(false);
const choosingAction = computed(() =>
    choosing.value ? markWatched(episodeArgs(choosing.value)) : null,
);

function chooseWhen(episode: Episode): void {
    choosing.value = episode;
    choosingOpen.value = true;
}

// The episode waiting for the user to confirm it should be unmarked, as its
// reaction would be removed too.
const unmarking = ref<Episode | null>(null);
const unmarkingOpen = ref(false);

function unmark(episode: Episode, confirmed = false): void {
    if (episode.watched?.hasReaction && !confirmed) {
        unmarking.value = episode;
        unmarkingOpen.value = true;

        return;
    }

    unmarkingOpen.value = false;
    router.delete(
        unmarkWatched.url(episodeArgs(episode)),
        visitOptions(episode),
    );
}

function seenLabel(watched: RoughDate): string {
    const date = formatRoughDate(watched);

    return date === null ? 'Seen' : `Seen ${date}`;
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
            <div class="flex items-baseline justify-between gap-4">
                <h3 class="font-medium">{{ season.title }}</h3>
                <span
                    v-if="season.episodes.length > 0"
                    class="text-muted-foreground text-sm"
                    data-test="season-progress"
                >
                    {{ season.watchedCount }} of
                    {{ season.episodes.length }} watched
                </span>
            </div>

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
                        <div class="flex items-center gap-2 pr-2">
                            <CollapsibleTrigger
                                class="hover:bg-muted/50 focus-visible:ring-ring/50 group flex min-w-0 flex-1 items-baseline gap-3 px-3 py-2 text-left outline-none focus-visible:ring-[3px]"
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

                            <div
                                class="flex w-52 shrink-0 items-center justify-end gap-1"
                            >
                                <template v-if="episode.watched">
                                    <span class="text-sm" data-test="seen">
                                        {{ seenLabel(episode.watched) }}
                                    </span>
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                :disabled="busy.has(episode.id)"
                                                :aria-label="`Edit when you watched ${episode.title}`"
                                                data-test="edit-watched"
                                            >
                                                Edit
                                                <ChevronDown />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                data-test="change-date"
                                                @select="chooseWhen(episode)"
                                            >
                                                Change date…
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                data-test="unmark"
                                                @select="unmark(episode)"
                                            >
                                                Unmark as watched
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </template>

                                <DropdownMenu v-else>
                                    <DropdownMenuTrigger as-child>
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            class="shrink-0"
                                            :disabled="busy.has(episode.id)"
                                            data-test="mark-watched"
                                        >
                                            Mark as watched
                                            <ChevronDown />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem
                                            data-test="watched-today"
                                            @select="watchedToday(episode)"
                                        >
                                            Today
                                        </DropdownMenuItem>
                                        <DropdownMenuItem
                                            data-test="another-date"
                                            @select="chooseWhen(episode)"
                                        >
                                            Another date…
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </div>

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

    <WhenWatchedDialog
        v-model:open="choosingOpen"
        :title="
            choosing?.watched
                ? 'Change when you watched it'
                : 'When did you watch it?'
        "
        :description="choosing?.title"
        :action="choosingAction"
        :current="choosing?.watched ?? null"
    />

    <Dialog v-model:open="unmarkingOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Unmark this episode?</DialogTitle>
                <DialogDescription>
                    Your reaction to “{{ unmarking?.title }}” will be removed
                    too.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary">Cancel</Button>
                </DialogClose>
                <Button
                    variant="destructive"
                    data-test="confirm-unmark"
                    @click="unmarking && unmark(unmarking, true)"
                >
                    Unmark
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
