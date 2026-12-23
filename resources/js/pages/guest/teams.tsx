import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Empty, Panel, StarButton } from '@/components/guest/cards';
import { GuestPage, SeasonPicker } from '@/components/guest/page';
import { useMyTeams } from '@/hooks/use-my-team';
import { matchesSearch } from '@/lib/guest';
import { cn } from '@/lib/utils';
import { teams } from '@/routes/league';

type Team = {
    id: number;
    name: string;
    place: string | null;
    rank: number | null;
    points: number;
};

type Props = { season: number | null; years: number[]; rows: Team[] };

/** All teams of one season, by name. */
export default function Teams({ season, years, rows }: Props) {
    const { teams: mine } = useMyTeams();
    const [search, setSearch] = useState('');
    const found = rows.filter((row) =>
        matchesSearch(search, row.name, row.place ?? ''),
    );

    return (
        <GuestPage
            single
            section="teams"
            title="Ekipe"
            aside={
                <SeasonPicker
                    season={season}
                    years={years}
                    onPick={(sezona) =>
                        router.get(teams({ query: { sezona } }))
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
                        ? 'Još nema prijavljenih ekipa.'
                        : 'Nema ekipe s tim imenom.'}
                </Empty>
            ) : (
                <Panel single>
                    <p className="px-4 py-3 text-sm text-dim">
                        Zvjezdicom označi do tri ekipe, pa na početnoj odmah
                        vidiš kad igraju.
                    </p>
                    <ul>
                        {found.map((team) => (
                            <li
                                key={team.id}
                                className={cn(
                                    'flex min-h-14 items-center gap-3 border-t border-rule py-1.5 pr-1 pl-4',
                                    mine.some((row) => row.id === team.id) &&
                                        'bg-league-mist',
                                )}
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block leading-5 font-bold">
                                        {team.name}
                                    </span>
                                    <span className="block text-sm leading-5 text-dim">
                                        {standing(team)}
                                    </span>
                                </span>
                                <StarButton
                                    team={{ id: team.id, name: team.name }}
                                />
                            </li>
                        ))}
                    </ul>
                </Panel>
            )}
        </GuestPage>
    );
}

function standing({ place, rank, points }: Team): string {
    const inTable =
        rank === null ? 'još bez bodova' : `${rank}. mjesto, ${points} bod.`;

    return place ? `${place}, ${inTable}` : inTable;
}
