import { ChevronDown } from 'lucide-react';
import { useState } from 'react';
import { TeamName } from '@/components/guest/cards';
import { cn } from '@/lib/utils';
import type { MatchSide, PublicMatch } from '@/types/guest';

const STATUS = {
    finished: 'Završeno',
    on_pitch: 'Na terenu',
    next: 'Slijedi',
    upcoming: 'Na rasporedu',
    cancelled: 'Otkazano',
} as const;

/** One match; a finished one opens to show who scored. */
export function MatchRow({
    match,
    /** Shown instead of "Završeno", e.g. "Finale". */
    label,
}: {
    match: PublicMatch;
    label?: string;
}) {
    const [open, setOpen] = useState(false);
    const hasGoals = match.home.goals.length + match.away.goals.length > 0;
    const live = match.status === 'on_pitch';

    const note = match.penalties
        ? `Penali ${match.penalties[0]}:${match.penalties[1]}`
        : match.forfeit
          ? 'Par-forfe'
          : STATUS[match.status];

    const content = (
        <>
            <span
                className={cn(
                    'w-[4.875rem] shrink-0 text-left text-[0.8125rem] leading-[1.125rem] font-semibold',
                    live ? 'text-leaf' : 'text-dim',
                )}
            >
                {label ?? note}
                {label && match.penalties && (
                    <span className="block font-normal">{note}</span>
                )}
                {!label && match.stage === 'group' && (
                    <span className="block font-normal">{match.label}</span>
                )}
            </span>
            <span className="flex min-w-0 flex-1 flex-col gap-0.5 text-left leading-[1.375rem]">
                <Line match={match} side="home" />
                <Line match={match} side="away" />
            </span>
            {hasGoals && (
                <ChevronDown
                    aria-hidden
                    className={cn(
                        'size-4 shrink-0 text-dim transition-transform',
                        open && 'rotate-180',
                    )}
                />
            )}
        </>
    );

    const row = 'flex min-h-16 w-full items-center gap-2.5 px-4 py-2';

    return (
        <li className={cn('border-t border-rule', live && 'bg-league-mist')}>
            {hasGoals ? (
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen(!open)}
                    className={cn(
                        row,
                        'cursor-pointer -outline-offset-2 outline-coal focus-visible:outline-2',
                    )}
                >
                    {content}
                </button>
            ) : (
                <div className={row}>{content}</div>
            )}
            {open && hasGoals && (
                <div className="grid grid-cols-2 gap-4 px-4 pb-3 text-sm leading-5">
                    <Goals side={match.home} />
                    <Goals side={match.away} />
                </div>
            )}
        </li>
    );
}

function Line({ match, side }: { match: PublicMatch; side: 'home' | 'away' }) {
    const lost = match.winner !== null && match.winner !== side;

    return (
        <span
            className={cn(
                'flex justify-between gap-2',
                lost ? 'text-dim' : 'font-bold',
            )}
        >
            <span className="min-w-0">{match[side].name}</span>
            {match.score && (
                <span className="tabular-nums">
                    {match.score[side === 'home' ? 0 : 1]}
                </span>
            )}
        </span>
    );
}

function Goals({ side: { teamId, name, goals } }: { side: MatchSide }) {
    return (
        <div>
            <p className="font-semibold">
                <TeamName team={{ id: teamId, name }} />
            </p>
            {goals.length === 0 ? (
                <p className="text-dim">Bez golova</p>
            ) : (
                <ul className="text-dim">
                    {goals.map((goal) => (
                        <li key={goal}>{goal}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}
