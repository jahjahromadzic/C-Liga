import { Link } from '@inertiajs/react';
import { Block, Empty, Panel, Panels } from '@/components/guest/cards';
import { GuestPage } from '@/components/guest/page';
import { count } from '@/lib/guest';
import { scorers } from '@/routes/league';
import { show as showTeam } from '@/routes/teams';
import { show } from '@/routes/tournaments';
import type { TournamentSummary } from '@/types/guest';

type PlayedTournament = {
    tournament: TournamentSummary;
    season: number;
    team: string;
    goals: number;
};

type Props = {
    player: { id: number; name: string };
    season: number | null;
    /** Place among the scorers of this season. */
    rank: number | null;
    totals: { goals: number; tournaments: number };
    teams: { id: number; name: string; goals: number; tournaments: number }[];
    tournaments: PlayedTournament[];
};

/** Public profile of a player: goals in total, by team and by tournament. */
export default function PlayerShow({
    player,
    season,
    rank,
    totals,
    teams,
    tournaments,
}: Props) {
    const seasons = [...new Set(tournaments.map((row) => row.season))].sort(
        (a, b) => b - a,
    );
    const average =
        totals.tournaments > 0 ? totals.goals / totals.tournaments : 0;

    const numbers = [
        { label: 'Golova', value: String(totals.goals) },
        { label: 'Turnira', value: String(totals.tournaments) },
        {
            label: 'Po turniru',
            value: average.toFixed(2).replace('.', ','),
        },
    ];

    return (
        <GuestPage
            section="scorers"
            back={scorers.url()}
            title={player.name}
            subtitle={
                rank === null
                    ? undefined
                    : `${rank}. strijelac lige u sezoni ${season}.`
            }
        >
            {tournaments.length === 0 ? (
                <Empty>Ovaj igrač još nije bio ni na jednom turniru.</Empty>
            ) : (
                <Panels>
                    <Panel>
                        <dl className="grid grid-cols-3 divide-x divide-rule">
                            {numbers.map((item) => (
                                <div
                                    key={item.label}
                                    className="flex flex-col-reverse px-2 py-4 text-center"
                                >
                                    <dt className="text-sm text-dim">
                                        {item.label}
                                    </dt>
                                    <dd className="text-3xl leading-9 font-extrabold tabular-nums">
                                        {item.value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        {teams.length > 0 && (
                            <Block title="Po ekipama">
                                <ul>
                                    {teams.map((team) => (
                                        <li
                                            key={team.id}
                                            className="border-t border-rule"
                                        >
                                            <Link
                                                href={showTeam(team.id)}
                                                className="flex min-h-14 items-center gap-3 px-4 py-1.5 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
                                            >
                                                <span className="min-w-0 flex-1">
                                                    <span className="block leading-5 font-bold">
                                                        {team.name}
                                                    </span>
                                                    <span className="block text-sm leading-5 text-dim">
                                                        {count(
                                                            team.tournaments,
                                                            'turnir',
                                                            'turnira',
                                                            'turnira',
                                                        )}
                                                    </span>
                                                </span>
                                                <Goals goals={team.goals} />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </Block>
                        )}
                        <p className="border-t border-rule px-4 py-3 text-sm leading-5 text-dim">
                            Ovdje su i turniri koje liga još nije potvrdila, pa
                            golova može biti više nego na listi strijelaca.
                        </p>
                    </Panel>
                    <Panel>
                        {seasons.map((year) => (
                            <Block key={year} title={`Turniri ${year}.`}>
                                <ul>
                                    {tournaments
                                        .filter((row) => row.season === year)
                                        .map((row) => (
                                            <Played
                                                key={row.tournament.id}
                                                {...row}
                                            />
                                        ))}
                                </ul>
                            </Block>
                        ))}
                    </Panel>
                </Panels>
            )}
        </GuestPage>
    );
}

function Played({ tournament, team, goals }: PlayedTournament) {
    return (
        <li className="border-t border-rule">
            <Link
                href={show(tournament.id)}
                className="flex min-h-16 items-center gap-3 px-4 py-2 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
            >
                <span className="min-w-0 flex-1">
                    <span className="block leading-5 font-bold">
                        {tournament.name}
                    </span>
                    <span className="block text-sm leading-5 text-dim">
                        {team}, {tournament.dates}
                    </span>
                </span>
                {tournament.status === 'planned' ? (
                    <span className="text-sm font-semibold text-dim">
                        Prijavljen
                    </span>
                ) : (
                    <Goals goals={goals} />
                )}
            </Link>
        </li>
    );
}

function Goals({ goals }: { goals: number }) {
    return (
        <span className="shrink-0 text-right">
            <span className="text-lg font-extrabold tabular-nums">{goals}</span>{' '}
            <span className="text-sm text-dim">
                {count(goals, 'gol', 'gola', 'golova').split(' ')[1]}
            </span>
        </span>
    );
}
