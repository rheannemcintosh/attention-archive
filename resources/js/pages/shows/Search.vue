<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { Check, Plus, Search, Tv, X } from '@lucide/vue';
import { nextTick, ref, watch } from 'vue';
import AlertError from '@/components/AlertError.vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { search, show as showPage, store } from '@/routes/shows';

type ShowResult = {
    tmdbId: number;
    addedShowId: number | null;
    name: string;
    firstAirYear: number | null;
    posterUrl: string | null;
    overview: string | null;
};

const props = defineProps<{
    query: string;
    results: ShowResult[] | null;
    unavailable: boolean;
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

const term = ref(props.query);

// Keep the box in step with the search the page is showing, such as after
// going back to an earlier search.
watch(
    () => props.query,
    (query) => (term.value = query),
);

/**
 * Empty the search box and, if a search is showing, clear its results too.
 */
function clear(): void {
    term.value = '';

    const focusBox = () => document.getElementById('q')?.focus();

    if (props.query === '' && props.results === null && !props.unavailable) {
        void nextTick(focusBox);

        return;
    }

    router.get(
        search.url(),
        {},
        {
            preserveScroll: true,
            preserveState: true,
            replace: true,
            onFinish: () => void nextTick(focusBox),
        },
    );
}
</script>

<template>
    <Head title="Search for a TV show" />

    <div class="flex flex-col gap-6 p-4">
        <Heading
            title="Search for a TV show"
            description="Find a show by name to add it to your archive."
        />

        <Form
            v-bind="search.form()"
            :options="{ preserveScroll: true }"
            class="flex max-w-xl items-end gap-2"
            v-slot="{ processing }"
        >
            <div class="relative grid flex-1 gap-2">
                <Label for="q" class="sr-only">Show name</Label>
                <Input
                    id="q"
                    v-model="term"
                    name="q"
                    type="search"
                    placeholder="Show name, e.g. The Office"
                    maxlength="200"
                    autocomplete="off"
                    autofocus
                    required
                    class="pr-9 [&::-webkit-search-cancel-button]:appearance-none"
                    @keydown.esc.prevent="clear"
                />
                <button
                    v-if="term !== ''"
                    type="button"
                    class="text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 absolute inset-y-0 right-0 flex w-9 items-center justify-center rounded-r-md outline-none focus-visible:ring-[3px]"
                    aria-label="Clear search"
                    data-test="clear-search"
                    @click="clear"
                >
                    <X class="size-4" />
                </button>
            </div>
            <Button type="submit" :disabled="processing">
                <Spinner v-if="processing" />
                <Search v-else />
                Search
            </Button>
        </Form>

        <AlertError
            v-if="unavailable"
            title="Search isn't working right now"
            :errors="[
                'We couldn\'t reach the TV show search. Please try again later.',
            ]"
        />

        <template v-else-if="results !== null">
            <p
                v-if="results.length === 0"
                class="text-muted-foreground text-sm"
                data-test="no-results"
            >
                No shows were found for “{{ query }}”.
            </p>

            <ul v-else class="grid max-w-3xl gap-3" data-test="results">
                <li
                    v-for="show in results"
                    :key="show.tmdbId"
                    class="flex gap-4 rounded-xl border p-3"
                >
                    <img
                        v-if="show.posterUrl"
                        :src="show.posterUrl"
                        :alt="`Poster for ${show.name}`"
                        class="bg-muted h-27 w-18 shrink-0 rounded-md object-cover"
                        loading="lazy"
                    />
                    <div
                        v-else
                        class="bg-muted text-muted-foreground flex h-27 w-18 shrink-0 items-center justify-center rounded-md"
                        aria-hidden="true"
                    >
                        <Tv class="size-6" />
                    </div>

                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                        <div class="flex flex-wrap items-baseline gap-x-2">
                            <h3 class="font-medium">{{ show.name }}</h3>
                            <span class="text-muted-foreground text-sm">
                                {{ show.firstAirYear ?? 'Year unknown' }}
                            </span>
                        </div>
                        <p
                            v-if="show.overview"
                            class="text-muted-foreground line-clamp-2 text-sm"
                        >
                            {{ show.overview }}
                        </p>
                    </div>

                    <div class="shrink-0 self-center">
                        <Button
                            v-if="show.addedShowId !== null"
                            variant="outline"
                            as-child
                        >
                            <Link
                                :href="showPage(show.addedShowId)"
                                data-test="added-show"
                            >
                                <Check />
                                In your archive
                            </Link>
                        </Button>
                        <Form
                            v-else
                            v-bind="store.form()"
                            v-slot="{ processing }"
                        >
                            <input
                                type="hidden"
                                name="tmdb_id"
                                :value="show.tmdbId"
                            />
                            <Button
                                type="submit"
                                :disabled="processing"
                                :aria-label="`Add ${show.name} to your archive`"
                                data-test="add-show"
                            >
                                <Spinner v-if="processing" />
                                <Plus v-else />
                                Add
                            </Button>
                        </Form>
                    </div>
                </li>
            </ul>
        </template>
    </div>
</template>
