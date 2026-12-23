import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Panel } from '@/components/guest/cards';
import { LeagueTable } from '@/components/guest/league-table';
import { GuestPage, SeasonPicker } from '@/components/guest/page';
import { matchesSearch } from '@/lib/guest';
import { table } from '@/routes/league';
import type { TableRow } from '@/types/guest';

type Props = { season: number | null; years: number[]; rows: TableRow[] };

/** The league table of one season. */
export default function Table({ season, years, rows }: Props) {
    const [search, setSearch] = useState('');
    const found = rows.filter((row) => matchesSearch(search, row.name));

    return (
        <GuestPage
            single
            section="table"
            title="Tabela lige"
            aside={
                <SeasonPicker
                    season={season}
                    years={years}
                    onPick={(sezona) =>
                        router.get(table({ query: { sezona } }))
                    }
                />
            }
            search={{
                value: search,
                onChange: setSearch,
                hint: 'Nađi svoju ekipu',
            }}
        >
            {found.length === 0 ? (
                <Empty>
                    {rows.length === 0
                        ? 'Tabela nastaje kad liga potvrdi prvi turnir sezone.'
                        : 'Nema ekipe s tim imenom.'}
                </Empty>
            ) : (
                <Panel single>
                    <LeagueTable rows={found} />
                    <p className="border-t border-rule px-4 py-3 text-sm leading-5 text-dim">
                        Zeleno: ekipe koje po sadašnjem stanju idu na Finale.
                        Bodovi se dodaju kad liga potvrdi turnir.
                    </p>
                </Panel>
            )}
        </GuestPage>
    );
}
