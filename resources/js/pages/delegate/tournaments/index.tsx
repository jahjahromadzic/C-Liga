import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Screen } from '@/components/delegate/screen';
import { Card, Today } from '@/components/delegate/today-card';
import { LaptopMenu, PhoneMenu } from '@/components/guest/menu';
import { useIsDelegate } from '@/hooks/use-is-delegate';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import { show } from '@/routes/delegate/tournaments';
import type { CurrentTournament, TournamentSummary } from '@/types/delegate';

type Props = {
    /** Being played now, or the first one that comes. */
    current: CurrentTournament | null;
    others: TournamentSummary[];
};

export default function TournamentsIndex({ current, others }: Props) {
    const { auth } = usePage().props;
    const delegate = useIsDelegate();

    const list = others.length > 0 && (
        <OtherTournaments tournaments={others} alone={current === null} />
    );

    return (
        <Screen>
            <Head title="Moji turniri" />
            <header className="shrink-0 bg-coal text-white">
                <div className="mx-auto flex w-full max-w-7xl items-center gap-3 px-4 py-4 lg:gap-7 lg:px-8 lg:py-3.5">
                    <img
                        src="/images/c-liga-logo-round.png"
                        alt="Malonogometna C-Liga"
                        className="size-13 shrink-0"
                    />
                    <div className="min-w-0 flex-1 lg:flex-none">
                        <h1 className="text-[1.375rem] leading-7 font-extrabold">
                            Moji turniri
                        </h1>
                        <p className="truncate text-[0.9375rem] leading-5 text-white/75">
                            {auth.user.name}
                        </p>
                    </div>
                    <LaptopMenu section="mine" delegate={delegate} />
                    <Link
                        href={logout()}
                        as="button"
                        className="-mr-3 h-11 shrink-0 cursor-pointer rounded-full px-3 font-semibold outline-none hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-league lg:ml-auto"
                    >
                        Odjava
                    </Link>
                </div>
            </header>

            <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-3 px-3 pt-3 pb-24 lg:gap-4 lg:px-8 lg:py-6 tall:min-h-0 tall:overflow-y-auto lg:tall:overflow-hidden">
                {current ? (
                    <Today tournament={current} withLink>
                        {list}
                    </Today>
                ) : (
                    <>
                        <p className="shrink-0 rounded-2xl bg-white px-4 py-5 text-lg lg:px-5">
                            Trenutno nemaš turnira koji se igra. Turnir ti
                            dodjeljuje administrator lige.
                        </p>
                        {list}
                    </>
                )}
            </main>
            <PhoneMenu section="mine" delegate={delegate} />
        </Screen>
    );
}

const ORDER = {
    in_progress: 0,
    planned: 1,
    submitted: 2,
    approved: 2,
} as const;

/** Played now, then those that come, then the ones handed over (the latest first). */
function OtherTournaments({
    tournaments,
    alone,
}: {
    tournaments: TournamentSummary[];
    /** The only list on the screen. */
    alone: boolean;
}) {
    const done = tournaments.filter((row) => ORDER[row.status] === 2);
    const rows = [
        ...tournaments
            .filter((row) => ORDER[row.status] < 2)
            .sort((a, b) => ORDER[a.status] - ORDER[b.status]),
        ...done.reverse(),
    ];

    return (
        <Card
            title={alone ? 'Moji turniri' : 'Drugi turniri'}
            className={cn('order-4 lg:order-none', alone && 'lg:grow-0')}
        >
            <ul>
                {rows.map((tournament) => (
                    <li key={tournament.id} className="border-t border-rule">
                        <Link
                            href={show(tournament.id)}
                            className="flex min-h-15 items-center gap-3 px-4 py-1.5 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2 lg:px-5"
                        >
                            <span className="min-w-0 flex-1">
                                <span className="block leading-6 font-bold">
                                    {tournament.name}
                                </span>
                                <span className="block text-sm leading-5 text-dim">
                                    {tournament.dates}
                                </span>
                            </span>
                            <State status={tournament.status} />
                        </Link>
                    </li>
                ))}
            </ul>
        </Card>
    );
}

/** Whether the league has approved a tournament that was handed over. */
function State({ status }: { status: TournamentSummary['status'] }) {
    if (status === 'planned') {
        return (
            <ChevronRight aria-hidden className="size-5 shrink-0 text-dim" />
        );
    }

    return (
        <span
            className={cn(
                'shrink-0 text-sm font-bold',
                status === 'submitted' ? 'text-dim' : 'text-leaf',
            )}
        >
            {
                {
                    in_progress: 'U toku',
                    submitted: 'Čeka potvrdu',
                    approved: 'Potvrđen',
                }[status]
            }
        </span>
    );
}
