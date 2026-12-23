import { X } from 'lucide-react';
import { useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { SheetEntry } from '@/types/delegate';

type Props = {
    entries: SheetEntry[];
    busy: boolean;
    onRemove: (entry: SheetEntry) => void;
};

/** Every goal and card of the match, latest first, so one in the middle can be taken out too. */
export function EntryList({ entries, busy, onRemove }: Props) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="-my-2 h-10 shrink-0 cursor-pointer rounded-full px-2 font-semibold underline outline-none focus-visible:ring-2 focus-visible:ring-coal"
            >
                Svi upisi
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="bg-white font-guest text-coal">
                    <DialogTitle className="pr-6 text-xl font-bold">
                        Golovi i kartoni
                    </DialogTitle>
                    <DialogDescription className="text-base text-dim">
                        Ukloni ono što je pogrešno, pa upiši tačno.
                    </DialogDescription>
                    {entries.length === 0 ? (
                        <p className="text-lg">Ništa nije upisano.</p>
                    ) : (
                        <ul className="-mr-3 max-h-[50svh] scroll-slim divide-y divide-rule overflow-y-auto pr-3">
                            {entries.map((entry) => (
                                <li
                                    key={`${entry.kind}-${entry.id}`}
                                    className="flex min-h-14 items-center gap-3"
                                >
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-lg leading-6 font-semibold">
                                            {entry.text}
                                        </span>
                                        <span className="block text-sm leading-5 text-dim">
                                            {entry.team}
                                        </span>
                                    </span>
                                    <button
                                        type="button"
                                        disabled={busy}
                                        aria-label={`Ukloni: ${entry.text}, ${entry.team}`}
                                        onClick={() => onRemove(entry)}
                                        className="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-xl text-dim outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
                                    >
                                        <X className="size-5" />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                    <button
                        type="button"
                        onClick={() => setOpen(false)}
                        className="mt-1 h-12 cursor-pointer rounded-full bg-league px-5 font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                    >
                        Gotovo
                    </button>
                </DialogContent>
            </Dialog>
        </>
    );
}
