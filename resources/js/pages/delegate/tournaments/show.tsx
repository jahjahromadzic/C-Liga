import { Head } from '@inertiajs/react';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { Screen } from '@/components/delegate/screen';
import { TodayCard } from '@/components/delegate/today-card';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { index } from '@/routes/delegate/tournaments';
import type { TournamentDetails } from '@/types/delegate';

type Props = { tournament: TournamentDetails; canEnterData: boolean };

export default function TournamentShow({ tournament, canEnterData }: Props) {
    const details: [string, string][] = [
        ['Mjesto', tournament.location],
        ['Termin', tournament.dates],
        ['Sistem', tournament.format],
    ];

    if (tournament.organizer) {
        details.push(['Organizator', tournament.organizer]);
    }

    if (tournament.organizerPhone) {
        details.push(['Telefon organizatora', tournament.organizerPhone]);
    }

    return (
        <Screen>
            <Head title={tournament.name} />
            <DelegateHeader
                title="Pregled turnira"
                back={{ href: index(), label: 'Nazad na moje turnire' }}
            />

            <TournamentNav tournamentId={tournament.id} />

            <main className="mx-auto grid w-full max-w-7xl flex-1 content-start gap-3 p-3 lg:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)] lg:gap-5 lg:px-8 lg:py-6 tall:min-h-0 tall:overflow-y-auto lg:tall:content-stretch">
                <div className="flex flex-col gap-3 lg:gap-5">
                    {!canEnterData && (
                        <p className="rounded-2xl bg-white px-4 py-3.5 font-semibold">
                            Turnir je predan. Podatke možeš pregledati, ali ne i
                            mijenjati.
                        </p>
                    )}
                    <TodayCard
                        tournament={tournament}
                        canEnterData={canEnterData}
                    />
                </div>
                <section className="overflow-hidden rounded-2xl bg-white">
                    <h2 className="bg-coal px-4 py-3 text-[1.0625rem] font-bold text-white">
                        O turniru
                    </h2>
                    <dl className="divide-y divide-rule px-4">
                        {details.map(([label, value]) => (
                            <div
                                key={label}
                                className="flex items-baseline justify-between gap-6 py-3"
                            >
                                <dt className="text-dim">{label}</dt>
                                <dd className="text-right font-semibold">
                                    {value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>
            </main>
        </Screen>
    );
}
