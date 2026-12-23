import {
    Block,
    Panel,
    Panels,
    Place,
    TeamName,
} from '@/components/guest/cards';
import { cn } from '@/lib/utils';
import type { Bye, GroupTable, PublicMatch } from '@/types/guest';

/**
 * Drawn knockout pairs, the latest round first, and the tables of the groups. Two panels:
 * pairs and groups, or the latest round and the earlier ones, or one half of the groups in each.
 */
export function Draw({
    groups,
    matches,
    byes,
}: {
    groups: GroupTable[];
    matches: PublicMatch[];
    byes: Bye[];
}) {
    const knockout = matches.filter((match) => match.stage !== 'group');
    const rounds = [...new Set(knockout.map((match) => match.label))]
        .reverse()
        .map((round) => (
            <Round
                key={round}
                title={round}
                matches={knockout.filter((match) => match.label === round)}
                byes={byes.filter((bye) => bye.label === round)}
            />
        ));
    const tables = groups.map((group) => (
        <Group key={group.name} group={group} />
    ));
    const half = Math.ceil(tables.length / 2);

    const panels =
        rounds.length > 0 && tables.length > 0
            ? [rounds, tables]
            : rounds.length > 0
              ? [rounds.slice(0, 1), rounds.slice(1)]
              : [tables.slice(0, half), tables.slice(half)];

    return (
        <Panels>
            {panels[0].length > 0 && <Panel>{panels[0]}</Panel>}
            {panels[1].length > 0 && <Panel>{panels[1]}</Panel>}
        </Panels>
    );
}

function Round({
    title,
    matches,
    byes,
}: {
    title: string;
    matches: PublicMatch[];
    byes: Bye[];
}) {
    return (
        <Block title={title}>
            <ul>
                {matches.map((match) => (
                    <Pair key={match.id} match={match} />
                ))}
                {byes.map((bye) => (
                    <li
                        key={bye.name}
                        className="border-t border-rule px-4 py-3"
                    >
                        <span className="font-bold">{bye.name}</span>{' '}
                        <span className="text-dim">prolazi bez igranja</span>
                    </li>
                ))}
            </ul>
        </Block>
    );
}

function Pair({ match }: { match: PublicMatch }) {
    return (
        <li className="grid min-h-14 grid-cols-[1fr_auto_1fr] items-center gap-2.5 border-t border-rule px-4 py-2 leading-5">
            <span className={cn('text-right', name(match, 'home'))}>
                {match.home.name}
            </span>
            <span className="text-center">
                {match.score ? (
                    <span className="block rounded-lg bg-coal px-2.5 py-1 font-extrabold text-white tabular-nums">
                        {match.score[0]}:{match.score[1]}
                    </span>
                ) : (
                    <span className="block px-2.5 text-dim">–</span>
                )}
                {match.penalties && (
                    <span className="mt-0.5 block text-xs text-dim">
                        pen. {match.penalties[0]}:{match.penalties[1]}
                    </span>
                )}
            </span>
            <span className={name(match, 'away')}>{match.away.name}</span>
        </li>
    );
}

const name = (match: PublicMatch, side: 'home' | 'away') =>
    match.winner !== null && match.winner !== side ? 'text-dim' : 'font-bold';

function Group({ group }: { group: GroupTable }) {
    return (
        <Block title={`Grupa ${group.name}`}>
            <table className="w-full">
                <thead>
                    <tr className="text-[0.8125rem] text-dim">
                        <th className="w-13 pb-1">
                            <span className="sr-only">Mjesto</span>
                        </th>
                        <th className="pb-1 text-left font-semibold">Ekipa</th>
                        <Head short="Ut" long="Utakmica" />
                        <Head short="P" long="Pobjeda" wide />
                        <Head short="N" long="Neriješeno" wide />
                        <Head short="I" long="Izgubljeno" wide />
                        <Head short="Gol" long="Golovi" />
                        <Head short="Bod" long="Bodovi" last />
                    </tr>
                </thead>
                <tbody>
                    {group.rows.map((row, i) => (
                        <tr
                            key={row.teamId}
                            className="h-12 border-t border-rule text-center tabular-nums"
                        >
                            <td className="pl-3.5">
                                <Place
                                    place={i + 1}
                                    green={i < group.advance}
                                />
                            </td>
                            <th
                                scope="row"
                                className="py-1.5 text-left leading-5 font-bold"
                            >
                                <TeamName
                                    team={{ id: row.teamId, name: row.name }}
                                />
                                {row.annulled && (
                                    <span className="block text-sm font-normal text-dim">
                                        Utakmice poništene
                                    </span>
                                )}
                            </th>
                            <td className="text-dim">{row.played}</td>
                            <td className="hidden text-dim sm:table-cell">
                                {row.won}
                            </td>
                            <td className="hidden text-dim sm:table-cell">
                                {row.drawn}
                            </td>
                            <td className="hidden text-dim sm:table-cell">
                                {row.lost}
                            </td>
                            <td className="text-dim">{row.goals}</td>
                            <td className="pr-3 text-lg font-extrabold">
                                {row.points}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
            <p className="border-t border-rule px-4 py-3 text-sm text-dim">
                {group.advance === 1
                    ? 'Dalje prolazi prva ekipa.'
                    : 'Dalje prolaze prva i druga ekipa.'}
            </p>
        </Block>
    );
}

function Head({
    short,
    long,
    wide,
    last,
}: {
    short: string;
    long: string;
    /** Only where there is room for it. */
    wide?: boolean;
    last?: boolean;
}) {
    return (
        <th
            className={cn(
                'w-11 pb-1 font-semibold',
                wide && 'hidden sm:table-cell',
                last && 'w-14 pr-3',
            )}
        >
            <abbr title={long} className="no-underline">
                {short}
            </abbr>
        </th>
    );
}
