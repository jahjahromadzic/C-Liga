import { Link, router, usePoll } from '@inertiajs/react';
import { CircleUser } from 'lucide-react';
import { useRef, useState } from 'react';
import {
    Block,
    Empty,
    MyTeamsCard,
    Panel,
    Panels,
    ScorerRows,
    StarButton,
    TournamentLink,
} from '@/components/guest/cards';
import { LeagueTable } from '@/components/guest/league-table';
import { LiveBar, NextBar } from '@/components/guest/now-bar';
import { GuestPage } from '@/components/guest/page';
import { useMyTeams } from '@/hooks/use-my-team';
import { count, ORDER_REGISTERED, playsIn, teamNews } from '@/lib/guest';
import { cn } from '@/lib/utils';
import { login } from '@/routes';
import { scorers as scorersPage, table as tablePage } from '@/routes/league';
import { show as showPlayer } from '@/routes/players';
import { show as showTeam } from '@/routes/teams';
import { index, show } from '@/routes/tournaments';
import type {
    Scorer,
    SearchResults,
    TableRow,
    TournamentWithMatches,
    UpcomingTournament,
} from '@/types/guest';

type Props = {
    season: number | null;
    live: TournamentWithMatches[];
    upcoming: UpcomingTournament[];
    last: TournamentWithMatches | null;
    /** An earlier season until the first tournament of this one is approved. */
    league: { season: number | null; table: TableRow[]; scorers: Scorer[] };
    search?: SearchResults | null;
};

/**
 * Public home page: the league table, with the tournament that is being played above it
 * (on a phone just above the menu).
 */
export default function Home({
    season,
    live,
    upcoming,
    last,
    league,
    search: results,
}: Props) {
    const { teams: followed } = useMyTeams();
    const [search, setSearch] = useState('');
    const timer = useRef<number>(undefined);
    const searching = search.trim().length >= 2;

    usePoll(15_000, { only: ['live', 'upcoming', 'last'] });

    const changeSearch = (value: string) => {
        setSearch(value);
        window.clearTimeout(timer.current);

        if (value.trim().length >= 2) {
            timer.current = window.setTimeout(
                () =>
                    router.reload({
                        only: ['search'],
                        data: { trazi: value },
                        preserveUrl: true,
                    }),
                250,
            );
        }
    };

    const myTeams = followed
        .flatMap((team) => {
            const news = myNews(team.id, live, upcoming);

            return news ? [{ ...team, ...news }] : [];
        })
        .sort((a, b) => a.order - b.order);
    const mine = myTeams.length > 0;
    const playing = live.length > 0;
    // Always one tournament above the table: mine, or one with a match on the pitch.
    const shown =
        live.find(({ matches }) =>
            matches.some((match) => mine && playsIn(match, myTeams[0].id)),
        ) ??
        live.find(({ matches }) =>
            matches.some((match) => match.status === 'on_pitch'),
        ) ??
        live[0];
    const following = playing ? upcoming : upcoming.slice(1);

    return (
        <GuestPage
            section="home"
            single={!searching}
            view={searching ? 'search' : 'home'}
            title="Malonogometna C-Liga"
            subtitle={season === null ? undefined : `Sezona ${season}.`}
            aside={
                <Link
                    href={login()}
                    aria-label="Prijava za delegate"
                    className="flex size-11 items-center justify-center rounded-full outline-league focus-visible:outline-2 lg:hidden"
                >
                    <CircleUser aria-hidden className="size-6" />
                </Link>
            }
            search={{
                value: search,
                onChange: changeSearch,
                hint: 'Ekipa, igrač ili turnir',
            }}
        >
            {searching ? (
                <Results results={results ?? null} />
            ) : (
                <>
                    {/* Laptop: one row above the table. Phone: my team on top, the tournament above the menu. */}
                    <div
                        className={cn(
                            'contents shrink-0 gap-5 lg:grid',
                            mine && 'lg:grid-cols-[1fr_23rem]',
                        )}
                    >
                        <div className="order-last shrink-0 empty:hidden lg:order-none">
                            {shown ? (
                                <LiveBar
                                    {...shown}
                                    narrow={mine}
                                    more={live.length - 1}
                                />
                            ) : (
                                upcoming[0] && (
                                    <NextBar
                                        {...upcoming[0]}
                                        narrow={mine}
                                        last={last}
                                    />
                                )
                            )}
                        </div>
                        {mine && <MyTeamsCard teams={myTeams} />}
                    </div>
                    <div className="flex flex-col gap-5 lg:grid lg:grid-cols-[1fr_23rem] tall:min-h-0 lg:tall:grid-rows-[minmax(0,1fr)]">
                        <League season={season} league={league} />
                        <div className="hidden min-h-0 flex-col gap-5 lg:flex">
                            <Panel className="flex-1">
                                <Block
                                    title="Najbolji strijelci"
                                    more={{
                                        label: 'Svi',
                                        href: seasonUrl(
                                            scorersPage,
                                            season,
                                            league.season,
                                        ),
                                    }}
                                >
                                    {league.scorers.length > 0 ? (
                                        <ScorerRows scorers={league.scorers} />
                                    ) : (
                                        <NoData />
                                    )}
                                </Block>
                            </Panel>
                            {following.length > 0 && (
                                <Panel className="shrink-0">
                                    <Block
                                        title="Naredni turniri"
                                        more={{
                                            label: 'Svi',
                                            href: index.url(),
                                        }}
                                    >
                                        <ul>
                                            {following
                                                .slice(0, 2)
                                                .map((row) => (
                                                    <TournamentLink
                                                        key={row.tournament.id}
                                                        tournament={
                                                            row.tournament
                                                        }
                                                        note={registered(
                                                            row.teamIds.length,
                                                        )}
                                                    />
                                                ))}
                                        </ul>
                                    </Block>
                                </Panel>
                            )}
                        </div>
                    </div>
                </>
            )}
        </GuestPage>
    );
}

