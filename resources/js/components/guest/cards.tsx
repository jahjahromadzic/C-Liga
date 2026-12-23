import { Link } from '@inertiajs/react';
import { ChevronRight, Star } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { useMyTeams } from '@/hooks/use-my-team';
import type { MyTeam } from '@/hooks/use-my-team';
import { cn } from '@/lib/utils';
import { show as showPlayer } from '@/routes/players';
import { show as showTeam } from '@/routes/teams';
import { show } from '@/routes/tournaments';
import type { Scorer, TournamentSummary } from '@/types/guest';

/**
 * Panels next to each other are equally high and each scrolls on its own, never the whole page.
 * On a phone they are one under another and the area between the title and the menu scrolls.
 */
export function Panels({ children }: { children: ReactNode }) {
    return (
        <div className="flex shrink-0 flex-col gap-3 lg:grid lg:min-h-0 lg:shrink lg:auto-cols-fr lg:grid-flow-col lg:gap-5 lg:tall:grid-rows-[minmax(0,1fr)]">
            {children}
        </div>
    );
}

/** A white panel. "single": the only one on the page, so its list scrolls on a phone too. */
export function Panel({
    single = false,
    head,
    className,
    children,
}: {
    single?: boolean;
    /** Stays above the list while it scrolls. */
    head?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            className={cn(
                'overflow-hidden rounded-2xl bg-white',
                single
                    ? 'tall:flex tall:min-h-0 tall:flex-col'
                    : 'lg:tall:flex lg:tall:min-h-0 lg:tall:flex-col',
                className,
            )}
        >
            {head}
            <div
                scroll-region=""
                className={cn(
                    'relative scroll-slim [scrollbar-gutter:auto]',
                    single
                        ? 'tall:min-h-0 tall:overflow-y-auto'
                        : 'lg:tall:min-h-0 lg:tall:overflow-y-auto',
                )}
            >
                {children}
            </div>
        </section>
    );
}

/** One part of a panel; its title stays visible while the list under it scrolls. */
export function Block({
    title,
    more,
    bar = false,
    children,
}: {
    title?: string;
    /** Link next to the title. */
    more?: { label: string; href: string };
    /** Black title, where parts of one list have to be told apart at a glance. */
    bar?: boolean;
    children: ReactNode;
}) {
    return (
        <div className={cn(!bar && 'border-t-8 border-fog first:border-t-0')}>
            {title && (
                <div
                    className={cn(
                        'sticky top-0 z-1 flex items-center justify-between gap-3 px-4',
                        bar
                            ? 'bg-coal py-3 text-white'
                            : 'bg-white pt-3.5 pb-2',
                    )}
                >
                    <h2 className="text-[1.0625rem] font-bold">{title}</h2>
                    {more && (
                        <Link
                            href={more.href}
                            className="-my-2 flex h-11 items-center text-[0.9375rem] font-semibold whitespace-nowrap text-royal outline-royal hover:underline focus-visible:outline-2"
                        >
                            {more.label}
                        </Link>
                    )}
                </div>
            )}
            {children}
        </div>
    );
}

/** A sentence instead of an empty list. */
export function Empty({ children }: { children: ReactNode }) {
    return (
        <p className="shrink-0 rounded-2xl bg-white px-4 py-5 text-dim">
            {children}
        </p>
    );
}

/** Name of a team that opens its page. */
export function TeamName({ team }: { team: MyTeam }) {
    return (
        <Link
            href={showTeam(team.id)}
            className="-my-2 inline-block rounded-sm py-2 outline-offset-2 outline-coal hover:underline focus-visible:outline-2"
        >
            {team.name}
        </Link>
    );
}

/** The star that marks "Moja ekipa". "dark": in the black header. */
export function StarButton({
    team,
    dark = false,
}: {
    team: MyTeam;
    dark?: boolean;
}) {
    const { teams, toggle } = useMyTeams();
    const active = teams.some((row) => row.id === team.id);

    return (
        <button
            type="button"
            aria-pressed={active}
            aria-label={`Prati ekipu ${team.name}`}
            onClick={() => toggle(team)}
            className={cn(
                'flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-xl focus-visible:outline-2',
                dark ? 'outline-league' : 'outline-coal',
            )}
        >
            <Star
                aria-hidden
                className={cn(
                    'size-[1.375rem]',
                    active
                        ? dark
                            ? 'fill-league text-league'
                            : 'fill-league text-leaf'
                        : dark
                          ? 'text-white'
                          : 'text-dim',
                )}
            />
        </button>
    );
}

type FollowedTeam = { id: number; name: string; news: string; href?: string };

