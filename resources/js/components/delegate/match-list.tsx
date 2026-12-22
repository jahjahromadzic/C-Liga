import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { show, start } from '@/routes/delegate/matches';
import type { MatchRow } from '@/types/delegate';

type Props = {
    tournamentId: number;
    matches: MatchRow[];
    selectedId: number | null;
    /** Shows "Počni" on the next match. */
    canStart: boolean;
};

/** Matches still to be played in order, then the finished ones, latest first. */
export function MatchList({
    tournamentId,
    matches,
    selectedId,
    canStart,
}: Props) {
    const toPlay = matches.filter((match) => match.status !== 'finished');
    const finished = matches
        .filter((match) => match.status === 'finished')
        .reverse();

    const list = (rows: MatchRow[]) => (
        <ul className="divide-y divide-line">
            {rows.map((match) => (
                <Row
                    key={match.id}
                    tournamentId={tournamentId}
                    match={match}
                    selected={match.id === selectedId}
                    canStart={canStart && match.status === 'next'}
                />
            ))}
        </ul>
    );

    return (
        <div className="flex flex-col gap-6">
            {toPlay.length > 0 && (
                <section>
                    <h2 className="text-xl font-bold">Na redu</h2>
                    {list(toPlay)}
                </section>
            )}
            {finished.length > 0 && (
                <section>
                    <h2 className="text-xl font-bold">Završene</h2>
                    {list(finished)}
                </section>
            )}
        </div>
    );
}

function Row({
    tournamentId,
    match,
    selected,
    canStart,
}: {
    tournamentId: number;
    match: MatchRow;
    selected: boolean;
    canStart: boolean;
}) {
    const params = { tournament: tournamentId, match: match.id };

    const line = (side: 'home' | 'away', index: 0 | 1) => (
        <span className="flex items-baseline gap-3">
            <span
                className={cn(
                    'min-w-0 flex-1 truncate text-lg leading-6',
                    match.winner === side || match.winner === null
                        ? 'font-bold'
                        : 'font-medium text-ink-soft',
                )}
            >
                {match[side]}
            </span>
            {match.penalties && (
                <span className="text-sm text-ink-soft">
                    ({match.penalties[index]})
                </span>
            )}
            {match.score && (
                <span className="w-6 text-right text-lg leading-6 font-bold">
                    {match.score[index]}
                </span>
            )}
        </span>
    );

    return (
        <li
            className={cn(
                'flex items-center gap-3',
                selected && 'rounded-lg bg-league-mist',
            )}
        >
            <Link
                href={show(params)}
                aria-current={selected ? 'true' : undefined}
                className="flex min-w-0 flex-1 items-center gap-3 rounded-lg px-2 py-2.5 outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-navy"
            >
                <span className="w-6 shrink-0 text-center font-semibold text-ink-soft">
                    {match.number}
                </span>
                <span className="min-w-0 flex-1">
                    {line('home', 0)}
                    {line('away', 1)}
                    <span className="text-sm text-ink-soft">
                        {match.label}
                        {match.forfeit && ', bez igre'}
                        {match.penalties && ', penali u zagradi'}
                    </span>
                </span>
                {match.status === 'on_pitch' && (
                    <span className="shrink-0 rounded-md bg-league px-2 py-1 text-sm font-bold">
                        Na terenu
                    </span>
                )}
                {match.status === 'next' && !canStart && (
                    <span className="shrink-0 text-sm font-semibold">
                        Slijedi
                    </span>
                )}
            </Link>
            {canStart && (
                <Link
                    href={start(params)}
                    as="button"
                    className="mr-2 h-11 shrink-0 cursor-pointer rounded-lg bg-navy px-5 font-semibold text-white outline-none focus-visible:ring-2 focus-visible:ring-league"
                >
                    Počni
                </Link>
            )}
        </li>
    );
}
