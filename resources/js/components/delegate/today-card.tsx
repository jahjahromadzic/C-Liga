import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import { count } from '@/lib/guest';
import { cn } from '@/lib/utils';
import { index as charges } from '@/routes/delegate/charges';
import { show as draw } from '@/routes/delegate/draw';
import {
    index as matches,
    show as match,
    start,
} from '@/routes/delegate/matches';
import { show as submission } from '@/routes/delegate/submission';
import { index as teams, show as team } from '@/routes/delegate/teams';
import { show } from '@/routes/delegate/tournaments';
import type { CurrentTournament, TournamentDay } from '@/types/delegate';

type Props = {
    tournament: CurrentTournament;
    canEnterData?: boolean;
    /** On the first screen: a link to the whole tournament. */
    withLink?: boolean;
    /** Card under the numbers: other tournaments, or the details of this one. */
    children?: ReactNode;
};

/**
 * One tournament at a glance: the next step, how far it has come and the matches around the one
 * that is played now. Phone: one card under another. Laptop: two columns that end at the same
 * height, as high as their content; on a low window only the lists in them scroll.
 */
export function Today({
    tournament,
    canEnterData = true,
    withLink = false,
    children,
}: Props) {
    const { day } = tournament;
    const open = (className: string) => (
        <Link
            href={show(tournament.id)}
            className={cn(
                'h-12 items-center font-semibold text-royal -outline-offset-2 outline-royal hover:underline focus-visible:outline-2',
                className,
            )}
        >
            Otvori turnir
        </Link>
    );

    return (
        <>
            <div className="flex shrink-0 items-center justify-between gap-4 px-1.5 pt-1 lg:px-0 lg:pt-0">
                <div className="min-w-0">
                    <h2 className="text-[1.4375rem] leading-7 font-extrabold text-balance lg:text-[1.75rem] lg:leading-9">
                        {tournament.name}
                    </h2>
                    <p className="mt-0.5 text-[0.9375rem] leading-5 text-dim">
                        {tournament.location}, {tournament.dates}
                    </p>
                </div>
                <div className="flex shrink-0 items-center gap-4">
                    {withLink && open('hidden lg:flex')}
                    <span
                        className={cn(
                            'rounded-lg px-2.5 py-1 text-sm font-bold whitespace-nowrap',
                            tournament.status === 'in_progress'
                                ? 'bg-league'
                                : 'bg-stone',
                        )}
                    >
                        {tournament.statusLabel}
                    </span>
                </div>
            </div>

            <div className="flex shrink-0 flex-col gap-3 lg:grid lg:grid-cols-[minmax(0,2.1fr)_minmax(0,1fr)] lg:gap-4 lg:tall:min-h-0 lg:tall:shrink lg:tall:grid-rows-[minmax(0,1fr)]">
                <div className="contents lg:flex lg:flex-col lg:gap-4 lg:tall:min-h-0">
                    {canEnterData && (
                        <NextStep
                            tournamentId={tournament.id}
                            step={day.step}
                        />
                    )}
                    {day.matches > 0 ? (
                        <Schedule tournamentId={tournament.id} day={day} />
                    ) : (
                        <Entered tournamentId={tournament.id} day={day} />
                    )}
                </div>
                <div className="contents lg:flex lg:flex-col lg:gap-4 lg:tall:min-h-0">
                    <section
                        className={cn(
                            'order-2 shrink-0 overflow-hidden rounded-2xl bg-white lg:order-none',
                            !children && 'lg:grow',
                        )}
                    >
                        <Progress day={day} />
                        {day.entryFees !== null && day.entryFees.of > 0 && (
                            <RowLink href={charges(tournament.id)}>
                                Kotizacija: platilo {day.entryFees.paid} od{' '}
                                {day.entryFees.of}
                            </RowLink>
                        )}
                        {day.unpaid > 0 && (
                            <RowLink
                                href={charges(tournament.id)}
                                className="text-red-700"
                            >
                                {count(
                                    day.unpaid,
                                    'neplaćena kazna',
                                    'neplaćene kazne',
                                    'neplaćenih kazni',
                                )}
                            </RowLink>
                        )}
                        {withLink &&
                            open(
                                'flex justify-center border-t border-rule lg:hidden',
                            )}
                    </section>
                    {children}
                </div>
            </div>
        </>
    );
}