/** The followed team that plays first; the others open under it, so the page keeps its layout. */
export function MyTeamsCard({ teams }: { teams: FollowedTeam[] }) {
    const [open, setOpen] = useState(false);
    const [first, ...others] = teams;

    return (
        <div className="relative shrink-0">
            <div className="flex h-full overflow-hidden rounded-2xl border-2 border-league bg-white">
                <TeamLine
                    team={first}
                    label="Moja ekipa: "
                    arrow={others.length === 0}
                />
                {others.length > 0 && (
                    <button
                        type="button"
                        aria-expanded={open}
                        aria-label={`Još ${others.length} od mojih ekipa`}
                        onClick={() => setOpen(!open)}
                        className="flex min-w-14 shrink-0 cursor-pointer items-center justify-center border-l-2 border-league px-3 text-[0.9375rem] font-bold -outline-offset-2 outline-coal focus-visible:outline-2"
                    >
                        Još {others.length}
                    </button>
                )}
            </div>
            {open && others.length > 0 && (
                <>
                    <button
                        type="button"
                        tabIndex={-1}
                        aria-hidden
                        onClick={() => setOpen(false)}
                        className="fixed inset-0 z-10"
                    />
                    <ul className="absolute inset-x-0 top-full z-20 mt-1.5 divide-y divide-rule overflow-hidden rounded-2xl border-2 border-league bg-white shadow-lg">
                        {others.map((team) => (
                            <li key={team.id} className="flex">
                                <TeamLine team={team} />
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </div>
    );
}

function TeamLine({
    team,
    label = '',
    arrow = true,
}: {
    team: FollowedTeam;
    label?: string;
    arrow?: boolean;
}) {
    const className = 'flex min-w-0 flex-1 items-center gap-3 px-3.5 py-2.5';
    const content = (
        <>
            <Star
                aria-hidden
                className="size-[1.375rem] shrink-0 fill-league text-leaf"
            />
            <span className="min-w-0 flex-1">
                <span className="block text-sm text-dim">
                    {label}
                    {team.name}
                </span>
                <span className="block text-[1.0625rem] leading-6 font-bold">
                    {team.news}
                </span>
            </span>
        </>
    );

    return team.href ? (
        <Link
            href={team.href}
            className={cn(
                className,
                '-outline-offset-2 outline-coal focus-visible:outline-2',
            )}
        >
            {content}
            {arrow && (
                <ChevronRight
                    aria-hidden
                    className="size-5 shrink-0 text-dim"
                />
            )}
        </Link>
    ) : (
        <div className={className}>{content}</div>
    );
}

export function StatusTag({ status }: { status: TournamentSummary['status'] }) {
    return (
        <span
            className={cn(
                'rounded-lg px-2.5 py-1 text-sm font-bold whitespace-nowrap',
                status === 'live'
                    ? 'bg-league text-coal'
                    : 'bg-white/15 text-white',
            )}
        >
            {status === 'live'
                ? 'U toku'
                : status === 'planned'
                  ? 'Uskoro'
                  : 'Završen'}
        </span>
    );
}

/** One tournament in a list. */
export function TournamentLink({
    tournament,
    note,
}: {
    tournament: TournamentSummary;
    note?: string;
}) {
    return (
        <li className="border-t border-rule">
            <Link
                href={show(tournament.id)}
                className="flex min-h-16 items-center gap-2.5 px-4 py-2 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
            >
                <span className="min-w-0 flex-1">
                    <span className="block leading-6 font-bold">
                        {tournament.name}
                    </span>
                    <span className="block text-sm leading-5 text-dim">
                        {tournament.dates}
                        {note && ` (${note})`}
                    </span>
                </span>
                <ChevronRight aria-hidden className="size-5 text-dim" />
            </Link>
        </li>
    );
}

export function ScorerRows({ scorers }: { scorers: Scorer[] }) {
    return (
        <ol>
            {scorers.map((scorer) => (
                <li key={scorer.id} className="border-t border-rule">
                    <Link
                        href={showPlayer(scorer.id)}
                        className="flex min-h-12 items-center gap-3 px-4 py-1.5 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
                    >
                        <span className="w-7 text-[0.9375rem] font-semibold text-dim tabular-nums">
                            {scorer.rank}
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block leading-5 font-bold">
                                {scorer.name}
                            </span>
                            {scorer.team && (
                                <span className="block text-sm leading-5 text-dim">
                                    {scorer.team}
                                </span>
                            )}
                        </span>
                        <span className="text-lg font-extrabold tabular-nums">
                            {scorer.goals}
                        </span>
                    </Link>
                </li>
            ))}
        </ol>
    );
}

/** Place in a table; green: goes through. */
export function Place({ place, green }: { place: number; green: boolean }) {
    return (
        <span
            className={cn(
                'flex h-6.5 w-fit min-w-6.5 items-center justify-center rounded-lg px-1 text-sm font-bold tabular-nums',
                green && 'bg-league',
            )}
        >
            {place}
        </span>
    );
}
