import { Head } from '@inertiajs/react';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { Screen } from '@/components/delegate/screen';
import { Card, Today } from '@/components/delegate/today-card';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { index } from '@/routes/delegate/tournaments';
import type { TournamentDetails } from '@/types/delegate';

type Props = { tournament: TournamentDetails; canEnterData: boolean };

export default function TournamentShow({ tournament, canEnterData }: Props) {
    const details: [string, string][] = [['Sistem', tournament.format]];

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

            <main className="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-3 p-3 lg:gap-4 lg:px-8 lg:py-6 tall:min-h-0 tall:overflow-y-auto lg:tall:overflow-hidden">
                {!canEnterData && (
                    <p className="shrink-0 rounded-2xl bg-white px-4 py-3.5 font-semibold lg:px-5">
                        Turnir je predan. Podatke možeš pregledati, ali ne i
                        mijenjati.
                    </p>
                )}
                <Today tournament={tournament} canEnterData={canEnterData}>
                    <Card title="O turniru" className="order-4 lg:order-none">
                        <dl>
                            {details.map(([label, value]) => (
                                <div
                                    key={label}
                                    className="flex items-baseline justify-between gap-6 border-t border-rule px-4 py-3 lg:px-5"
                                >
                                    <dt className="text-dim">{label}</dt>
                                    <dd className="text-right font-semibold">
                                        {value}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </Card>
                </Today>
            </main>
        </Screen>
    );
}
