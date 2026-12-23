import { useState } from 'react';
import {
    Block,
    Empty,
    Panel,
    Panels,
    TournamentLink,
} from '@/components/guest/cards';
import { GuestPage } from '@/components/guest/page';
import { count, matchesSearch } from '@/lib/guest';
import type { TournamentSummary } from '@/types/guest';

type Tournament = TournamentSummary & { teams: number; winner: string | null };

type Props = { season: number | null; tournaments: Tournament[] };

/** All tournaments of the season. */
export default function Tournaments({ season, tournaments }: Props) {
    const [search, setSearch] = useState('');
    const found = tournaments.filter((tournament) =>
        matchesSearch(search, tournament.name, tournament.location),
    );
    const parts: [string, Tournament[]][] = [
        ['U toku', found.filter((row) => row.status === 'live')],
        ['Naredni turniri', found.filter((row) => row.status === 'planned')],
        [
            'Završeni',
            found.filter((row) => row.status === 'finished').reverse(),
        ],
    ];

    return (
        <GuestPage
            section="tournaments"
            title="Turniri"
            subtitle={season === null ? undefined : `Sezona ${season}.`}
            search={{
                value: search,
                onChange: setSearch,
                hint: 'Nađi turnir ili mjesto',
            }}
        >
            {found.length === 0 ? (
                <Empty>
                    {tournaments.length === 0
                        ? 'Kalendar turnira još nije objavljen.'
                        : 'Nema turnira s tim imenom.'}
                </Empty>
            ) : (
                <Panels>
                    {parts.map(([title, rows]) => (
                        <Panel key={title}>
                            <Block bar title={`${title} (${rows.length})`}>
                                {rows.length === 0 ? (
                                    <p className="px-4 py-5 text-dim">
                                        Trenutno nema.
                                    </p>
                                ) : (
                                    <ul>
                                        {rows.map((row) => (
                                            <TournamentLink
                                                key={row.id}
                                                tournament={row}
                                                note={note(row)}
                                            />
                                        ))}
                                    </ul>
                                )}
                            </Block>
                        </Panel>
                    ))}
                </Panels>
            )}
        </GuestPage>
    );
}

function note(row: Tournament): string | undefined {
    if (row.status === 'finished' && row.winner !== null) {
        return `pobjednik ${row.winner}`;
    }

    return row.teams === 0
        ? undefined
        : count(row.teams, 'ekipa', 'ekipe', 'ekipa');
}
