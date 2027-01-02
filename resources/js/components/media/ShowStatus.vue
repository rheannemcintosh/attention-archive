<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, onBeforeUnmount, ref } from 'vue';
import StatusBadge from '@/components/media/StatusBadge.vue';
import WhenWatchedDialog from '@/components/media/WhenWatchedDialog.vue';
import { Button } from '@/components/ui/button';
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
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { StatusDetails } from '@/lib/mediaStatus';
import { describeDates } from '@/lib/mediaStatus';
import type { RoughDate } from '@/lib/roughDate';
import { update as changeStarted } from '@/routes/shows/started';
import {
    destroy as clearStatus,
    update as markStatus,
} from '@/routes/shows/status';

/**
 * Where the user is with a show, with a menu to change it. After the latest
 * episode is marked as watched, it also asks whether the show is finished.
 */
const props = defineProps<{
    show: { id: number; title: string; status: StatusDetails };
}>();

const dates = computed(() => describeDates(props.show.status));

type Choice = 'started' | 'finished' | 'dropped' | 'start-date';

const choice = ref<Choice>('started');
const choosingOpen = ref(false);

// When the latest episode was watched, offered as the finish date.
const suggested = ref<RoughDate | null>(null);

const dialog = computed(() => {
    const { status } = props.show;

    switch (choice.value) {
        case 'started':
        case 'start-date':
            return {
                title: 'When did you start it?',
                current: status.started,
            };
        case 'finished':
            return {
                title: 'When did you finish it?',
                current: suggested.value ?? status.finished,
            };
        case 'dropped':
            return {
                title: 'When did you stop watching it?',
                current: status.finished,
            };
    }
});

const action = computed(() =>
    choice.value === 'start-date'
        ? changeStarted(props.show.id)
        : markStatus(props.show.id),
);

const data = computed(() =>
    choice.value === 'start-date' ? undefined : { status: choice.value },
);

function choose(next: Choice, date: RoughDate | null = null): void {
    choice.value = next;
    suggested.value = date;
    choosingOpen.value = true;
}

const busy = ref(false);

function clear(): void {
    busy.value = true;
    router.delete(clearStatus.url(props.show.id), {
        preserveScroll: true,
        onFinish: () => (busy.value = false),
    });
}

const askingOpen = ref(false);
const watchedLatest = ref<RoughDate | null>(null);

onBeforeUnmount(
    router.on('flash', (event) => {
        const asked = event.detail.flash.askFinished as RoughDate | undefined;

        if (asked) {
            watchedLatest.value = asked;
            askingOpen.value = true;
        }
    }),
);

function confirmFinished(): void {
    askingOpen.value = false;
    choose('finished', watchedLatest.value);
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
        <StatusBadge :status="show.status.value" />
        <span
            v-if="dates"
            class="text-muted-foreground text-sm"
            data-test="status-dates"
        >
            {{ dates }}
        </span>

        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="busy"
                    data-test="change-status"
                >
                    Change status
                    <ChevronDown />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="start">
                <DropdownMenuItem
                    v-if="show.status.value !== 'started'"
                    data-test="mark-started"
                    @select="choose('started')"
                >
                    Mark as started…
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="show.status.value !== 'finished'"
                    data-test="mark-finished"
                    @select="choose('finished')"
                >
                    Mark as finished…
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="show.status.value !== 'dropped'"
                    data-test="mark-dropped"
                    @select="choose('dropped')"
                >
                    Mark as dropped…
                </DropdownMenuItem>

                <template v-if="show.status.value !== 'planned'">
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        data-test="change-start-date"
                        @select="choose('start-date')"
                    >
                        {{ show.status.started ? 'Change' : 'Add' }} start date…
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        v-if="show.status.value === 'finished'"
                        data-test="change-finish-date"
                        @select="choose('finished')"
                    >
                        Change finish date…
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        v-if="show.status.value === 'dropped'"
                        data-test="change-dropped-date"
                        @select="choose('dropped')"
                    >
                        Change dropped date…
                    </DropdownMenuItem>
                    <DropdownMenuItem data-test="clear-status" @select="clear">
                        Clear status
                    </DropdownMenuItem>
                </template>
            </DropdownMenuContent>
        </DropdownMenu>
    </div>

    <WhenWatchedDialog
        v-model:open="choosingOpen"
        :title="dialog.title"
        :description="show.title"
        :action="action"
        :current="dialog.current"
        :data="data"
    />

    <Dialog v-model:open="askingOpen">
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Have you finished {{ show.title }}?</DialogTitle>
                <DialogDescription>
                    You've watched the latest episode. If more are on the way,
                    you can keep it as it is.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="secondary" data-test="not-finished">
                        Not yet
                    </Button>
                </DialogClose>
                <Button data-test="confirm-finished" @click="confirmFinished">
                    Yes, I've finished
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
