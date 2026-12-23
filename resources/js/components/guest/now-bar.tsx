import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { count, isWaiting } from '@/lib/guest';
import { cn } from '@/lib/utils';
import { index, show } from '@/routes/tournaments';
import type {
    PublicMatch,
    TournamentWithMatches,
    UpcomingTournament,
} from '@/types/guest';

type Cell = { label: string; value: string };

/** The tournament that is being played (or the last one) in one line; on a phone only the first part. */
export function LiveBar({
    tournament,
    matches,
    narrow,
    more,
}: TournamentWithMatches & {
    narrow?: boolean;
    /** How many other tournaments are being played too. */
    more: number;
}) {
    const waiting = matches.filter(isWaiting);
    const onPitch = waiting.find((match) => match.status === 'on_pitch');
    const next = waiting.find((match) => match.status === 'next');
    const final = matches.find((match) => match.stage === 'final');
    const last = final?.score
        ? final
        : matches.findLast((match) => match.score !== null);

    const first: Cell = onPitch
        ? { label: `Na terenu, ${tournament.name}`, value: pair(onPitch) }
        : {
              label: tournament.name,
              value: final?.winner
                  ? `Pobjednik: ${final[final.winner].name}`
                  : next
                    ? `Slijedi ${pair(next)}`
                    : 'Čeka se naredni žrijeb',
          };

    const others: Cell[] = [];

    if (onPitch && next) {
        others.push({ label: 'Slijedi', value: pair(next) });
    }

    if (last) {
        others.push({
            label: last.stage === 'final' ? 'Finale' : 'Zadnji rezultat',
            value: pair(last),
        });
    }

    return (
        <Bar
            id={tournament.id}
            cells={[first, ...others]}
            narrow={narrow}
            more={more}
        />
    );
}

/** The next tournament, when nothing is being played. */
export function NextBar({
    tournament,
    teamIds,
    narrow,
    last,
}: UpcomingTournament & {
    narrow?: boolean;
    last: TournamentWithMatches | null;
}) {
    const final = last?.matches.find((match) => match.stage === 'final');

    const cells: Cell[] = [
        { label: 'Sljedeći turnir', value: tournament.name },
        { label: tournament.location, value: tournament.dates },
    ];

    if (last && final?.winner) {
        cells.push({
            label: `Zadnji turnir, ${last.tournament.name}`,
            value: `Pobjednik: ${final[final.winner].name}`,
        });
    } else if (teamIds.length > 0) {
        cells.push({
            label: 'Prijavljeno',
            value: count(teamIds.length, 'ekipa', 'ekipe', 'ekipa'),
        });
    }

    return <Bar id={tournament.id} cells={cells} narrow={narrow} />;
}

function pair(match: PublicMatch): string {
    const score = match.score ? ` ${match.score[0]}:${match.score[1]}` : '';
    const penalties = match.penalties
        ? ` (${match.penalties[0]}:${match.penalties[1]})`
        : '';

    return `${match.home.name} – ${match.away.name}${score}${penalties}`;
}

function Bar({
    id,
    cells,
    narrow = false,
    more = 0,
}: {
    id: number;
    cells: Cell[];
    /** Shares the row with "Moja ekipa": room for two parts. */
    narrow?: boolean;
    more?: number;
}) {
    return (
        <div className="flex h-full overflow-hidden rounded-2xl border-2 border-league bg-league-mist lg:border-0 lg:bg-white">
            <Link
                href={show(id)}
                className="flex min-w-0 flex-1 items-center rounded-2xl pr-3 -outline-offset-2 outline-coal focus-visible:outline-2"
            >
                {cells.slice(0, narrow ? 2 : 3).map((cell, i) => (
                    <span
                        key={cell.label}
                        className={cn(
                            'min-w-0 flex-1 px-4 py-2 lg:self-stretch lg:px-5 lg:py-3',
                            i === 0 ? 'bg-league-mist' : 'hidden lg:block',
                        )}
                    >
                        <span
                            className={cn(
                                'block truncate text-sm leading-5 font-semibold',
                                i === 0 ? 'text-leaf' : 'text-dim',
                            )}
                        >
                            {cell.label}
                        </span>
                        <span className="block leading-6 font-bold">
                            {cell.value}
                        </span>
                    </span>
                ))}
                {more === 0 && (
                    <ChevronRight
                        aria-hidden
                        className="size-5 shrink-0 text-dim lg:hidden"
                    />
                )}
                <span className="ml-3 hidden h-11 shrink-0 items-center rounded-full bg-league px-5 text-[0.9375rem] font-bold lg:flex">
                    Otvori turnir
                </span>
            </Link>
            {more > 0 && (
                <Link
                    href={index()}
                    aria-label={`Još ${count(more, 'turnir', 'turnira', 'turnira')} u toku`}
                    className="flex min-w-14 shrink-0 items-center justify-center border-l-2 border-league px-3 text-[0.9375rem] font-bold -outline-offset-2 outline-coal hover:underline focus-visible:outline-2 lg:border-l lg:border-rule lg:px-4"
                >
                    Još {more}
                </Link>
            )}
        </div>
    );
}