/** A white card with a title; on a laptop its list scrolls when the window is too low. */
export function Card({
    title,
    more,
    className,
    children,
}: {
    title: string;
    more?: { label: string; href: ComponentProps<typeof Link>['href'] };
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            className={cn(
                'shrink-0 overflow-hidden rounded-2xl bg-white lg:grow lg:tall:flex lg:tall:min-h-28 lg:tall:shrink lg:tall:flex-col',
                className,
            )}
        >
            <div className="flex shrink-0 items-center justify-between gap-3 px-4 pt-3 pb-2 lg:px-5">
                <h3 className="text-[1.0625rem] leading-6 font-bold">
                    {title}
                </h3>
                {more && (
                    <Link
                        href={more.href}
                        className="-my-2.5 flex h-11 items-center text-[0.9375rem] font-semibold whitespace-nowrap text-royal outline-royal hover:underline focus-visible:outline-2"
                    >
                        {more.label}
                    </Link>
                )}
            </div>
            <div className="scroll-slim [scrollbar-gutter:auto] lg:tall:min-h-0 lg:tall:overflow-y-auto">
                {children}
            </div>
        </section>
    );
}

function NextStep({
    tournamentId,
    step,
}: {
    tournamentId: number;
    step: TournamentDay['step'];
}) {
    const className =
        'flex h-13 w-full shrink-0 cursor-pointer items-center justify-center rounded-full bg-league px-7 text-lg font-extrabold outline-offset-2 outline-coal focus-visible:outline-2 lg:w-auto lg:min-w-60';
    const params = { tournament: tournamentId, match: step.matchId ?? 0 };

    return (
        <section className="order-1 flex shrink-0 flex-col gap-4 rounded-2xl bg-white p-4 pb-4.5 lg:order-none lg:flex-row lg:items-center lg:justify-between lg:gap-6 lg:px-5 lg:py-4.5">
            <div className="min-w-0">
                <p
                    className={cn(
                        'text-[0.9375rem] leading-5 text-dim',
                        step.pair && 'text-center lg:text-left',
                    )}
                >
                    {step.label}
                </p>
                {step.pair && (
                    <p className="mt-2 grid grid-cols-[minmax(0,1fr)_1rem_minmax(0,1fr)] items-center gap-1 text-center text-[1.375rem] leading-7 font-extrabold lg:hidden">
                        <span>{step.pair[0]}</span>
                        <span className="text-dim">–</span>
                        <span>{step.pair[1]}</span>
                    </p>
                )}
                <p
                    className={cn(
                        'mt-0.5 text-[1.375rem] leading-7 font-extrabold text-balance lg:text-[1.625rem] lg:leading-8',
                        step.pair && 'hidden lg:block',
                    )}
                >
                    {step.title}
                </p>
            </div>
            {step.kind === 'start' ? (
                <Link href={start(params)} as="button" className={className}>
                    {step.action}
                </Link>
            ) : (
                <Link
                    href={
                        {
                            teams: teams(tournamentId),
                            draw: draw(tournamentId),
                            match: match(params),
                            submission: submission(tournamentId),
                        }[step.kind]
                    }
                    className={className}
                >
                    {step.action}
                </Link>
            )}
        </section>
    );
}

function Progress({ day }: { day: TournamentDay }) {
    const teamCount = count(day.teams, 'ekipa', 'ekipe', 'ekipa');

    if (day.matches === 0) {
        return (
            <p className="flex justify-between gap-3 px-4 py-3.5 lg:px-5">
                <span className="font-bold">Prijavljeno</span>
                <span className="text-dim">{teamCount}</span>
            </p>
        );
    }

    return (
        <div className="px-4 pt-3.5 pb-4 lg:px-5">
            <p className="flex justify-between gap-3 text-[0.9375rem] leading-5">
                <span className="font-bold">
                    Odigrano {day.played} od {day.matches}
                </span>
                <span className="text-dim">{teamCount}</span>
            </p>
            <div
                aria-hidden
                className="mt-2 h-2 overflow-hidden rounded-full bg-rule"
            >
                <div
                    className="h-full bg-league"
                    style={{ width: `${(100 * day.played) / day.matches}%` }}
                />
            </div>
        </div>
    );
}