const registered = (teams: number): string | undefined =>
    teams === 0 ? undefined : count(teams, 'ekipa', 'ekipe', 'ekipa');

/** The page of the season that is shown here, which may be an earlier one. */
function seasonUrl(
    page: typeof tablePage | typeof scorersPage,
    current: number | null,
    shown: number | null,
): string {
    return shown === null || shown === current
        ? page.url()
        : page.url({ query: { sezona: shown } });
}

function NoData() {
    return (
        <p className="border-t border-rule px-4 py-5 text-dim">
            Pojavljuje se kad liga potvrdi prvi turnir.
        </p>
    );
}

/** The league table; on a phone the same panel also shows the scorers. */
function League({ season, league }: Pick<Props, 'season' | 'league'>) {
    const [view, setView] = useState<'table' | 'scorers'>('table');
    const earlier = league.season !== season ? ` ${league.season}.` : '';

    return (
        <Panel
            single
            head={
                <>
                    <div className="hidden items-center justify-between gap-3 px-4 pt-3.5 pb-1 lg:flex">
                        <h2 className="text-lg font-bold">
                            Tabela lige{earlier}
                        </h2>
                        <Link
                            href={seasonUrl(tablePage, season, league.season)}
                            className="-my-2 flex h-11 items-center text-[0.9375rem] font-semibold text-royal outline-royal hover:underline focus-visible:outline-2"
                        >
                            Cijela tabela
                        </Link>
                    </div>
                    <div className="p-3 pb-2 lg:hidden">
                        <div className="grid grid-cols-2 gap-1 rounded-xl bg-fog p-1">
                            {(
                                [
                                    ['table', 'Tabela'],
                                    ['scorers', 'Strijelci'],
                                ] as const
                            ).map(([key, label]) => (
                                <button
                                    key={key}
                                    type="button"
                                    aria-pressed={view === key}
                                    onClick={() => setView(key)}
                                    className={cn(
                                        'h-11 cursor-pointer rounded-lg font-bold outline-offset-2 outline-coal focus-visible:outline-2',
                                        view === key && 'bg-coal text-white',
                                    )}
                                >
                                    {label}
                                    {earlier}
                                </button>
                            ))}
                        </div>
                    </div>
                </>
            }
        >
            <div className={cn(view === 'scorers' && 'hidden lg:block')}>
                {league.table.length > 0 ? (
                    <LeagueTable rows={league.table} />
                ) : (
                    <NoData />
                )}
            </div>
            {view === 'scorers' && (
                <div className="lg:hidden">
                    {league.scorers.length > 0 ? (
                        <>
                            <ScorerRows scorers={league.scorers} />
                            <Link
                                href={seasonUrl(
                                    scorersPage,
                                    season,
                                    league.season,
                                )}
                                className="flex h-13 items-center justify-center border-t border-rule font-semibold text-royal -outline-offset-2 outline-royal focus-visible:outline-2"
                            >
                                Svi strijelci
                            </Link>
                        </>
                    ) : (
                        <NoData />
                    )}
                </div>
            )}
        </Panel>
    );
}

