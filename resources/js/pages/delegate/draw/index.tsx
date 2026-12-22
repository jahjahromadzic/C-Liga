import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Choice } from '@/components/delegate/controls';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { GroupsDraw } from '@/components/delegate/groups-draw';
import { PairsDraw } from '@/components/delegate/pairs-draw';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { show as showTournament } from '@/routes/delegate/tournaments';
import type { DrawnGroup, DrawnRound, NextDraw } from '@/types/delegate';

type Props = {
    tournament: { id: number; name: string };
    canEnterData: boolean;
    draw: NextDraw;
    groups: DrawnGroup[];
    rounds: DrawnRound[];
};

export default function DrawIndex({
    tournament,
    canEnterData,
    draw,
    groups,
    rounds,
}: Props) {
    const [system, setSystem] = useState<'knockout' | 'groups'>('knockout');

    const canDraw =
        canEnterData && (draw.stage === 'first' || draw.stage === 'next');
    const showPairs = draw.stage === 'next' || system === 'knockout';

    return (
        <>
            <Head title="Žrijeb" />
            <DelegateHeader
                title="Žrijeb"
                subtitle={tournament.name}
                back={{
                    href: showTournament(tournament.id),
                    label: 'Nazad na turnir',
                }}
            />
            <TournamentNav tournamentId={tournament.id} current="draw" />

            <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col gap-8 px-5 py-6">
                {canDraw && (
                    <section className="flex flex-col gap-5">
                        <div className="flex items-baseline justify-between gap-4">
                            <h2 className="text-2xl font-bold">{draw.title}</h2>
                            <span className="text-ink-soft">
                                Ekipa: {draw.teams.length}
                            </span>
                        </div>

                        {draw.stage === 'first' && draw.teams.length >= 4 && (
                            <Choice
                                label="Kako se igra turnir?"
                                options={[
                                    { value: 'knockout', label: 'Kup' },
                                    { value: 'groups', label: 'Grupe pa kup' },
                                ]}
                                value={system}
                                onChange={setSystem}
                            />
                        )}

                        {showPairs ? (
                            <PairsDraw
                                key={draw.title}
                                tournamentId={tournament.id}
                                teams={draw.teams}
                                canAddThirdPlace={draw.canAddThirdPlace}
                                canCross={draw.canCross}
                            />
                        ) : (
                            <GroupsDraw
                                tournamentId={tournament.id}
                                teams={draw.teams}
                            />
                        )}
                    </section>
                )}

                {canEnterData && !canDraw && draw.message && (
                    <p className="rounded-lg bg-league-mist px-4 py-3 text-lg font-semibold">
                        {draw.message}
                    </p>
                )}

                {rounds.map((round) => (
                    <section key={round.title}>
                        <h2 className="text-xl font-bold">{round.title}</h2>
                        <ul className="mt-1 divide-y divide-line">
                            {round.matches.map((match) => (
                                <li
                                    key={match.home}
                                    className="grid min-h-12 grid-cols-[1fr_1.5rem_1fr] items-center text-lg font-semibold"
                                >
                                    <span>{match.home}</span>
                                    {match.away === null ? (
                                        <span className="col-span-2 text-right text-base font-normal text-ink-soft">
                                            prolazi bez igranja
                                        </span>
                                    ) : (
                                        <>
                                            <span className="text-center text-ink-soft">
                                                –
                                            </span>
                                            <span className="text-right">
                                                {match.away}
                                            </span>
                                        </>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}

                {groups.length > 0 && (
                    <section>
                        <h2 className="text-xl font-bold">Grupe</h2>
                        <p className="text-ink-soft">
                            {groups[0].advance === 1
                                ? 'Prolazi samo prva ekipa.'
                                : 'Prolaze prva i druga ekipa.'}
                        </p>
                        <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                            {groups.map((group) => (
                                <div
                                    key={group.name}
                                    className="rounded-lg border border-line p-4"
                                >
                                    <h3 className="font-bold">
                                        Grupa {group.name}
                                    </h3>
                                    <ul className="mt-1">
                                        {group.teams.map((team) => (
                                            <li
                                                key={team}
                                                className="py-0.5 font-semibold"
                                            >
                                                {team}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    </section>
                )}
            </main>
        </>
    );
}
