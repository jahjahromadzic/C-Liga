import type { MatchRow } from '@/types/delegate';

type Props = {
    id: string;
    match: MatchRow;
    value: [string, string];
    onChange: (value: [string, string]) => void;
    onBlur?: () => void;
};

/** One number for each team, next to each other: penalties, fouls. */
export function NumberPair({ id, match, value, onChange, onBlur }: Props) {
    return (
        <div className="grid grid-cols-2 gap-3">
            {[match.home, match.away].map((team, side) => (
                <div key={side} className="min-w-0">
                    <label
                        htmlFor={`${id}-${side}`}
                        className="block truncate font-semibold"
                    >
                        {team}
                    </label>
                    <input
                        id={`${id}-${side}`}
                        value={value[side]}
                        onChange={(event) => {
                            const digits = event.target.value.replace(
                                /\D/g,
                                '',
                            );
                            onChange(
                                side === 0
                                    ? [digits, value[1]]
                                    : [value[0], digits],
                            );
                        }}
                        onBlur={onBlur}
                        inputMode="numeric"
                        maxLength={2}
                        autoComplete="off"
                        className="mt-1 h-13 w-full rounded-xl border border-dim/60 bg-white text-center text-2xl font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                    />
                </div>
            ))}
        </div>
    );
}

export type Fouls = [number | null, number | null];

export const toText = (fouls: Fouls): [string, string] => [
    fouls[0]?.toString() ?? '',
    fouls[1]?.toString() ?? '',
];

export const toFouls = ([home, away]: [string, string]): Fouls => [
    home === '' ? null : Number(home),
    away === '' ? null : Number(away),
];
