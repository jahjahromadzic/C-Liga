import { cn } from '@/lib/utils';

type Props = {
    home: string;
    away: string;
    score: [number, number];
    penalties?: [number, number] | null;
    /** Smaller, to leave room for the players. */
    compact?: boolean;
};

/** The big scoreboard (semafor). */
export function Scoreboard({ home, away, score, penalties, compact }: Props) {
    const sides = [
        { key: 'home', name: home, goals: score[0] },
        { key: 'away', name: away, goals: score[1] },
    ];

    return (
        <div>
            <div
                className={cn(
                    'grid grid-cols-2',
                    compact ? 'gap-5 lg:gap-8' : 'gap-3',
                )}
                aria-live="polite"
            >
                {sides.map((side) => (
                    <div
                        key={side.key}
                        className={cn(
                            'min-w-0 rounded-lg bg-navy-deep text-center text-white',
                            compact
                                ? 'flex flex-col justify-between px-3 pt-2.5 pb-1 lg:flex-row lg:items-center lg:px-6 lg:py-1.5 lg:text-left'
                                : 'px-2 py-3',
                        )}
                    >
                        <div
                            className={cn(
                                'font-bold',
                                compact
                                    ? 'line-clamp-2 leading-5 lg:text-xl lg:leading-6'
                                    : 'truncate text-xl',
                            )}
                        >
                            {side.name}
                        </div>
                        <div
                            className={cn(
                                'font-score font-bold text-league-light tabular-nums',
                                compact
                                    ? 'text-7xl leading-18'
                                    : 'text-[7rem] leading-28',
                            )}
                        >
                            {side.goals}
                        </div>
                    </div>
                ))}
            </div>
            {penalties && (
                <p className="mt-2 text-center font-semibold text-white lg:text-ink">
                    Penali {penalties[0]} : {penalties[1]}
                </p>
            )}
        </div>
    );
}
