import { Link } from '@inertiajs/react';
import { useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { count } from '@/lib/guest';
import { show as showMatch } from '@/routes/delegate/matches';

type Props = {
    tournamentId: number;
    busy: boolean;
    /** Has to be entered before sending. */
    missing: string[];
    /** Empty, but may stay so. */
    emptyOptional: string[];
    withoutFouls: { count: number; matchId: number | null };
    unpaidRedCards: number;
    onSend: () => void;
};

/**
 * Makes the Karton turnira and sends it to the admin. First checks what is not entered: some
 * things stop it, the others are only listed. The button itself is never disabled, because
 * leaving a field saves it in the middle of the click and would swallow it.
 */
export function SendCard({
    tournamentId,
    busy,
    missing,
    emptyOptional,
    withoutFouls,
    unpaidRedCards,
    onSend,
}: Props) {
    const [open, setOpen] = useState(false);
    const complete = missing.length === 0;

    const notes: string[] = [];

    if (emptyOptional.length > 0) {
        notes.push(
            `Na kartonu će pisati da nije upisano: ${emptyOptional.join(', ')}.`,
        );
    }

    if (unpaidRedCards > 0) {
        notes.push(`Neplaćenih crvenih kartona: ${unpaidRedCards}.`);
    }

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="h-13 w-full cursor-pointer rounded-full bg-league px-4 text-lg font-extrabold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal"
            >
                Kreiraj PDF i pošalji adminu
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="bg-white font-guest text-coal">
                    <DialogTitle className="pr-6 text-xl font-bold">
                        {complete
                            ? 'Poslati karton adminu?'
                            : 'Još nije sve upisano'}
                    </DialogTitle>
                    <DialogDescription className="text-base text-dim">
                        {complete
                            ? 'Sve obavezno je upisano. Kad pošalješ, više ne možeš ništa mijenjati.'
                            : 'Prije slanja upiši:'}
                    </DialogDescription>

                    {!complete && (
                        <ul className="list-disc pl-5 text-lg font-semibold">
                            {missing.map((item) => (
                                <li key={item}>
                                    {item.charAt(0).toUpperCase() +
                                        item.slice(1)}
                                </li>
                            ))}
                        </ul>
                    )}
                    {complete && notes.map((note) => <p key={note}>{note}</p>)}
                    {complete && withoutFouls.matchId !== null && (
                        <p>
                            Prekršaji nisu upisani za{' '}
                            {count(
                                withoutFouls.count,
                                'utakmicu',
                                'utakmice',
                                'utakmica',
                            )}
                            .{' '}
                            <Link
                                href={showMatch({
                                    tournament: tournamentId,
                                    match: withoutFouls.matchId,
                                })}
                                className="font-semibold text-royal underline outline-royal focus-visible:outline-2"
                            >
                                Upiši ih
                            </Link>
                        </p>
                    )}

                    <div className="mt-2 flex gap-2">
                        {complete && (
                            <button
                                type="button"
                                disabled={busy}
                                onClick={() => {
                                    setOpen(false);
                                    onSend();
                                }}
                                className="h-12 flex-1 cursor-pointer rounded-full bg-league px-5 font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
                            >
                                Pošalji
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className={
                                complete
                                    ? 'h-12 cursor-pointer rounded-full px-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal'
                                    : 'h-12 flex-1 cursor-pointer rounded-full bg-league px-5 font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal'
                            }
                        >
                            {complete ? 'Odustani' : 'U redu'}
                        </button>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
