import type { DrawnRound } from '@/types/delegate';

/** Drawn knockout pairs, the latest round first. */
export function DrawnRounds({ rounds }: { rounds: DrawnRound[] }) {
    return (
        <div className="flex flex-col gap-6">
            {rounds.map((round) => (
                <section key={round.title}>
                    <h2 className="text-lg font-bold">{round.title}</h2>
                    <ul className="mt-1 divide-y divide-line">
                        {round.matches.map((match) => (
                            <li
                                key={match.home}
                                className="grid min-h-11 grid-cols-[1fr_1.5rem_1fr] items-center py-1 text-lg leading-6 font-semibold"
                            >
                                <span>{match.home}</span>
                                {match.away === null ? (
                                    <span className="col-span-2 text-right text-base font-normal text-ink-soft">
                                        prolazi bez igranja
                                    </span>
                                ) : (
                                    <>
                                        <span className="text-center text-ink-soft">
                                            –
                                        </span>
                                        <span className="text-right">
                                            {match.away}
                                        </span>
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}
