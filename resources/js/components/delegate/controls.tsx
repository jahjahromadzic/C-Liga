import { useState } from 'react';
import type { ReactNode } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { cn } from '@/lib/utils';

type ChoiceProps<T extends string | number> = {
    label: string;
    options: { value: T; label: string }[];
    /** null: nothing chosen yet */
    value: T | null;
    onChange: (value: T) => void;
};

/** One question with a few big answers next to each other. */
export function Choice<T extends string | number>({
    label,
    options,
    value,
    onChange,
}: ChoiceProps<T>) {
    return (
        <fieldset>
            <legend className="font-semibold">{label}</legend>
            <div className="mt-1.5 flex flex-wrap gap-2">
                {options.map((option) => (
                    <button
                        key={option.value}
                        type="button"
                        aria-pressed={option.value === value}
                        onClick={() => onChange(option.value)}
                        className={cn(
                            'min-h-12 min-w-14 flex-1 cursor-pointer rounded-xl border-2 px-3 py-1.5 leading-5 font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal',
                            option.value === value
                                ? 'border-coal bg-coal text-white'
                                : 'border-stone bg-white',
                        )}
                    >
                        {option.label}
                    </button>
                ))}
            </div>
        </fieldset>
    );
}

type ConfirmProps = {
    children: ReactNode;
    question: string;
    detail: string;
    confirmLabel: string;
    disabled?: boolean;
    /**
     * Something is being saved: the question opens, but the answer waits. The button itself stays
     * enabled, because leaving a field saves it in the middle of the click and would swallow it.
     */
    busy?: boolean;
    /** A side action: looks like a link. */
    quiet?: boolean;
    /** In a row of a list. */
    small?: boolean;
    onConfirm: () => void;
};

/** Main action that cannot be undone: asks once before doing it. */
export function ConfirmButton({
    children,
    question,
    detail,
    confirmLabel,
    disabled,
    busy,
    quiet,
    small,
    onConfirm,
}: ConfirmProps) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                disabled={disabled}
                onClick={() => setOpen(true)}
                className={cn(
                    'w-full cursor-pointer rounded-full outline-none focus-visible:ring-2 disabled:cursor-default disabled:opacity-50',
                    quiet
                        ? 'h-11 font-semibold text-dim underline focus-visible:ring-coal'
                        : 'bg-league text-coal focus-visible:ring-coal',
                    !quiet &&
                        (small
                            ? 'h-11 px-4 font-bold'
                            : 'h-13 px-6 text-lg font-extrabold'),
                )}
            >
                {children}
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="bg-white font-guest text-coal">
                    <DialogTitle className="text-xl font-bold">
                        {question}
                    </DialogTitle>
                    <DialogDescription className="text-base text-dim">
                        {detail}
                    </DialogDescription>
                    <div className="mt-2 flex gap-2">
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => {
                                setOpen(false);
                                onConfirm();
                            }}
                            className="h-12 flex-1 cursor-pointer rounded-full bg-league px-5 font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
                        >
                            {confirmLabel}
                        </button>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="h-12 cursor-pointer rounded-full px-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                        >
                            Odustani
                        </button>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}

export function TeamButton({
    children,
    onClick,
}: {
    children: ReactNode;
    onClick: () => void;
}) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="min-h-11 cursor-pointer rounded-xl border border-stone bg-white px-3 py-1.5 font-semibold outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-coal"
        >
            {children}
        </button>
    );
}

export const drawModes: { value: 'random' | 'manual'; label: string }[] = [
    { value: 'random', label: 'Izvlači softver' },
    { value: 'manual', label: 'Izvlačimo ručno' },
];
