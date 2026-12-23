import { Place, StarButton, TeamName } from '@/components/guest/cards';
import { useMyTeams } from '@/hooks/use-my-team';
import { cn } from '@/lib/utils';
import type { TableRow } from '@/types/guest';

/** Teams by points; its header stays visible while the panel around it scrolls. */
export function LeagueTable({ rows }: { rows: TableRow[] }) {
    const { teams } = useMyTeams();

    return (
        <table className="w-full">
            <thead className="sticky top-0 z-1 bg-white">
                <tr className="text-[0.8125rem] text-dim">
                    <th className="w-13 pt-3 pb-2">
                        <span className="sr-only">Mjesto</span>
                    </th>
                    <th className="pt-3 pb-2 text-left font-semibold">Ekipa</th>
                    <th className="w-14 pt-3 pb-2 text-right font-semibold">
                        Turnira
                    </th>
                    <th className="w-14 pt-3 pb-2 text-right font-semibold">
                        Bod
                    </th>
                    <th className="w-12 pt-3 pb-2">
                        <span className="sr-only">Moja ekipa</span>
                    </th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <tr
                        key={row.teamId}
                        className={cn(
                            'h-13 border-t border-rule',
                            teams.some((team) => team.id === row.teamId) &&
                                'bg-league-mist',
                        )}
                    >
                        <td className="pl-3.5">
                            <Place place={row.rank} green={row.finals} />
                        </td>
                        <th
                            scope="row"
                            className="py-1.5 text-left leading-5 font-bold"
                        >
                            <TeamName
                                team={{ id: row.teamId, name: row.name }}
                            />
                        </th>
                        <td className="text-right text-dim tabular-nums">
                            {row.tournaments}
                        </td>
                        <td className="text-right text-lg font-extrabold tabular-nums">
                            {row.points}
                        </td>
                        <td>
                            <StarButton
                                team={{
                                    id: row.teamId,
                                    name: row.name,
                                }}
                            />
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
