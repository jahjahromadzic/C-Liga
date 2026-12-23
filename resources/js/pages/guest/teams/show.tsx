import { Link, usePoll } from '@inertiajs/react';
import {
    Block,
    Empty,
    Panel,
    Panels,
    StarButton,
} from '@/components/guest/cards';
import { MatchRow } from '@/components/guest/match-row';
import { GuestPage } from '@/components/guest/page';
import { count, isWaiting } from '@/lib/guest';
import { teams } from '@/routes/league';
import { show as showPlayer } from '@/routes/players';
import { show as showTournament } from '@/routes/tournaments';
import type { TournamentSummary, TournamentWithMatches } from '@/types/guest';

type PlayedTournament = {
    tournament: TournamentSummary;
    season: number;
    /** The name with a sponsor it played under, when it was not just its own. */
    as: string | null;
    /** Both only after the league approved the tournament. */
    placement: number | null;
    points: number | null;
};

type Props = {
    team: { id: number; name: string; place: string | null };
    /** In the table of the season guests see now. */
    standing: { rank: number; points: number } | null;
    /** In all seasons. */
    totals: {
        tournaments: number;
        matches: number;
        wins: number;
        goals: number;
    };
    /** Its matches at the last tournament that was drawn. */
    last: TournamentWithMatches | null;
    tournaments: PlayedTournament[];
    players: {
        season: number;
        rows: { id: number; name: string; goals: number }[];
    } | null;
};

/** Public page of a team: place in the league, matches, players and tournaments. */
export default function TeamShow({
    team,
    standing,
    totals,
    last,
    tournaments,
    players,
}: Props) {
    usePoll(
        15_000,
        { only: ['last', 'totals', 'players'] },
        { autoStart: last?.tournament.status === 'live' },
    );

    const seasons = [...new Set(tournaments.map((row) => row.season))].sort(
        (a, b) => b - a,
    );
    const numbers = [
        { label: 'Turnira', value: totals.tournaments },
        { label: 'Utakmica', value: totals.matches },
        { label: 'Pobjeda', value: totals.wins },
        { label: 'Golova', value: totals.goals },
    ];
    const subtitle = [
        team.place,
        standing && `${standing.rank}. mjesto`,
        standing && `${standing.points} bod.`,
    ]
        .filter(Boolean)
        .join(', ');

    return (
        <GuestPage
            section="teams"
            back={teams.url()}
            title={team.name}
            subtitle={subtitle || undefined}
            aside={<StarButton dark team={{ id: team.id, name: team.name }} />}
        >
            {tournaments.length === 0 ? (
                <Empty>Ova ekipa još nije bila ni na jednom turniru.</Empty>
            ) : (
                <Panels>
                    <Panel>
                        <dl className="grid grid-cols-4 divide-x divide-rule">
                            {numbers.map((item) => (
                                <div
                                    key={item.label}
                                    className="flex flex-col-reverse px-1 py-4 text-center"
                                >
                                    <dt className="text-sm text-dim">
                                        {item.label}
                                    </dt>
                                    <dd className="text-[1.75rem] leading-9 font-extrabold tabular-nums">
                                        {item.value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                        {last && <LastMatches {...last} />}
                        <p className="border-t border-rule px-4 py-3 text-sm leading-5 text-dim">
                            Brojevi na vrhu su za sve sezone, i s turnirima koje
                            liga još nije potvrdila.
                        </p>
                    </Panel>
                    {players && players.rows.length > 0 && (
                        <Panel>
                            <Block title={`Igrači ${players.season}.`}>
                                <ul>
                                    {players.rows.map((player) => (
                                        <li
                                            key={player.id}
                                            className="border-t border-rule"
                                        >
                                            <Link
                                                href={showPlayer(player.id)}
                                                className="flex min-h-12 items-center justify-between gap-3 px-4 py-1.5 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
                                            >
                                                <span className="leading-5 font-bold">
                                                    {player.name}
                                                </span>
                                                {player.goals > 0 && (
                                                    <span className="shrink-0 text-sm text-dim">
                                                        {count(
                                                            player.goals,
                                                            'gol',
                                                            'gola',
                                                            'golova',
                                                        )}
                                                    </span>
                                                )}
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            </Block>
                        </Panel>
                    )}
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

/** What is still to be played first, then the results, the latest on top. */
function LastMatches({ tournament, matches }: TournamentWithMatches) {
    const rows = [
        ...matches.filter(isWaiting),
        ...matches.filter((match) => !isWaiting(match)).reverse(),
    ];

    return (
        <Block
            title={tournament.name}
            more={{
                label: 'Otvori turnir',
                href: showTournament.url(tournament.id),
            }}
        >
            <ul>
                {rows.map((match) => (
                    <MatchRow
                        key={match.id}
                        match={match}
                        label={
                            match.status === 'finished'
                                ? match.label
                                : undefined
                        }
                    />
                ))}
            </ul>
        </Block>
    );
}

function Played({ tournament, as, placement, points }: PlayedTournament) {
    return (
        <li className="border-t border-rule">
            <Link
                href={showTournament(tournament.id)}
                className="flex min-h-16 items-center gap-3 px-4 py-2 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
            >
                <span className="min-w-0 flex-1">
                    <span className="block leading-5 font-bold">
                        {tournament.name}
                    </span>
                    <span className="block text-sm leading-5 text-dim">
                        {tournament.dates}
                    </span>
                    {as && (
                        <span className="block text-sm leading-5 text-dim">
                            Kao {as}
                        </span>
                    )}
                </span>
                {placement !== null ? (
                    <span className="shrink-0 text-right">
                        <span className="block leading-5 font-extrabold">
                            {placement}. mjesto
                        </span>
                        <span className="block text-sm leading-5 text-dim">
                            {points} bod.
                        </span>
                    </span>
                ) : (
                    <span className="shrink-0 text-sm font-semibold text-dim">
                        {
                            {
                                planned: 'Prijavljena',
                                live: 'U toku',
                                finished: 'Čeka potvrdu lige',
                            }[tournament.status]
                        }
                    </span>
                )}
            </Link>
        </li>
    );
}
