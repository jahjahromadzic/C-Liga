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
                            'min-h-12 min-w-14 flex-1 cursor-pointer rounded-lg border-2 px-3 py-1.5 leading-5 font-bold outline-none focus-visible:ring-2 focus-visible:ring-navy',
                            option.value === value
                                ? 'border-navy bg-navy-soft/40'
                                : 'border-line bg-white',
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
    /** A side action: looks like a link. */
    quiet?: boolean;
    onConfirm: () => void;
};

/** Main action that cannot be undone: asks once before doing it. */
export function ConfirmButton({
    children,
    question,
    detail,
    confirmLabel,
    disabled,
    quiet,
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
                    'w-full cursor-pointer rounded-lg outline-none focus-visible:ring-2 disabled:cursor-default disabled:opacity-50',
                    quiet
                        ? 'h-11 font-semibold text-ink-soft underline focus-visible:ring-navy'
                        : 'h-13 bg-navy px-6 text-lg font-bold text-white focus-visible:ring-league',
                )}
            >
                {children}
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="bg-white font-panel text-ink">
                    <DialogTitle className="text-xl font-bold">
                        {question}
                    </DialogTitle>
                    <DialogDescription className="text-base text-ink-soft">
                        {detail}
                    </DialogDescription>
                    <div className="mt-2 flex gap-2">
                        <button
                            type="button"
                            onClick={() => {
                                setOpen(false);
                                onConfirm();
                            }}
                            className="h-12 flex-1 cursor-pointer rounded-lg bg-navy px-5 font-bold text-white outline-none focus-visible:ring-2 focus-visible:ring-league"
                        >
                            {confirmLabel}
                        </button>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="h-12 cursor-pointer rounded-lg px-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-navy"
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
            className="min-h-11 cursor-pointer rounded-lg border border-ink-soft/40 bg-white px-3 py-1.5 font-semibold outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-navy"
        >
            {children}
        </button>
    );
}

export const drawModes: { value: 'random' | 'manual'; label: string }[] = [
    { value: 'random', label: 'Izvlači softver' },
    { value: 'manual', label: 'Izvlačimo ručno' },
];
