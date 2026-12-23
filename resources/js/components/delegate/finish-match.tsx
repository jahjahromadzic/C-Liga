import { useState } from 'react';
import type { FormEvent } from 'react';
import { NumberPair, toFouls, toText } from '@/components/delegate/number-pair';
import type { Fouls } from '@/components/delegate/number-pair';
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
    onFinish: (penalties: [number, number] | null, fouls: Fouls) => void;
};

/** Asks once before the result becomes public; a draw also needs the penalties. */
export function FinishMatch({ match, score, disabled, onFinish }: Props) {
    const [open, setOpen] = useState(false);
    // A corrected match had its penalties; they are offered again.
    const [penalties, setPenalties] = useState(
        toText(match.penalties ?? [null, null]),
    );
    const [fouls, setFouls] = useState(toText(match.fouls));

    const draw = score[0] === score[1];
    const [home, away] = penalties;
    const penaltiesEntered = home !== '' && away !== '';
    const penaltiesEqual = penaltiesEntered && Number(home) === Number(away);
    const ready = !draw || (penaltiesEntered && !penaltiesEqual);

    const submit = (event: FormEvent) => {
        event.preventDefault();

        if (ready) {
            setOpen(false);
            onFinish(
                draw ? [Number(home), Number(away)] : null,
                toFouls(fouls),
            );
        }
    };

    return (
        <>
            <button
                type="button"
                disabled={disabled}
                onClick={() => setOpen(true)}
                className="h-13 cursor-pointer rounded-full bg-league px-3 text-lg font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
            >
                {match.correcting ? 'Završi ispravku' : 'Završi utakmicu'}
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent
                    className="bg-white font-guest text-coal"
                    onOpenAutoFocus={(event) => {
                        // Fouls can wait: do not open the keyboard for them.
                        if (!draw) {
                            event.preventDefault();
                            (event.currentTarget as HTMLElement).focus();
                        }
                    }}
                >
                    <DialogTitle className="pr-6 text-xl font-bold">
                        {match.correcting
                            ? 'Završiti ispravku?'
                            : 'Završiti utakmicu?'}
                    </DialogTitle>
                    <DialogDescription className="text-lg font-semibold text-coal">
                        {match.home} {score[0]} : {score[1]} {match.away}
                    </DialogDescription>
                    <form onSubmit={submit} className="flex flex-col gap-5">
                        {draw && (
                            <div>
                                <p className="mb-2">
                                    Neriješeno. Upiši rezultat penala:
                                </p>
                                <NumberPair
                                    id="penalties"
                                    match={match}
                                    value={penalties}
                                    onChange={setPenalties}
                                />
                                {penaltiesEqual && (
                                    <p className="mt-2 font-semibold text-red-700">
                                        Penali ne mogu biti neriješeni.
                                    </p>
                                )}
                            </div>
                        )}
                        <div>
                            <p className="mb-2">
                                Prekršaji u cijeloj utakmici (možeš ih upisati i
                                kasnije, prije slanja turnira):
                            </p>
                            <NumberPair
                                id="fouls"
                                match={match}
                                value={fouls}
                                onChange={setFouls}
                            />
                        </div>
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
