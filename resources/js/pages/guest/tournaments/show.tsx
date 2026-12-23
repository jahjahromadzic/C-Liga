import { usePoll, useRemember } from '@inertiajs/react';
import { useState } from 'react';
import {
    Block,
    Empty,
    MyTeamsCard,
    Panel,
    Panels,
    ScorerRows,
    StarButton,
    StatusTag,
    TeamName,
} from '@/components/guest/cards';
import { Draw } from '@/components/guest/draw';
import { MatchRow } from '@/components/guest/match-row';
import { GuestPage } from '@/components/guest/page';
import { useMyTeams } from '@/hooks/use-my-team';
import {
    matchesSearch,
    ORDER_REGISTERED,
    sections,
    teamNews,
} from '@/lib/guest';
import { cn } from '@/lib/utils';
import { index } from '@/routes/tournaments';
import type {
    Bye,
    GroupTable,
    InfoRow,
    PublicMatch,
    Scorer,
    TournamentSummary,
} from '@/types/guest';

type Team = { id: number; name: string; placement: number | null };

type Props = {
    tournament: TournamentSummary;
    matches: PublicMatch[];
    byes: Bye[];
    groups: GroupTable[];
    scorers: Scorer[];
    teams: Team[];
    awards: InfoRow[];
    info: InfoRow[];
};

type Tab = 'matches' | 'draw' | 'scorers' | 'info';

/** Public page of one tournament. While it is played, new results appear by themselves. */
export default function TournamentShow({
    tournament,
    matches,
    byes,
    groups,
    scorers,
    teams,
    awards,
    info,
}: Props) {
    const { teams: followed } = useMyTeams();
    const [search, setSearch] = useState('');
    const [tab, setTab] = useRemember<Tab>(
        matches.length > 0 ? 'matches' : 'info',
        `tournament-${tournament.id}`,
    );

    usePoll(
        15_000,
        { except: ['info'] },
        { autoStart: tournament.status !== 'finished' },
    );

    const mine = teams
        .filter((row) => followed.some((team) => team.id === row.id))
        .map((row) => ({
            ...row,
            ...(teamNews(row.id, matches) ?? {
                text: 'Prijavljena, čeka se žrijeb',
                order: ORDER_REGISTERED,
            }),
        }))
        .sort((a, b) => a.order - b.order)
        .map(({ id, name, text }) => ({ id, name, news: text }));
    const searching = search.trim() !== '';

    const tabs: [Tab, string][] = [
        ['matches', 'Utakmice'],
        ['draw', groups.length > 0 ? 'Grupe' : 'Parovi'],
        ['scorers', 'Strijelci'],
        ['info', 'O turniru'],
    ];

    return (
        <GuestPage
            section="tournaments"
            back={index.url()}
            view={searching ? 'search' : tab}
            title={tournament.name}
            subtitle={tournament.dates}
            aside={<StatusTag status={tournament.status} />}
            search={{
                value: search,
                onChange: setSearch,
                hint: 'Nađi ekipu ili strijelca',
            }}
            tabs={
                <div className="mt-1 grid grid-cols-4 lg:flex lg:gap-4">
                    {tabs.map(([key, label]) => {
                        const active = key === tab && !searching;

                        return (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={active}
                                onClick={() => {
                                    setSearch('');
                                    setTab(key);
                                }}
                                className={cn(
                                    'h-12 cursor-pointer border-b-4 px-1 text-[0.9375rem] font-semibold -outline-offset-2 outline-league focus-visible:outline-2 lg:px-3',
                                    active
                                        ? 'border-league'
                                        : 'border-transparent text-white/75 hover:text-white',
                                )}
                            >
                                {label}
                            </button>
                        );
                    })}
                </div>
            }
        >
            {searching ? (
                <Found
                    matches={matches.filter((match) =>
                        matchesSearch(search, match.home.name, match.away.name),
                    )}
                    teams={teams.filter((row) =>
                        matchesSearch(search, row.name),
                    )}
                    scorers={scorers.filter((row) =>
                        matchesSearch(search, row.name, row.team ?? ''),
                    )}
                />
            ) : (
                <>
                    {mine.length > 0 && tab !== 'info' && (
                        <MyTeamsCard teams={mine} />
                    )}

                    {tab === 'matches' &&
                        (matches.length === 0 ? (
                            <NotDrawn />
                        ) : (
                            <MatchSections matches={matches} />
                        ))}

                    {tab === 'draw' &&
                        (matches.length === 0 && byes.length === 0 ? (
                            <NotDrawn />
                        ) : (
                            <Draw
                                groups={groups}
                                matches={matches}
                                byes={byes}
                            />
                        ))}

                    {tab === 'scorers' &&
                        (scorers.length === 0 ? (
                            <Empty>
                                Strijelci će se pojaviti nakon prve završene
                                utakmice.
                            </Empty>
                        ) : (
                            <Panels>
                                <Panel>
                                    <Block title="Strijelci turnira">
                                        <ScorerRows scorers={scorers} />
                                    </Block>
                                </Panel>
                            </Panels>
                        ))}

                    {tab === 'info' && (
                        <Panels>
                            <Panel>
                                {awards.length > 0 && (
                                    <Info
                                        title="Najbolji na turniru"
                                        rows={awards}
                                    />
                                )}
                                <Info title="O turniru" rows={info} />
                            </Panel>
                            <Panel>
                                <Teams teams={teams} />
                            </Panel>
                        </Panels>
                    )}
                </>
            )}
        </GuestPage>
    );
}

