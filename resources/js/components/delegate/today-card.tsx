import { Link } from '@inertiajs/react';
import { index as charges } from '@/routes/delegate/charges';
import { show as draw } from '@/routes/delegate/draw';
import { show as match, start } from '@/routes/delegate/matches';
import { show as submission } from '@/routes/delegate/submission';
import { index as teams } from '@/routes/delegate/teams';
import { show } from '@/routes/delegate/tournaments';
import type { CurrentTournament, TournamentDay } from '@/types/delegate';

type Props = {
    tournament: CurrentTournament;
    canEnterData?: boolean;
    /** On the first screen: a link to the whole tournament. */
    withLink?: boolean;
};

/** A tournament at a glance: what the delegate does next, and how far it has come. */
export function TodayCard({
    tournament,
    canEnterData = true,
    withLink = false,
}: Props) {
    const { day } = tournament;

    return (
        <section className="flex shrink-0 flex-col overflow-hidden rounded-2xl bg-white lg:grow">
            <div className="flex items-start justify-between gap-3 px-4 pt-4 pb-3.5">
                <div className="min-w-0">
                    <h2 className="text-[1.375rem] leading-7 font-extrabold text-balance lg:text-[1.75rem] lg:leading-9">
                        {tournament.name}
                    </h2>
                    <p className="mt-0.5 text-[0.9375rem] leading-5 text-dim">
                        {tournament.location}, {tournament.dates}
                    </p>
                </div>
                <span
                    className={
                        tournament.status === 'in_progress'
                            ? 'rounded-lg bg-league px-2.5 py-1 text-sm font-bold whitespace-nowrap'
                            : 'rounded-lg bg-fog px-2.5 py-1 text-sm font-bold whitespace-nowrap'
                    }
                >
                    {tournament.statusLabel}
                </span>
            </div>
            {canEnterData && (
                <NextStep tournamentId={tournament.id} step={day.step} />
            )}
            <dl className="grid auto-cols-fr grid-flow-col border-t border-rule text-center">
                <Count value={day.teams} label="ekipa" />
                {day.matches > 0 && (
                    <>
                        <Count
                            value={`${day.played} / ${day.matches}`}
                            label="odigrano"
                        />
                        <Count
                            value={day.unpaid}
                            label="neplaćeno"
                            href={charges(tournament.id).url}
                            alert={day.unpaid > 0}
                        />
                    </>
                )}
            </dl>
            {withLink && (
                <Link
                    href={show(tournament.id)}
                    className="flex h-12.5 shrink-0 items-center justify-center border-t border-rule font-bold text-royal -outline-offset-2 outline-royal hover:underline focus-visible:outline-2"
                >
                    Otvori turnir
                </Link>
            )}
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
        'flex h-13.5 w-full cursor-pointer items-center justify-center rounded-full bg-league px-7 text-lg font-extrabold outline-offset-2 outline-coal focus-visible:outline-2 lg:w-auto lg:min-w-70';
    const params = { tournament: tournamentId, match: step.matchId ?? 0 };

    return (
        <div className="flex flex-col items-start justify-center bg-league-mist p-4 lg:grow lg:p-7">
            <p className="text-[0.9375rem] leading-5 font-semibold text-leaf">
                {step.label}
            </p>
            <p className="mt-0.5 mb-3.5 text-2xl leading-8 font-extrabold text-balance lg:mb-5 lg:text-[2rem] lg:leading-10">
                {step.title}
            </p>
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
        </div>
    );
}

function Count({
    value,
    label,
    alert = false,
    href,
}: {
    value: number | string;
    label: string;
    alert?: boolean;
    href?: string;
}) {
    return (
        <div className="relative flex flex-col-reverse justify-end px-1 py-3">
            <dt className="text-sm leading-5 text-dim">
                {href ? (
                    <Link
                        href={href}
                        className="underline outline-none after:absolute after:inset-0 focus-visible:after:rounded-xl focus-visible:after:ring-2 focus-visible:after:ring-coal"
                    >
                        {label}
                    </Link>
                ) : (
                    label
                )}
            </dt>
            <dd
                className={
                    alert
                        ? 'text-2xl leading-8 font-extrabold text-red-700'
                        : 'text-2xl leading-8 font-extrabold'
                }
            >
                {value}
            </dd>
        </div>
    );
}