function myNews(
    teamId: number,
    live: TournamentWithMatches[],
    upcoming: UpcomingTournament[],
): { news: string; order: number; href: string } | null {
    for (const { tournament, matches } of live) {
        const found = teamNews(teamId, matches);

        if (found !== null) {
            return {
                news: found.text,
                order: found.order,
                href: show.url(tournament.id),
            };
        }
    }

    const next = upcoming.find((row) => row.teamIds.includes(teamId));

    return next
        ? {
              news: `Prijavljena za ${next.tournament.name}`,
              order: ORDER_REGISTERED,
              href: show.url(next.tournament.id),
          }
        : null;
}

function Results({ results }: { results: SearchResults | null }) {
    if (results === null) {
        return <Empty>Tražim…</Empty>;
    }

    const { tournaments, teams, players } = results;

    if (tournaments.length + teams.length + players.length === 0) {
        return <Empty>Nema ničega pod „{results.text}“.</Empty>;
    }

    return (
        <Panels>
            {teams.length > 0 && (
                <Panel>
                    <Block title="Ekipe">
                        <ul>
                            {teams.map((team) => (
                                <li
                                    key={team.id}
                                    className="flex min-h-14 items-center gap-3 border-t border-rule py-1.5 pr-1 pl-4"
                                >
                                    <Link
                                        href={showTeam(team.id)}
                                        className="flex min-h-11 min-w-0 flex-1 flex-col justify-center rounded-sm outline-coal hover:underline focus-visible:outline-2"
                                    >
                                        <span className="block leading-5 font-bold">
                                            {team.name}
                                        </span>
                                        <span className="block text-sm text-dim">
                                            {team.rank === null
                                                ? 'Još bez bodova'
                                                : `${team.rank}. mjesto, ${team.points} bod.`}
                                        </span>
                                    </Link>
                                    <StarButton
                                        team={{ id: team.id, name: team.name }}
                                    />
                                </li>
                            ))}
                        </ul>
                    </Block>
                </Panel>
            )}
            {players.length > 0 && (
                <Panel>
                    <Block title="Igrači">
                        <ul>
                            {players.map((player) => (
                                <li
                                    key={player.id}
                                    className="border-t border-rule"
                                >
                                    <Link
                                        href={showPlayer(player.id)}
                                        className="flex min-h-14 items-center gap-3 px-4 py-1.5 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
                                    >
                                        <span className="min-w-0 flex-1">
                                            <span className="block leading-5 font-bold">
                                                {player.name}
                                            </span>
                                            <span className="block text-sm text-dim">
                                                {player.team &&
                                                    `Zadnje igrao za ${player.team}`}
                                            </span>
                                        </span>
                                        <span className="text-sm font-semibold">
                                            {count(
                                                player.goals,
                                                'gol',
                                                'gola',
                                                'golova',
                                            )}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Block>
                </Panel>
            )}
            {tournaments.length > 0 && (
                <Panel>
                    <Block title="Turniri">
                        <ul>
                            {tournaments.map((tournament) => (
                                <TournamentLink
                                    key={tournament.id}
                                    tournament={tournament}
                                />
                            ))}
                        </ul>
                    </Block>
                </Panel>
            )}
        </Panels>
    );
}
