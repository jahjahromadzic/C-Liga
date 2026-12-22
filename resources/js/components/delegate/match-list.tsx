import { Link } from '@inertiajs/react';
import { ArrowDown, ArrowUp } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ScrollArea, Tabs } from '@/components/delegate/screen';
import { useSave } from '@/hooks/use-save';
import { cn } from '@/lib/utils';
import { move, show, start } from '@/routes/delegate/matches';
import type { MatchRow } from '@/types/delegate';

type Props = {
    tournamentId: number;
    matches: MatchRow[];
    selectedId: number | null;
    /** Shows "Počni" on the next match. */
    canStart: boolean;
    /** The delegate may change the order of matches that have not started. */
    canMove: boolean;
    /** On its own screen: one part at a time, only the list scrolls. */
    tabs?: boolean;
    /** One more link next to the tabs. */
    extraTab?: ReactNode;
};

/** Matches still to be played in order, then the finished ones, latest first. */
export function MatchList({
    tournamentId,
    matches,
    selectedId,
    canStart,
    canMove,
    tabs = false,
    extraTab,
}: Props) {
    const { busy, save } = useSave();
    const [moving, setMoving] = useState(false);
    const [chosenView, setChosenView] = useState<'toPlay' | 'finished' | null>(
        null,
    );
    const toPlay = matches.filter((match) => match.status !== 'finished');
    const finished = matches
        .filter((match) => match.status === 'finished')
        .reverse();

    const waiting = matches.filter(
        (match) => match.status === 'next' || match.status === 'upcoming',
    );
    const showMoving = canMove && waiting.length > 1;

    const moveButton = (match: MatchRow, direction: 'up' | 'down') => {
        const edge = direction === 'up' ? waiting[0] : waiting.at(-1);
        const Icon = direction === 'up' ? ArrowUp : ArrowDown;

        return (
            <button
                type="button"
                disabled={busy || match.id === edge?.id}
                aria-label={`${direction === 'up' ? 'Ranije' : 'Kasnije'}: ${match.home} – ${match.away}`}
                onClick={() =>
                    save(move({ tournament: tournamentId, match: match.id }), {
                        direction,
                    })
                }
                className="flex size-11 cursor-pointer items-center justify-center rounded-lg border border-navy outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:cursor-default disabled:border-line disabled:text-ink-soft/40"
            >
                <Icon className="size-5" />
            </button>
        );
    };

    const list = (rows: MatchRow[]) => (
        <ul className="mt-1 divide-y divide-line">
            {rows.map((match) => (
                <Row
                    key={match.id}
                    tournamentId={tournamentId}
                    match={match}
                    selected={match.id === selectedId}
                    canStart={canStart && !moving && match.status === 'next'}
                    moveButtons={
                        showMoving && moving && waiting.includes(match) ? (
                            <span className="flex shrink-0 gap-1.5">
                                {moveButton(match, 'up')}
                                {moveButton(match, 'down')}
                            </span>
                        ) : null
                    }
                />
            ))}
        </ul>
    );

    const moveSwitch = showMoving && (
        <button
            type="button"
            aria-pressed={moving}
            onClick={() => setMoving(!moving)}
            className="h-11 shrink-0 cursor-pointer rounded-lg px-2 font-semibold text-navy underline outline-none focus-visible:ring-2 focus-visible:ring-navy"
        >
            {moving ? 'Gotovo' : 'Promijeni redoslijed'}
        </button>
    );

    if (!tabs) {
        return (
            <div className="flex flex-col gap-6">
                {toPlay.length > 0 && (
                    <section>
                        <div className="flex min-h-11 items-center justify-between gap-3">
                            <h2 className="text-xl font-bold">Na redu</h2>
                            {moveSwitch}
                        </div>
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

    const view = chosenView ?? (toPlay.length > 0 ? 'toPlay' : 'finished');

    return (
        <>
            <Tabs
                label="Utakmice"
                tabs={[
                    { key: 'toPlay', label: `Na redu (${toPlay.length})` },
                    { key: 'finished', label: `Završene (${finished.length})` },
                ]}
                current={view}
                onChange={setChosenView}
            >
                {extraTab}
            </Tabs>
            {view === 'toPlay' && moveSwitch && (
                <div className="-mt-3 -mb-2 flex shrink-0 justify-end">
                    {moveSwitch}
                </div>
            )}
            <ScrollArea>
                {view === 'toPlay' ? list(toPlay) : list(finished)}
                {view === 'toPlay' && toPlay.length === 0 && (
                    <p className="text-ink-soft">Nema utakmica na redu.</p>
                )}
                {view === 'finished' && finished.length === 0 && (
                    <p className="text-ink-soft">
                        Još nijedna utakmica nije završena.
                    </p>
                )}
            </ScrollArea>
        </>
    );
}

function Row({
    tournamentId,
    match,
    selected,
    canStart,
    moveButtons,
}: {
    tournamentId: number;
    match: MatchRow;
    selected: boolean;
    canStart: boolean;
    moveButtons: ReactNode;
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
                className="flex min-w-0 flex-1 items-center gap-3 rounded-lg py-2.5 pr-3 pl-2 outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-navy"
            >
                <span className="w-6 shrink-0 text-center font-semibold text-ink-soft">
                    {match.number}
                </span>
                <span className="min-w-0 flex-1">
                    {line('home', 0)}
                    {line('away', 1)}
                    <span className="mt-0.5 flex items-center gap-2 text-sm text-ink-soft">
                        {match.label}
                        {match.forfeit && ', bez igre'}
                        {match.penalties && ', penali u zagradi'}
                        {match.status === 'on_pitch' && (
                            <span className="rounded-md bg-league px-2 font-bold text-ink">
                                Na terenu
                            </span>
                        )}
                        {match.status === 'next' && (
                            <span className="rounded-md bg-navy-soft/50 px-2 font-bold text-ink">
                                Slijedi
                            </span>
                        )}
                    </span>
                </span>
            </Link>
            {moveButtons}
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
