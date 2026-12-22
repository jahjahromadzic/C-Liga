type Props = {
    home: string;
    away: string;
    score: [number, number];
    penalties?: [number, number] | null;
};

/** The big scoreboard (semafor). */
export function Scoreboard({ home, away, score, penalties }: Props) {
    const sides = [
        { key: 'home', name: home, goals: score[0] },
        { key: 'away', name: away, goals: score[1] },
    ];

    return (
        <div>
            <div className="grid grid-cols-2 gap-3" aria-live="polite">
                {sides.map((side) => (
                    <div
                        key={side.key}
                        className="min-w-0 rounded-lg bg-navy-deep px-2 py-3 text-center text-white"
                    >
                        <div className="truncate text-xl font-bold">
                            {side.name}
                        </div>
                        <div className="font-score text-[7rem] leading-28 font-bold text-league-light tabular-nums">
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
