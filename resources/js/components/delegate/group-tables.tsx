import { useState } from 'react';
import { TeamButton } from '@/components/delegate/controls';
import { useSave } from '@/hooks/use-save';
import { cn } from '@/lib/utils';
import { tie as saveTie } from '@/routes/delegate/draw';
import type { GroupTable } from '@/types/delegate';

type Props = {
    tournamentId: number;
    groups: GroupTable[];
    canEnterData: boolean;
};

/** Tables of all groups; the places that go through are marked green. */
export function GroupTables({ tournamentId, groups, canEnterData }: Props) {
    if (groups.length === 0) {
        return null;
    }

    return (
        <section className="flex flex-col gap-6">
            <p className="text-dim">
                {groups[0].advance === 1
                    ? 'Iz grupe prolazi samo prva ekipa.'
                    : 'Iz grupe prolaze prva i druga ekipa.'}
            </p>
            {canEnterData &&
                groups
                    .filter((group) => group.tie.length > 0)
                    .map((group) => (
                        <Tie
                            key={`${group.id}-${group.decided}`}
                            tournamentId={tournamentId}
                            group={group}
                        />
                    ))}
            {groups.map((group) => (
                <div key={group.id}>
                    <table className="w-full">
                        <caption className="pb-1 text-left text-lg font-bold">
                            Grupa {group.name}
                        </caption>
                        <thead>
                            <tr className="border-b border-rule text-sm text-dim">
                                <th className="w-8 font-semibold">
                                    <span className="sr-only">Mjesto</span>
                                </th>
                                <th className="py-1.5 text-left font-semibold">
                                    Ekipa
                                </th>
                                <Head short="Ut" long="Utakmica" />
                                <Head short="P" long="Pobjeda" wide />
                                <Head short="N" long="Neriješeno" wide />
                                <Head short="I" long="Izgubljeno" wide />
                                <Head short="Gol" long="Golovi" />
                                <Head short="Bod" long="Bodovi" />
                            </tr>
                        </thead>
                        <tbody>
                            {group.rows.map((row, i) => (
                                <tr
                                    key={row.id}
                                    className="border-b border-rule"
                                >
                                    <td className="py-2">
                                        <span
                                            className={cn(
                                                'flex size-7 items-center justify-center rounded-full text-sm font-bold',
                                                i < group.advance &&
                                                    'bg-league',
                                            )}
                                        >
                                            {i + 1}
                                        </span>
                                    </td>
                                    <td className="py-2 pl-2 font-semibold">
                                        {row.name}
                                        {row.annulled && (
                                            <span className="block text-sm font-normal text-dim">
                                                Utakmice poništene
                                            </span>
                                        )}
                                    </td>
                                    <Cell>{row.played}</Cell>
                                    <Cell wide>{row.won}</Cell>
                                    <Cell wide>{row.drawn}</Cell>
                                    <Cell wide>{row.lost}</Cell>
                                    <Cell>{row.goals}</Cell>
                                    <Cell bold>{row.points}</Cell>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ))}
        </section>
    );
}

function Head({
    short,
    long,
    wide,
}: {
    short: string;
    long: string;
    /** Only where there is room for it. */
    wide?: boolean;
}) {
    return (
        <th
            className={cn('w-11 font-semibold', wide && 'hidden sm:table-cell')}
        >
            <abbr title={long} className="no-underline">
                {short}
            </abbr>
        </th>
    );
}

function Cell({
    children,
    wide,
    bold,
}: {
    children: string | number;
    wide?: boolean;
    bold?: boolean;
}) {
    return (
        <td
            className={cn(
                'text-center tabular-nums',
                wide && 'hidden sm:table-cell',
                bold && 'text-lg font-bold',
            )}
        >
            {children}
        </td>
    );
}

/** Teams equal on every rule: the delegate taps them in order, the better one first. */
function Tie({
    tournamentId,
    group,
}: {
    tournamentId: number;
    group: GroupTable;
}) {
    const { busy, save } = useSave();
    const [open, setOpen] = useState(!group.decided);
    const [order, setOrder] = useState<number[]>([]);

    if (!open) {
        return (
            <p className="rounded-xl bg-league-mist px-4 py-2 font-semibold">
                Grupa {group.name}: poredak izjednačenih ekipa je određen.
                <button
                    type="button"
                    onClick={() => setOpen(true)}
                    className="ml-2 h-11 cursor-pointer font-semibold text-royal underline outline-none focus-visible:ring-2 focus-visible:ring-coal"
                >
                    Promijeni
                </button>
            </p>
        );
    }

    const pick = (id: number) => {
        const next = [...order, id];
        const left = group.tie.filter((team) => !next.includes(team.id));

        if (left.length > 1) {
            setOrder(next);

            return;
        }

        setOrder([]);
        setOpen(false);
        save(saveTie({ tournament: tournamentId, group: group.id }), {
            order: [...next, ...left.map((team) => team.id)],
        });
    };

    return (
        <div className="rounded-xl border-2 border-coal p-4">
            <p className="text-lg font-bold">
                Grupa {group.name}: ekipe su potpuno izjednačene
            </p>
            <p className="mt-1 text-dim">
                Gledaju se plasmani iz ranijih godina, a ako ni to ne odluči,
                izvlači se. Pritisni ekipu koja je {order.length + 1}. od njih.
            </p>
            <div className="mt-3 flex flex-wrap gap-2">
                {group.tie
                    .filter((team) => !order.includes(team.id))
                    .map((team) => (
                        <TeamButton
                            key={team.id}
                            onClick={() => !busy && pick(team.id)}
                        >
                            {team.name}
                        </TeamButton>
                    ))}
            </div>
            {order.length > 0 && (
                <button
                    type="button"
                    onClick={() => setOrder(order.slice(0, -1))}
                    className="mt-3 h-11 cursor-pointer font-semibold text-royal underline outline-none focus-visible:ring-2 focus-visible:ring-coal"
                >
                    Poništi zadnju
                </button>
            )}
        </div>
    );
}
