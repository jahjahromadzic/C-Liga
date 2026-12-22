import { Head, Link } from '@inertiajs/react';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { MatchList } from '@/components/delegate/match-list';
import { MatchPanel } from '@/components/delegate/match-panel';
import { Scoreboard } from '@/components/delegate/scoreboard';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { cn } from '@/lib/utils';
import { show as draw } from '@/routes/delegate/draw';
import { index, show } from '@/routes/delegate/matches';
import { show as showTournament } from '@/routes/delegate/tournaments';
import type { MatchRow, MatchSheet } from '@/types/delegate';

type Props = {
    tournament: { id: number; name: string };
    canEnterData: boolean;
    matches: MatchRow[];
    finalDrawn: boolean;
    selected: MatchSheet | null;
};

/** Phone: the list, or the chosen match. Laptop: both side by side. */
export default function MatchesIndex({
    tournament,
    canEnterData,
    matches,
    finalDrawn,
    selected,
}: Props) {
    const chosen = matches.find((match) => match.id === selected?.id);
    const onPitch = matches.find((match) => match.status === 'on_pitch');
    const finished = matches.filter((match) => match.status === 'finished');
    const title = chosen
        ? `${chosen.number}. utakmica, ${chosen.label}`
        : 'Utakmice';

    return (
        <>
            <Head title={title} />
            <DelegateHeader
                title={title}
                subtitle={
                    chosen
                        ? tournament.name
                        : `${tournament.name}, završeno ${finished.length} od ${matches.length}`
                }
                back={
                    chosen
                        ? {
                              href: index(tournament.id),
                              label: 'Nazad na utakmice',
                          }
                        : {
                              href: showTournament(tournament.id),
                              label: 'Nazad na turnir',
                          }
                }
            />
            <div className={cn(chosen && 'hidden lg:block')}>
                <TournamentNav tournamentId={tournament.id} current="matches" />
            </div>

            <main
                className={cn(
                    'mx-auto w-full flex-1 px-5 py-6',
                    chosen
                        ? 'grid max-w-5xl content-start gap-x-12 lg:grid-cols-[2fr_3fr]'
                        : 'flex max-w-2xl flex-col gap-6',
                )}
            >
                {!chosen && onPitch && (
                    <section className="-mx-5 -mt-6 bg-navy px-5 py-5 sm:mx-0 sm:mt-0 sm:rounded-lg">
                        <p className="mb-3 text-center font-semibold text-league-light">
                            Na terenu
                        </p>
                        <Scoreboard
                            home={onPitch.home}
                            away={onPitch.away}
                            score={onPitch.score ?? [0, 0]}
                        />
                        <Link
                            href={show({
                                tournament: tournament.id,
                                match: onPitch.id,
                            })}
                            className="mt-4 flex h-13 items-center justify-center rounded-lg bg-league text-lg font-bold text-ink outline-none focus-visible:ring-2 focus-visible:ring-white"
                        >
                            {canEnterData
                                ? 'Upiši gol ili završi'
                                : 'Otvori utakmicu'}
                        </Link>
                    </section>
                )}

                {!chosen && finished.length === matches.length && (
                    <div className="rounded-lg bg-league-mist px-4 py-4">
                        <p className="text-lg font-semibold">
                            {matches.length === 0
                                ? 'Utakmice će biti ovdje kad se izvuče žrijeb.'
                                : 'Sve izvučene utakmice su završene.'}
                        </p>
                        {!finalDrawn && canEnterData && (
                            <Link
                                href={draw(tournament.id)}
                                className="mt-3 flex h-12 items-center justify-center rounded-lg bg-navy px-5 font-bold text-white outline-none focus-visible:ring-2 focus-visible:ring-league"
                            >
                                Idi na žrijeb
                            </Link>
                        )}
                    </div>
                )}

                <div className={cn('min-w-0', chosen && 'hidden lg:block')}>
                    <MatchList
                        tournamentId={tournament.id}
                        matches={
                            chosen
                                ? matches
                                : matches.filter((match) => match !== onPitch)
                        }
                        selectedId={chosen?.id ?? null}
                        canStart={canEnterData && !onPitch}
                    />
                </div>

                {chosen && selected && (
                    <MatchPanel
                        key={selected.id}
                        tournamentId={tournament.id}
                        match={chosen}
                        sheet={selected}
                        canEnterData={canEnterData}
                    />
                )}
            </main>
        </>
    );
}
