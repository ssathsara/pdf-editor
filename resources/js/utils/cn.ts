import clsx, { type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/** Joins class names; later Tailwind utilities override conflicting earlier ones (e.g. w-full → w-44). */
export function cn(...values: ClassValue[]): string {
    return twMerge(clsx(values));
}
