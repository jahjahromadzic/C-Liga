import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/delegate/controls';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import {
    Screen,
    ScreenMain,
    ScrollArea,
    Tabs,
} from '@/components/delegate/screen';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { useSave } from '@/hooks/use-save';
import { pay, takeBack } from '@/routes/delegate/charges';
import { show as showTournament } from '@/routes/delegate/tournaments';

type ChargeRow = {
    id: number;
    type: string;
    /** The player, or the team when the whole team owes. */
    who: string;
    /** Team of the player. */
    team: string | null;
    /** Tournament of an older debt; null: this one. */
    from: string | null;
    amount: number;
    /** Who took the money and when. */
    note: string | null;
    canTakeBack: boolean;
};

type Props = {
    tournament: { id: number; name: string };
    canEnterData: boolean;
    unpaid: ChargeRow[];
    settled: ChargeRow[];
    collected: number;
};

const money = (amount: number): string =>
    `${amount.toLocaleString('de-DE', { minimumFractionDigits: Number.isInteger(amount) ? 0 : 2 })} KM`;

/** Everything the teams and players at this tournament owe, and what was paid. */
export default function ChargesIndex({
    tournament,
    canEnterData,
    unpaid,
    settled,
    collected,
}: Props) {
    const { busy, failed, save } = useSave();
    const [view, setView] = useState<'unpaid' | 'settled'>(
        unpaid.length > 0 || settled.length === 0 ? 'unpaid' : 'settled',
    );
    const rows = view === 'unpaid' ? unpaid : settled;
    const owed = unpaid.reduce((sum, row) => sum + row.amount, 0);

    return (
        <Screen>
            <Head title="Kazne i uplate" />
            <DelegateHeader
                title="Kazne i uplate"
                subtitle={tournament.name}
                back={{
                    href: showTournament(tournament.id),
                    label: 'Nazad na turnir',
                }}
            />
            <TournamentNav tournamentId={tournament.id} current="charges" />

            <ScreenMain className="pt-1.5">
                <Tabs
                    label="Kazne i uplate"
                    tabs={[
                        {
                            key: 'unpaid',
                            label: `Neplaćeno (${unpaid.length})`,
                        },
                        {
                            key: 'settled',
                            label: `Plaćeno (${settled.length})`,
                        },
                    ]}
                    current={view}
                    onChange={setView}
                />
                <p className="flex shrink-0 items-baseline justify-between gap-4 pb-2">
                    <span className="text-dim">
                        {view === 'unpaid'
                            ? 'Ukupno za naplatu'
                            : 'Ukupno naplaćeno'}
                    </span>
                    <span className="text-2xl font-extrabold tabular-nums">
                        {money(view === 'unpaid' ? owed : collected)}
                    </span>
                </p>
                {failed && (
                    <p
                        role="alert"
                        className="mb-2 shrink-0 rounded-xl bg-red-700 px-4 py-3 font-semibold text-white"
                    >
                        Nije spremljeno. Provjeri internet, pa pokušaj ponovo.
                    </p>
                )}
                <ScrollArea>
                    {rows.length === 0 && (
                        <p className="border-t border-rule pt-4 text-dim">
                            {view === 'unpaid'
                                ? 'Niko ništa ne duguje. Kazna za crveni karton i taksa za igrača preko limita upisuju se same.'
                                : 'Još nema uplata.'}
                        </p>
                    )}
                    <ul className="divide-y divide-rule border-rule not-empty:border-t">
                        {rows.map((row) => (
                            <li
                                key={row.id}
                                className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3"
                            >
                                <div className="min-w-0 flex-1 basis-48">
                                    <p className="text-lg leading-6 font-bold">
                                        {row.who}
                                    </p>
                                    <p className="text-[0.9375rem] leading-5 text-dim">
                                        {[row.team, row.type]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </p>
                                    {row.from && (
                                        <p className="text-sm leading-5 font-semibold text-red-700">
                                            Dug od ranije: {row.from}
                                        </p>
                                    )}
                                    {row.note && (
                                        <p className="text-sm leading-5 text-dim">
                                            {row.note}
                                        </p>
                                    )}
                                </div>
                                <span className="shrink-0 text-lg font-extrabold whitespace-nowrap tabular-nums">
                                    {money(row.amount)}
                                </span>
                                {canEnterData && view === 'unpaid' && (
                                    <div className="ml-auto w-32 shrink-0">
                                        <ConfirmButton
                                            small
                                            disabled={busy}
                                            question={`Da li je plaćeno ${money(row.amount)}?`}
                                            detail={`${[row.who, row.team, row.type].filter(Boolean).join(', ')}. Uplata se bilježi na tvoje ime.`}
                                            confirmLabel="Da, plaćeno je"
                                            onConfirm={() =>
                                                save(pay(tournament.id), {
                                                    charge_id: row.id,
                                                })
                                            }
                                        >
                                            Plaćeno
                                        </ConfirmButton>
                                    </div>
                                )}
                                {canEnterData && row.canTakeBack && (
                                    <div className="ml-auto w-28 shrink-0">
                                        <ConfirmButton
                                            quiet
                                            disabled={busy}
                                            question="Uplata je upisana greškom?"
                                            detail={`${row.who}, ${money(row.amount)}. Vraća se među neplaćene.`}
                                            confirmLabel="Da, vrati"
                                            onConfirm={() =>
                                                save(takeBack(tournament.id), {
                                                    charge_id: row.id,
                                                })
                                            }
                                        >
                                            Nije plaćeno
                                        </ConfirmButton>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                </ScrollArea>
            </ScreenMain>
        </Screen>
    );
}
