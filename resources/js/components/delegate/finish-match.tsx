import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { MatchRow } from '@/types/delegate';

type Props = {
    match: MatchRow;
    score: [number, number];
    disabled: boolean;
    onFinish: (penalties: [number, number] | null) => void;
};

/** Asks once before the result becomes public; a draw also needs the penalties. */
export function FinishMatch({ match, score, disabled, onFinish }: Props) {
    const [open, setOpen] = useState(false);
    const [home, setHome] = useState('');
    const [away, setAway] = useState('');

    const draw = score[0] === score[1];
    const penaltiesEntered = home !== '' && away !== '';
    const penaltiesEqual = penaltiesEntered && Number(home) === Number(away);
    const ready = !draw || (penaltiesEntered && !penaltiesEqual);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (ready) {
            setOpen(false);
            onFinish(draw ? [Number(home), Number(away)] : null);
        }
    };

    const fields = [
        { id: 'home-penalties', name: match.home, value: home, set: setHome },
        { id: 'away-penalties', name: match.away, value: away, set: setAway },
    ];

    return (
        <>
            <button
                type="button"
                disabled={disabled}
                onClick={() => setOpen(true)}
                className="h-13 cursor-pointer rounded-full bg-league px-3 text-lg font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
            >
                Završi utakmicu
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="bg-white font-guest text-coal">
                    <DialogTitle className="pr-6 text-xl font-bold">
                        Završiti utakmicu?
                    </DialogTitle>
                    <DialogDescription className="text-lg font-semibold text-coal">
                        {match.home} {score[0]} : {score[1]} {match.away}
                    </DialogDescription>
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        {draw && (
                            <div>
                                <p>Neriješeno. Upiši rezultat penala:</p>
                                <div className="mt-3 grid grid-cols-2 gap-3">
                                    {fields.map((field) => (
                                        <div key={field.id} className="min-w-0">
                                            <label
                                                htmlFor={field.id}
                                                className="block truncate font-semibold"
                                            >
                                                {field.name}
                                            </label>
                                            <input
                                                id={field.id}
                                                value={field.value}
                                                onChange={(event) =>
                                                    field.set(
                                                        event.target.value.replace(
                                                            /\D/g,
                                                            '',
                                                        ),
                                                    )
                                                }
                                                inputMode="numeric"
                                                maxLength={2}
                                                autoComplete="off"
                                                className="mt-1 h-14 w-full rounded-xl border border-dim/60 text-center text-2xl font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                                            />
                                        </div>
                                    ))}
                                </div>
                                {penaltiesEqual && (
                                    <p className="mt-2 font-semibold text-red-700">
                                        Penali ne mogu biti neriješeni.
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="flex gap-2">
                            <button
                                type="submit"
                                disabled={!ready}
                                className="h-12 flex-1 cursor-pointer rounded-full bg-league px-5 font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
                            >
                                Završi
                            </button>
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                className="h-12 cursor-pointer rounded-full px-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                            >
                                Odustani
                            </button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
