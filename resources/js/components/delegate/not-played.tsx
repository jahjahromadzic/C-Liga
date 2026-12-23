import { useState } from 'react';
import { Choice } from '@/components/delegate/controls';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import type { MatchSheet } from '@/types/delegate';

export type NotPlayedReason = 'no_show' | 'forfeit';

type Props = {
    sheet: MatchSheet;
    /** Entered so far. */
    score: [number, number];
    disabled: boolean;
    onConfirm: (reason: NotPlayedReason, entryId: number) => void;
};

/**
 * The match is not played (or not finished): 3:0 for the other team, unless it already leads by
 * more than three goals (čl. 7.11).
 */
export function NotPlayed({ sheet, score, disabled, onConfirm }: Props) {
    const [open, setOpen] = useState(false);
    // Once a goal or a card is entered, both teams are clearly there.
    const started = sheet.seen > 0;
    const [reason, setReason] = useState<NotPlayedReason | null>(
        started ? 'forfeit' : null,
    );
    const [entryId, setEntryId] = useState<number | null>(null);

    const team = [sheet.home, sheet.away].find((s) => s.entryId === entryId);
    const winner = sheet.home === team ? sheet.away : sheet.home;

    const consequence = () => {
        if (!team || !reason) {
            return '';
        }

        const [home, away] = score;
        const lead = winner === sheet.home ? home - away : away - home;
        const result =
            lead > 3
                ? `Ostaje rezultat ${home}:${away}, pobjednik je ${winner.name}.`
                : `${winner.name} dobija 3:0.`;

        if (reason === 'forfeit') {
            return `${result} ${team.name} nema dodatne kazne.`;
        }

        return team.absencePenalty
            ? `${result} ${team.name} dobija ${sheet.absence.points} bod i kaznu ${sheet.absence.fine} KM.`
            : `${result} ${team.name} nema dodatne kazne.`;
    };

    return (
        <>
            <button
                type="button"
                disabled={disabled}
                onClick={() => setOpen(true)}
                className="min-h-12 w-full cursor-pointer rounded-full px-4 font-semibold text-dim underline outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
            >
                {started ? 'Prekini utakmicu' : 'Utakmica se ne igra'}
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="bg-white font-guest text-coal">
                    <DialogTitle className="pr-6 text-xl font-bold">
                        {started ? 'Prekid utakmice' : 'Utakmica se ne igra'}
                    </DialogTitle>
                    <DialogDescription className="sr-only">
                        Izaberi ekipu zbog koje se utakmica ne igra do kraja.
                    </DialogDescription>
                    {!started && (
                        <Choice
                            label="Šta se desilo?"
                            options={[
                                {
                                    value: 'no_show',
                                    label: 'Ekipa nije došla',
                                },
                                { value: 'forfeit', label: 'Ekipa predaje' },
                            ]}
                            value={reason}
                            onChange={setReason}
                        />
                    )}
                    <Choice
                        label={
                            started
                                ? 'Koja ekipa predaje ili više nema dovoljno igrača?'
                                : 'Koja ekipa?'
                        }
                        options={[sheet.home, sheet.away].map((side) => ({
                            value: side.entryId,
                            label: side.name,
                        }))}
                        value={entryId}
                        onChange={setEntryId}
                    />
                    {consequence() && (
                        <p className="rounded-xl bg-league-mist px-4 py-3 font-semibold">
                            {consequence()}
                        </p>
                    )}
                    <div className="flex gap-2">
                        <button
                            type="button"
                            disabled={!reason || !entryId}
                            onClick={() => {
                                if (reason && entryId) {
                                    setOpen(false);
                                    onConfirm(reason, entryId);
                                }
                            }}
                            className="h-12 flex-1 cursor-pointer rounded-full bg-league px-5 font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
                        >
                            Potvrdi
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
