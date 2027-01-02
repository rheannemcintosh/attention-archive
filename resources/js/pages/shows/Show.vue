<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight, ExternalLink } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import ReactionPicker from '@/components/media/ReactionPicker.vue';
import ShowStatus from '@/components/media/ShowStatus.vue';
import WhenWatchedDialog from '@/components/media/WhenWatchedDialog.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import type { StatusDetails } from '@/lib/mediaStatus';
import type { Reaction } from '@/lib/reaction';
import type { RoughDate } from '@/lib/roughDate';
import { formatRoughDate, today } from '@/lib/roughDate';
import { index } from '@/routes/shows';
import { show as episodePage } from '@/routes/shows/episodes';
import {
    destroy as unmarkWatched,
    update as markWatched,
} from '@/routes/shows/episodes/watched';
import { update as markSeasonWatched } from '@/routes/shows/seasons/watched';
import { update as markShowWatched } from '@/routes/shows/watched';

type Episode = {
    id: number;
    number: number | null;
    title: string;
    releasedOn: string | null;
    watched: (RoughDate & { reaction: Reaction | null }) | null;
};

type Season = {
    id: number;
    number: number | null;
    title: string;
    reaction: Reaction | null;
    watchedCount: number;
    episodes: Episode[];
};

const props = defineProps<{
    show: {
        id: number;
        title: string;
        firstAirYear: number | null;
        imdbUrl: string | null;
        status: StatusDetails;
        reaction: Reaction | null;
    };
    seasons: Season[];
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

// What is being marked as watched, or whose date is being changed: one
// episode, every episode of a season, or every episode of the show.
type Choosing =
    | { kind: 'episode'; episode: Episode }
    | { kind: 'season'; season: Season }
    | { kind: 'show' };

const choosing = ref<Choosing | null>(null);
const choosingOpen = ref(false);

// Specials are left out of the whole show unless they're asked for.
const includeSpecials = ref(false);

const choosingDialog = computed(() => {
    const target = choosing.value;

    switch (target?.kind) {
        case 'episode':
            return {
                title: target.episode.watched
                    ? 'Change when you watched it'
                    : 'When did you watch it?',
                description: target.episode.title,
                action: markWatched(episodeArgs(target.episode)),
                current: target.episode.watched,
                data: undefined,
            };
        case 'season':
            return {
                title: `When did you watch ${target.season.title}?`,
                description: `Every episode that's out is marked as watched then. Episodes you've already marked keep their dates.`,
                action: markSeasonWatched({
                    show: props.show.id,
                    season: target.season.id,
                }),
                current: null,
                data: undefined,
            };
        case 'show':
            return {
                title: `When did you watch ${props.show.title}?`,
                description: `Every episode that's out is marked as watched then. Episodes you've already marked keep their dates.`,
                action: markShowWatched(props.show.id),
                current: null,
                data: { include_specials: includeSpecials.value },
            };
        default:
            return null;
    }
});

function chooseWhen(episode: Episode): void {
    choosing.value = { kind: 'episode', episode };
    choosingOpen.value = true;
}

function chooseWhenSeason(season: Season): void {
    choosing.value = { kind: 'season', season };
    choosingOpen.value = true;
}

function chooseWhenShow(): void {
    choosing.value = { kind: 'show' };
    includeSpecials.value = false;
    choosingOpen.value = true;
}

function isSpecials(season: Season): boolean {
    return season.number === 0;
}

// Episodes that are out and not yet watched, which marking their season or
// the show would mark. An episode without a release date isn't out yet.
function unwatchedCount(season: Season): number {
    const now = today();

    return season.episodes.filter(
        (episode) =>
            episode.watched === null &&
            episode.releasedOn !== null &&
            episode.releasedOn <= now,
    ).length;
}

const canMarkShow = computed(() =>
    props.seasons.some((season) => unwatchedCount(season) > 0),
);

const hasUnwatchedSpecials = computed(() =>
    props.seasons.some(
        (season) => isSpecials(season) && unwatchedCount(season) > 0,
    ),
);

// The episode waiting for the user to confirm it should be unmarked, as its
// reaction would be removed too.
const unmarking = ref<Episode | null>(null);
const unmarkingOpen = ref(false);

function unmark(episode: Episode, confirmed = false): void {
    if (episode.watched?.reaction && !confirmed) {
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

            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="canMarkShow"
                    variant="outline"
                    data-test="mark-show-watched"
                    @click="chooseWhenShow"
                >
                    Mark show as watched
                </Button>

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
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <ShowStatus :show="show" />
            <ReactionPicker
                :show-id="show.id"
                :item="show"
                :reaction="show.reaction"
                variant="outline"
            />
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
            <div
                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1"
            >
                <div class="flex items-center gap-2">
                    <h3 class="font-medium">{{ season.title }}</h3>
                    <ReactionPicker
                        :show-id="show.id"
                        :item="season"
                        :reaction="season.reaction"
                    />
                </div>
                <div class="flex items-center gap-2">
                    <span
                        v-if="season.episodes.length > 0"
                        class="text-muted-foreground text-sm"
                        data-test="season-progress"
                    >
                        {{ season.watchedCount }} of
                        {{ season.episodes.length }} watched
                    </span>
                    <Button
                        v-if="unwatchedCount(season) > 0"
                        variant="ghost"
                        size="sm"
                        :aria-label="`Mark ${season.title} as watched`"
                        data-test="mark-season-watched"
                        @click="chooseWhenSeason(season)"
                    >
                        Mark season as watched
                    </Button>
                </div>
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
                        <div
                            class="flex flex-wrap items-center gap-x-2 pr-2 pb-2 lg:flex-nowrap lg:pb-0"
                        >
                            <CollapsibleTrigger
                                class="hover:bg-muted/50 focus-visible:ring-ring/50 group flex min-w-0 basis-full items-baseline gap-3 px-3 py-2 text-left outline-none focus-visible:ring-[3px] lg:flex-1"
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

                            <div class="shrink-0 lg:w-36">
                                <ReactionPicker
                                    :show-id="show.id"
                                    :item="episode"
                                    :reaction="
                                        episode.watched?.reaction ?? null
                                    "
                                />
                            </div>

                            <div
                                class="ml-auto flex shrink-0 items-center justify-end gap-1 lg:w-52"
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
        :title="choosingDialog?.title ?? ''"
        :description="choosingDialog?.description"
        :action="choosingDialog?.action ?? null"
        :current="choosingDialog?.current ?? null"
        :data="choosingDialog?.data"
    >
        <div
            v-if="choosing?.kind === 'show' && hasUnwatchedSpecials"
            class="flex items-center gap-3"
        >
            <Checkbox
                id="include-specials"
                v-model="includeSpecials"
                data-test="include-specials"
            />
            <Label for="include-specials">Include specials</Label>
        </div>
    </WhenWatchedDialog>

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