function NotDrawn() {
    return <Empty>Parovi se izvlače na dan turnira, na terenu.</Empty>;
}

/** The current round on the left, the earlier ones on the right. */
function MatchSections({ matches }: { matches: PublicMatch[] }) {
    const [current, ...earlier] = sections(matches).map((section) => (
        <Block key={section.title} title={section.title}>
            <ul>
                {section.matches.map((match) => (
                    <MatchRow key={match.id} match={match} />
                ))}
            </ul>
        </Block>
    ));

    return (
        <Panels>
            <Panel>{current}</Panel>
            {earlier.length > 0 && <Panel>{earlier}</Panel>}
        </Panels>
    );
}

function Teams({ teams }: { teams: Team[] }) {
    if (teams.length === 0) {
        return (
            <p className="px-4 py-5 text-dim">Još nema prijavljenih ekipa.</p>
        );
    }

    return (
        <Block title={`Ekipe (${teams.length})`}>
            <p className="px-4 pb-3 text-sm text-dim">
                Zvjezdicom označi do tri ekipe, pa odmah vidiš kad igraju.
            </p>
            <ul>
                {teams.map((team) => (
                    <li
                        key={team.id}
                        className="flex min-h-12 items-center gap-3 border-t border-rule pr-1 pl-4"
                    >
                        {team.placement !== null && (
                            <span className="w-7 text-[0.9375rem] font-semibold text-dim tabular-nums">
                                {team.placement}.
                            </span>
                        )}
                        <span className="min-w-0 flex-1 font-bold">
                            <TeamName team={{ id: team.id, name: team.name }} />
                        </span>
                        <StarButton team={{ id: team.id, name: team.name }} />
                    </li>
                ))}
            </ul>
        </Block>
    );
}

function Info({ title, rows }: { title: string; rows: InfoRow[] }) {
    return (
        <Block title={title}>
            <dl>
                {rows.map((row) => (
                    <div
                        key={row.label}
                        className="flex justify-between gap-4 border-t border-rule px-4 py-3"
                    >
                        <dt className="text-dim">{row.label}</dt>
                        <dd className="text-right font-semibold">
                            {row.value}
                        </dd>
                    </div>
                ))}
            </dl>
        </Block>
    );
}

function Found({
    matches,
    teams,
    scorers,
}: {
    matches: PublicMatch[];
    teams: Team[];
    scorers: Scorer[];
}) {
    if (matches.length + teams.length + scorers.length === 0) {
        return (
            <Empty>Na ovom turniru nema ekipe ni strijelca s tim imenom.</Empty>
        );
    }

    return (
        <Panels>
            {matches.length > 0 && (
                <Panel>
                    {sections(matches).map((section) => (
                        <Block key={section.title} title={section.title}>
                            <ul>
                                {section.matches.map((match) => (
                                    <MatchRow key={match.id} match={match} />
                                ))}
                            </ul>
                        </Block>
                    ))}
                </Panel>
            )}
            {teams.length + scorers.length > 0 && (
                <Panel>
                    {scorers.length > 0 && (
                        <Block title="Strijelci">
                            <ScorerRows scorers={scorers} />
                        </Block>
                    )}
                    {teams.length > 0 && <Teams teams={teams} />}
                </Panel>
            )}
        </Panels>
    );
}
