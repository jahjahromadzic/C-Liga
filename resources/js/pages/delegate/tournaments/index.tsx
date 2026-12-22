import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { Screen, ScreenMain, ScrollArea } from '@/components/delegate/screen';
import { show } from '@/routes/delegate/tournaments';
import type { TournamentSummary } from '@/types/delegate';

type Props = { tournaments: TournamentSummary[] };

export default function TournamentsIndex({ tournaments }: Props) {
    const { auth } = usePage().props;

    const active = tournaments.filter((t) => t.status === 'in_progress');
    const planned = tournaments.filter((t) => t.status === 'planned');
    const finished = tournaments
        .filter((t) => t.status === 'submitted' || t.status === 'approved')
        .reverse();

    return (
        <Screen>
            <Head title="Moji turniri" />
            <DelegateHeader title="Moji turniri" subtitle={auth.user.name} />

            <ScreenMain className="max-w-6xl">
                <ScrollArea>
                    {tournaments.length === 0 && (
                        <p className="text-lg">
                            Još nemaš dodijeljenih turnira. Turnir ti dodjeljuje
                            administrator lige.
                        </p>
                    )}

                    <div className="flex flex-col gap-8">
                        {active.map((tournament) => (
                            <ActiveTournament
                                key={tournament.id}
                                tournament={tournament}
                            />
                        ))}
                        <TournamentList title="Slijede" tournaments={planned} />
                        <TournamentList
                            title="Završeni"
                            tournaments={finished}
                        />
                    </div>
                </ScrollArea>
            </ScreenMain>
        </Screen>
    );
}

function ActiveTournament({ tournament }: { tournament: TournamentSummary }) {
    return (
        <section className="rounded-xl bg-navy-deep p-5 text-white sm:flex sm:items-center sm:gap-6">
            <div className="min-w-0 flex-1">
                <p className="font-semibold text-league-light">
                    {tournament.statusLabel}
                </p>
                <h2 className="mt-1 text-2xl font-bold">{tournament.name}</h2>
                <p className="text-navy-soft">
                    {tournament.location}, {tournament.dates}
                </p>
            </div>
            <Link
                href={show(tournament.id)}
                className="mt-4 flex h-13 items-center justify-center rounded-lg bg-league px-8 text-lg font-bold text-ink outline-none hover:bg-league-light focus-visible:ring-2 focus-visible:ring-white sm:mt-0"
            >
                Otvori turnir
            </Link>
        </section>
    );
}

function TournamentList({
    title,
    tournaments,
}: {
    title: string;
    tournaments: TournamentSummary[];
}) {
    if (tournaments.length === 0) {
        return null;
    }

    return (
        <section>
            <h2 className="text-lg font-bold">{title}</h2>
            <ul className="mt-1 divide-y divide-line">
                {tournaments.map((tournament) => (
                    <li key={tournament.id}>
                        <Link
                            href={show(tournament.id)}
                            className="flex min-h-17 items-center gap-3 rounded-lg py-2 outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-navy"
                        >
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-lg leading-6 font-bold">
                                    {tournament.name}
                                </span>
                                <span className="block text-sm text-ink-soft">
                                    {tournament.location}, {tournament.dates}
                                </span>
                            </span>
                            <span className="text-sm font-semibold text-ink-soft">
                                {tournament.statusLabel}
                            </span>
                            <ChevronRight className="size-5 shrink-0 text-ink-soft" />
                        </Link>
                    </li>
                ))}
            </ul>
        </section>
    );
}
