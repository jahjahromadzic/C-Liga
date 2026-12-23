import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Screen } from '@/components/delegate/screen';
import { TodayCard } from '@/components/delegate/today-card';
import { LaptopMenu, PhoneMenu } from '@/components/guest/menu';
import { useIsDelegate } from '@/hooks/use-is-delegate';
import { cn } from '@/lib/utils';
import { logout } from '@/routes';
import { show } from '@/routes/delegate/tournaments';
import type { CurrentTournament, TournamentSummary } from '@/types/delegate';

type Props = {
    /** Being played now, or the first one that comes. */
    current: CurrentTournament[];
    others: TournamentSummary[];
};

export default function TournamentsIndex({ current, others }: Props) {
    const { auth } = usePage().props;
    const delegate = useIsDelegate();

    const planned = others.filter((t) => t.status === 'planned');
    const submitted = others
        .filter((t) => t.status === 'submitted' || t.status === 'approved')
        .reverse();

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

            <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-3 px-3 pt-3 pb-24 lg:grid lg:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)] lg:gap-5 lg:px-8 lg:py-6 tall:min-h-0 tall:overflow-y-auto lg:tall:grid-rows-[minmax(0,1fr)] lg:tall:overflow-hidden">
                <div className="flex scroll-slim shrink-0 [scrollbar-gutter:auto] flex-col gap-3 rounded-2xl lg:gap-5 lg:tall:min-h-0 lg:tall:overflow-y-auto">
                    {current.map((tournament) => (
                        <TodayCard
                            key={tournament.id}
                            tournament={tournament}
                            withLink
                        />
                    ))}
                    {current.length === 0 && (
                        <p className="rounded-2xl bg-white px-4 py-5 text-lg lg:grow">
                            Trenutno nemaš turnira koji se igra. Turnir ti
                            dodjeljuje administrator lige.
                        </p>
                    )}
                </div>
                <div className="flex shrink-0 flex-col gap-3 lg:gap-5 lg:tall:min-h-0">
                    <TournamentList
                        title="Naredni"
                        tournaments={planned}
                        empty="Nema drugih najavljenih turnira."
                    />
                    <TournamentList
                        title="Predani"
                        tournaments={submitted}
                        empty="Još nisi predao nijedan turnir."
                        grow
                    />
                </div>
            </main>
            <PhoneMenu section="mine" delegate={delegate} />
        </Screen>
    );
}

function TournamentList({
    title,
    tournaments,
    empty,
    grow = false,
}: {
    title: string;
    tournaments: TournamentSummary[];
    empty: string;
    /** Fills the rest of the column. */
    grow?: boolean;
}) {
    return (
        <section
            className={cn(
                'overflow-hidden rounded-2xl bg-white lg:tall:flex lg:tall:min-h-28 lg:tall:flex-col',
                grow && 'lg:grow',
            )}
        >
            <h2 className="shrink-0 bg-coal px-4 py-3 text-[1.0625rem] font-bold text-white">
                {title}
            </h2>
            {tournaments.length === 0 && (
                <p className="px-4 py-4 text-dim">{empty}</p>
            )}
            <ul className="scroll-slim [scrollbar-gutter:auto] divide-y divide-rule lg:tall:min-h-0 lg:tall:overflow-y-auto">
                {tournaments.map((tournament) => (
                    <li key={tournament.id}>
                        <Link
                            href={show(tournament.id)}
                            className="flex min-h-16 items-center gap-3 px-4 py-2 -outline-offset-2 outline-coal hover:bg-fog focus-visible:outline-2"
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
        </section>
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
                'shrink-0 rounded-lg px-2.5 py-1 text-[0.8125rem] font-bold',
                status === 'approved'
                    ? 'bg-league-mist text-leaf'
                    : 'bg-fog text-coal',
            )}
        >
            {status === 'approved' ? 'Potvrđen' : 'Čeka potvrdu'}
        </span>
    );
}
