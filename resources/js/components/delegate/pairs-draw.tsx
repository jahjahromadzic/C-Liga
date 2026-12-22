import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Choice,
    ConfirmButton,
    drawModes,
    TeamButton,
} from '@/components/delegate/controls';
import { BottomBar, ScrollArea } from '@/components/delegate/screen';
import { crosswise, knockout } from '@/routes/delegate/draw';
import type { DrawTeam } from '@/types/delegate';

type Props = {
    tournamentId: number;
    teams: DrawTeam[];
    isFinal: boolean;
    canAddThirdPlace: boolean;
    canCross: boolean;
};

/** One knockout round: the software draws it, or the delegate enters a physical draw. */
export function PairsDraw({
    tournamentId,
    teams,
    isFinal,
    canAddThirdPlace,
    canCross,
}: Props) {
    const [mode, setMode] = useState<'random' | 'manual'>('random');
    const [order, setOrder] = useState<number[]>([]);
    const [thirdPlace, setThirdPlace] = useState<'yes' | 'no'>('no');

    const pairCount = Math.floor(teams.length / 2);
    const hasBye = teams.length % 2 === 1;
    const byId = new Map(teams.map((team) => [team.id, team]));
    const waiting = teams.filter((team) => !order.includes(team.id));
    const pairsDone = order.length === pairCount * 2;
    // In a physical draw the last team left goes through without playing.
    const bye = hasBye && pairsDone ? waiting[0] : undefined;

    const save = () => {
        router.post(knockout(tournamentId), {
            mode,
            pairs: Array.from({ length: pairCount }, (_, i) =>
                order.slice(i * 2, i * 2 + 2),
            ).filter((pair) => pair.length === 2),
            bye: bye?.id ?? null,
            third_place: thirdPlace === 'yes',
        });
    };

    const byeText = hasBye ? ' Jedna ekipa prolazi bez igranja.' : '';

    // The pair that is being drawn right now, always visible above the list.
    const current = Math.min(Math.floor(order.length / 2), pairCount - 1);

    return (
        <>
            <div className="mt-3 mb-3 flex shrink-0 flex-col gap-3">
                {!isFinal && (
                    <Choice
                        label="Kako se izvlače parovi?"
                        options={drawModes}
                        value={mode}
                        onChange={setMode}
                    />
                )}
                {canAddThirdPlace && (
                    <Choice
                        label="Igra li se i utakmica za 3. mjesto?"
                        options={[
                            { value: 'yes', label: 'Da' },
                            { value: 'no', label: 'Ne' },
                        ]}
                        value={thirdPlace}
                        onChange={setThirdPlace}
                    />
                )}
                {mode === 'manual' && !pairsDone && (
                    <p className="rounded-lg bg-navy-deep px-4 py-2.5 text-lg font-bold text-white">
                        <span className="text-league-light">
                            {current + 1}. par:
                        </span>{' '}
                        {byId.get(order[current * 2])?.name ?? '…'} –{' '}
                        {byId.get(order[current * 2 + 1])?.name ?? '…'}
                    </p>
                )}
            </div>

            {mode === 'random' ? (
                <>
                    <ScrollArea>
                        <ul className="flex flex-wrap gap-2">
                            {teams.map((team) => (
                                <li
                                    key={team.id}
                                    className="rounded-lg bg-league-mist px-3 py-2 font-semibold"
                                >
                                    {team.name}
                                </li>
                            ))}
                        </ul>
                    </ScrollArea>
                    <BottomBar>
                        <ConfirmButton
                            question={
                                isFinal ? 'Napraviti finale?' : 'Izvući parove?'
                            }
                            detail={
                                isFinal
                                    ? `${teams[0].name} – ${teams[1].name}`
                                    : `Ekipa: ${teams.length}, utakmica: ${pairCount}.${byeText} Žrijeb se ne može ponoviti.`
                            }
                            confirmLabel={isFinal ? 'Napravi finale' : 'Izvuci'}
                            onConfirm={save}
                        >
                            {isFinal ? 'Napravi finale' : 'Izvuci parove'}
                        </ConfirmButton>
                        {canCross && (
                            <CrossGroups tournamentId={tournamentId} />
                        )}
                    </BottomBar>
                </>
            ) : (
                <>
                    <ScrollArea className="flex flex-col gap-5">
                        {!pairsDone && (
                            <div>
                                <p className="font-semibold">
                                    Pritisni ekipe redom kako su izvučene
                                </p>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {waiting.map((team) => (
                                        <TeamButton
                                            key={team.id}
                                            onClick={() =>
                                                setOrder([...order, team.id])
                                            }
                                        >
                                            {team.name}
                                        </TeamButton>
                                    ))}
                                </div>
                            </div>
                        )}
                        {bye && (
                            <p className="rounded-lg bg-league-mist px-4 py-3 font-semibold">
                                {bye.hadBye
                                    ? `${bye.name} je već jednom prošla bez igranja, pa ne može opet. Poništi i unesi drugačije.`
                                    : `Bez igranja prolazi: ${bye.name}`}
                            </p>
                        )}
                        {order.length > 1 && (
                            <div>
                                <p className="font-semibold">Izvučeno</p>
                                <ol className="divide-y divide-line">
                                    {Array.from(
                                        {
                                            length: Math.floor(
                                                order.length / 2,
                                            ),
                                        },
                                        (_, i) => (
                                            <li
                                                key={i}
                                                className="grid min-h-11 grid-cols-[2rem_1fr_1.5rem_1fr] items-center py-1 text-lg leading-6 font-bold"
                                            >
                                                <span className="text-base font-semibold text-ink-soft">
                                                    {i + 1}
                                                </span>
                                                <span>
                                                    {
                                                        byId.get(order[i * 2])
                                                            ?.name
                                                    }
                                                </span>
                                                <span className="text-ink-soft">
                                                    –
                                                </span>
                                                <span>
                                                    {
                                                        byId.get(
                                                            order[i * 2 + 1],
                                                        )?.name
                                                    }
                                                </span>
                                            </li>
                                        ),
                                    )}
                                </ol>
                            </div>
                        )}
                    </ScrollArea>
                    <BottomBar>
                        <div className="grid grid-cols-[8.5rem_1fr] gap-3">
                            <button
                                type="button"
                                disabled={order.length === 0}
                                onClick={() => setOrder(order.slice(0, -1))}
                                className="h-13 cursor-pointer rounded-lg border border-navy font-semibold outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:cursor-default disabled:opacity-50"
                            >
                                Poništi zadnju
                            </button>
                            <ConfirmButton
                                disabled={!pairsDone || bye?.hadBye}
                                question="Sačuvati ove parove?"
                                detail="Provjeri još jednom. Poslije toga se parovi ne mogu mijenjati."
                                confirmLabel="Sačuvaj"
                                onConfirm={save}
                            >
                                Sačuvaj parove
                            </ConfirmButton>
                        </div>
                    </BottomBar>
                </>
            )}
        </>
    );
}

/** Agreed in advance that the groups play each other: no draw. */
function CrossGroups({ tournamentId }: { tournamentId: number }) {
    return (
        <ConfirmButton
            quiet
            question="Napraviti parove grupa protiv grupe?"
            detail="Bez žrijeba: ekipe iz jedne grupe igraju s ekipama iz druge (A protiv B, C protiv D)."
            confirmLabel="Napravi parove"
            onConfirm={() => router.post(crosswise(tournamentId))}
        >
            Bez žrijeba, grupa protiv grupe
        </ConfirmButton>
    );
}
