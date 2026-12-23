import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Panel, ScorerRows } from '@/components/guest/cards';
import { GuestPage, SeasonPicker } from '@/components/guest/page';
import { matchesSearch } from '@/lib/guest';
import { scorers } from '@/routes/league';
import type { Scorer } from '@/types/guest';

type Props = { season: number | null; years: number[]; rows: Scorer[] };

const STEP = 50;

/** Top scorers of one season. */
export default function Scorers({ season, years, rows }: Props) {
    const [search, setSearch] = useState('');
    const [limit, setLimit] = useState(STEP);
    const found = rows.filter((row) => matchesSearch(search, row.name));

    return (
        <GuestPage
            single
            section="scorers"
            title="Strijelci"
            aside={
                <SeasonPicker
                    season={season}
                    years={years}
                    onPick={(sezona) =>
                        router.get(scorers({ query: { sezona } }))
                    }
                />
            }
            search={{
                value: search,
                onChange: setSearch,
                hint: 'Nađi igrača',
            }}
        >
            {found.length === 0 ? (
                <Empty>
                    {rows.length === 0
                        ? 'Strijelci se pojavljuju kad liga potvrdi prvi turnir sezone.'
                        : 'Nema strijelca s tim imenom.'}
                </Empty>
            ) : (
                <Panel single>
                    <ScorerRows scorers={found.slice(0, limit)} />
                    {found.length > limit && (
                        <button
                            type="button"
                            onClick={() => setLimit(limit + STEP)}
                            className="h-13 w-full cursor-pointer border-t border-rule font-semibold text-royal -outline-offset-2 outline-royal focus-visible:outline-2"
                        >
                            Prikaži još
                        </button>
                    )}
                </Panel>
            )}
        </GuestPage>
    );
}
