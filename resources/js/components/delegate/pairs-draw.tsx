import { router } from '@inertiajs/react';
import { useState } from 'react';
import {
    Choice,
    ConfirmButton,
    drawModes,
    TeamButton,
} from '@/components/delegate/controls';
import { crosswise, knockout } from '@/routes/delegate/draw';
import type { DrawTeam } from '@/types/delegate';

type Props = {
    tournamentId: number;
    teams: DrawTeam[];
    canAddThirdPlace: boolean;
    canCross: boolean;
};

/** One knockout round: the software draws it, or the delegate enters a physical draw. */
export function PairsDraw({
    tournamentId,
    teams,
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
    const isFinal = teams.length === 2;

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

    return (
        <div className="flex flex-col gap-5">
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

            {mode === 'random' ? (
                <>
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
                </>
            ) : (
                <>
                    <ol className="divide-y divide-line">
                        {Array.from({ length: pairCount }, (_, i) => (
                            <li
                                key={i}
                                className="grid min-h-11 grid-cols-[2rem_1fr_1.5rem_1fr] items-center text-lg font-bold"
                            >
                                <span className="text-base font-semibold text-ink-soft">
                                    {i + 1}
                                </span>
                                <span>{byId.get(order[i * 2])?.name}</span>
                                <span className="text-ink-soft">–</span>
                                <span>{byId.get(order[i * 2 + 1])?.name}</span>
                            </li>
                        ))}
                    </ol>

                    {bye && (
                        <p className="rounded-lg bg-league-mist px-4 py-3 font-semibold">
                            {bye.hadBye
                                ? `${bye.name} je već jednom prošla bez igranja, pa ne može opet. Poništi i unesi drugačije.`
                                : `Bez igranja prolazi: ${bye.name}`}
                        </p>
                    )}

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

                    <button
                        type="button"
                        disabled={order.length === 0}
                        onClick={() => setOrder(order.slice(0, -1))}
                        className="h-12 cursor-pointer rounded-lg border border-navy px-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:cursor-default disabled:opacity-50"
                    >
                        Poništi zadnju ekipu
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
                </>
            )}

            {canCross && (
                <div className="border-t border-line pt-5">
                    <p className="mb-3 text-ink-soft">
                        Ako je dogovoreno da grupe igraju jedna protiv druge (A
                        protiv B), žrijeb nije potreban.
                    </p>
                    <ConfirmButton
                        question="Napraviti parove grupa protiv grupe?"
                        detail="Prvi iz jedne grupe igra s ekipom iz druge (A–B, C–D)."
                        confirmLabel="Napravi parove"
                        onConfirm={() => router.post(crosswise(tournamentId))}
                    >
                        Grupa protiv grupe, bez žrijeba
                    </ConfirmButton>
                </div>
            )}
        </div>
    );
}