function Schedule({
    tournamentId,
    day,
}: {
    tournamentId: number;
    day: TournamentDay;
}) {
    const waiting = day.schedule.findIndex((row) => row.status !== 'finished');
    const now = waiting === -1 ? day.schedule.length : waiting;

    return (
        <Card
            title="Utakmice"
            more={{ label: 'Sve utakmice', href: matches(tournamentId) }}
            className="order-3 lg:order-none"
        >
            <ul>
                {day.schedule.map((row, index) => (
                    <li
                        key={row.id}
                        className={cn(
                            'border-t border-rule',
                            // On a phone only the nearest ones.
                            (index < now - (waiting === -1 ? 4 : 1) ||
                                index > now + 2) &&
                                'hidden lg:block',
                        )}
                    >
                        <Link
                            href={match({
                                tournament: tournamentId,
                                match: row.id,
                            })}
                            className={cn(
                                'grid min-h-12 grid-cols-[minmax(0,1fr)_4.75rem_minmax(0,1fr)] items-center gap-2 px-3 py-1.5 leading-5 font-semibold -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2',
                                index === now && 'bg-league-mist',
                            )}
                        >
                            <span className="text-right">{row.home}</span>
                            <Result row={row} />
                            <span>{row.away}</span>
                        </Link>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

function Result({ row }: { row: TournamentDay['schedule'][number] }) {
    if (row.status === 'on_pitch' || row.status === 'next') {
        return (
            <span className="justify-self-center rounded-lg bg-league px-2 py-0.5 text-[0.8125rem] font-bold whitespace-nowrap">
                {row.status === 'next' ? 'Slijedi' : 'Na terenu'}
            </span>
        );
    }

    return (
        <span className="text-center">
            {row.score ? (
                <span className="text-[1.0625rem] font-extrabold tabular-nums">
                    {row.score[0]} : {row.score[1]}
                </span>
            ) : (
                <span className="text-dim">–</span>
            )}
            {row.penalties && (
                <span className="block text-xs leading-4 font-normal text-dim">
                    penali {row.penalties[0]}:{row.penalties[1]}
                </span>
            )}
        </span>
    );
}

/** Before the draw: the teams entered so far. */
function Entered({
    tournamentId,
    day,
}: {
    tournamentId: number;
    day: TournamentDay;
}) {
    return (
        <Card
            title="Prijavljene ekipe"
            more={{ label: 'Uredi ekipe', href: teams(tournamentId) }}
            className="order-3 lg:order-none"
        >
            {day.entered.length === 0 ? (
                <p className="border-t border-rule px-4 py-4 text-dim lg:px-5">
                    Još nema upisanih ekipa.
                </p>
            ) : (
                <ul>
                    {day.entered.map((row) => (
                        <li key={row.id} className="border-t border-rule">
                            <Link
                                href={team({
                                    tournament: tournamentId,
                                    registration: row.id,
                                })}
                                className="flex min-h-12 items-center justify-between gap-4 px-4 py-1.5 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2 lg:px-5"
                            >
                                <span className="leading-5 font-semibold">
                                    {row.name}
                                </span>
                                <span className="shrink-0 text-sm text-dim">
                                    {row.players === 0
                                        ? 'Nema igrača'
                                        : count(
                                              row.players,
                                              'igrač',
                                              'igrača',
                                              'igrača',
                                          )}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

function RowLink({
    href,
    className,
    children,
}: {
    href: ComponentProps<typeof Link>['href'];
    className?: string;
    children: ReactNode;
}) {
    return (
        <Link
            href={href}
            className={cn(
                'flex min-h-12.5 items-center justify-between gap-3 border-t border-rule px-4 font-semibold -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2 lg:px-5',
                className,
            )}
        >
            <span>{children}</span>
            <ChevronRight aria-hidden className="size-5 shrink-0 text-dim" />
        </Link>
    );
}
