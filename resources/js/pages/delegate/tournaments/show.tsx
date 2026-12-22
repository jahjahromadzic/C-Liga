import { Head, Link } from '@inertiajs/react';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { index as teams } from '@/routes/delegate/teams';
import { index } from '@/routes/delegate/tournaments';
import type { TournamentDetails } from '@/types/delegate';

type Props = { tournament: TournamentDetails; canEnterData: boolean };

export default function TournamentShow({ tournament, canEnterData }: Props) {
    const details: [string, string][] = [
        ['Status', tournament.statusLabel],
        ['Mjesto', tournament.location],
        ['Termin', tournament.dates],
        ['Sistem', tournament.format],
        ['Prijavljene ekipe', String(tournament.teamCount)],
    ];

    if (tournament.organizer) {
        details.push(['Organizator', tournament.organizer]);
    }

    if (tournament.organizerPhone) {
        details.push(['Telefon organizatora', tournament.organizerPhone]);
    }

    return (
        <>
            <Head title={tournament.name} />
            <DelegateHeader
                title={tournament.name}
                subtitle={`${tournament.location}, ${tournament.dates}`}
                back={{ href: index(), label: 'Nazad na moje turnire' }}
            />

            <main className="mx-auto w-full max-w-5xl flex-1 px-5 py-6">
                {!canEnterData && (
                    <p className="mb-6 rounded-lg bg-league-mist px-4 py-3 font-semibold">
                        Turnir je predan. Podatke možeš pregledati, ali ne i
                        mijenjati.
                    </p>
                )}

                <Link
                    href={teams(tournament.id)}
                    className="mb-6 flex h-13 items-center justify-center rounded-lg bg-league px-8 text-lg font-bold outline-none hover:bg-league-light focus-visible:ring-2 focus-visible:ring-navy"
                >
                    Ekipe i igrači
                </Link>

                <dl className="divide-y divide-line">
                    {details.map(([label, value]) => (
                        <div
                            key={label}
                            className="flex items-baseline justify-between gap-6 py-3"
                        >
                            <dt className="text-ink-soft">{label}</dt>
                            <dd className="text-right font-semibold">
                                {value}
                            </dd>
                        </div>
                    ))}
                </dl>
            </main>
        </>
    );
}
