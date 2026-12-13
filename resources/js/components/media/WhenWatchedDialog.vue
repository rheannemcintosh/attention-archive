<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { DatePrecision, RoughDate } from '@/lib/roughDate';
import { today } from '@/lib/roughDate';
import type { RouteDefinition } from '@/wayfinder';

/**
 * Asks when something was watched: on a date, in a month, in a year, or at
 * an unknown time, and sends the answer to the given route as a precision
 * and a date (2019-06-12, 2019-06 or 2019), along with any extra data. Extra
 * fields can be put in the default slot.
 */
const props = defineProps<{
    title: string;
    description?: string;
    action: RouteDefinition<'put'> | null;
    current: RoughDate | null;
    data?: Record<string, unknown>;
}>();

const open = defineModel<boolean>('open', { required: true });

const options: { value: DatePrecision; label: string }[] = [
    { value: 'day', label: 'On a date' },
    { value: 'month', label: 'In a month' },
    { value: 'year', label: 'In a year' },
    { value: 'unknown', label: "I don't know when" },
];

const monthNames = Array.from({ length: 12 }, (_, i) =>
    new Intl.DateTimeFormat(undefined, {
        month: 'long',
        timeZone: 'UTC',
    }).format(new Date(Date.UTC(2000, i, 1))),
);

const maxDay = computed(() => today());
const maxYear = computed(() => Number(maxDay.value.slice(0, 4)));

const form = useForm({
    precision: 'day' as DatePrecision,
    day: '',
    month: '',
    year: '',
});

// Start from when it was watched, if it was, each time the dialog opens.
watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.clearErrors();

    const current = props.current;
    const [year = '', month = ''] = current?.date?.split('-') ?? [];

    form.precision = current?.precision ?? 'day';
    form.day =
        current?.precision === 'day' && current.date ? current.date : today();
    form.month = month === '' ? '' : String(Number(month));
    form.year = year;
});

// The date is sent in place of the fields it's made from, so its error is
// keyed by a field the form doesn't have.
const error = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.date ?? errors.precision;
});

function submit(): void {
    if (props.action === null) {
        return;
    }

    form.transform((data) => ({
        ...props.data,
        precision: data.precision,
        date: {
            day: data.day,
            month:
                data.month === ''
                    ? ''
                    : `${data.year}-${data.month.padStart(2, '0')}`,
            year: data.year,
            unknown: null,
        }[data.precision],
    })).submit(props.action, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <form class="space-y-6" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ title }}</DialogTitle>
                    <DialogDescription v-if="description">
                        {{ description }}
                    </DialogDescription>
                </DialogHeader>

                <fieldset class="grid gap-2">
                    <legend class="sr-only">How well do you know when?</legend>
                    <label
                        v-for="option in options"
                        :key="option.value"
                        class="has-[:checked]:border-primary has-[:checked]:bg-muted/50 flex cursor-pointer items-center gap-3 rounded-md border px-3 py-2 text-sm"
                    >
                        <input
                            v-model="form.precision"
                            type="radio"
                            name="precision"
                            :value="option.value"
                            class="accent-primary"
                            :data-test="`precision-${option.value}`"
                        />
                        {{ option.label }}
                    </label>
                </fieldset>

                <div v-if="form.precision === 'day'" class="grid gap-2">
                    <Label for="watched-day">Date</Label>
                    <Input
                        id="watched-day"
                        v-model="form.day"
                        type="date"
                        min="1900-01-01"
                        :max="maxDay"
                        required
                    />
                </div>

                <div
                    v-else-if="form.precision === 'month'"
                    class="grid grid-cols-2 gap-4"
                >
                    <div class="grid gap-2">
                        <Label for="watched-month">Month</Label>
                        <Select v-model="form.month">
                            <SelectTrigger id="watched-month" class="w-full">
                                <SelectValue placeholder="Choose a month" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="(name, i) in monthNames"
                                    :key="name"
                                    :value="String(i + 1)"
                                >
                                    {{ name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label for="watched-month-year">Year</Label>
                        <Input
                            id="watched-month-year"
                            v-model="form.year"
                            type="number"
                            inputmode="numeric"
                            min="1900"
                            :max="maxYear"
                            required
                        />
                    </div>
                </div>

                <div v-else-if="form.precision === 'year'" class="grid gap-2">
                    <Label for="watched-year">Year</Label>
                    <Input
                        id="watched-year"
                        v-model="form.year"
                        type="number"
                        inputmode="numeric"
                        min="1900"
                        :max="maxYear"
                        required
                    />
                </div>

                <slot />

                <InputError :message="error" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="secondary"
                            >Cancel</Button
                        >
                    </DialogClose>
                    <Button
                        type="submit"
                        :disabled="form.processing"
                        data-test="save-watched"
                    >
                        Save
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
