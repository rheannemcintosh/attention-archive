import { Annoyed, Frown, Laugh, Smile, Star } from '@lucide/vue';
import type { Component } from 'vue';

export type Reaction =
    | 'painful'
    | 'passable'
    | 'pleasant'
    | 'praiseworthy'
    | 'perfect';

/**
 * Every reaction from worst to best, each with its own icon and colour.
 */
export const reactions: {
    value: Reaction;
    label: string;
    icon: Component;
    colour: string;
}[] = [
    {
        value: 'painful',
        label: 'Painful',
        icon: Frown,
        colour: 'text-red-700 dark:text-red-400',
    },
    {
        value: 'passable',
        label: 'Passable',
        icon: Annoyed,
        colour: 'text-amber-700 dark:text-amber-400',
    },
    {
        value: 'pleasant',
        label: 'Pleasant',
        icon: Smile,
        colour: 'text-sky-700 dark:text-sky-400',
    },
    {
        value: 'praiseworthy',
        label: 'Praiseworthy',
        icon: Laugh,
        colour: 'text-emerald-700 dark:text-emerald-400',
    },
    {
        value: 'perfect',
        label: 'Perfect',
        icon: Star,
        colour: 'text-violet-700 dark:text-violet-400',
    },
];

export function findReaction(value: Reaction | null) {
    return reactions.find((reaction) => reaction.value === value) ?? null;
}
