import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState } from 'react';
import {
    Choice,
    ConfirmButton,
    drawModes,
    TeamButton,
} from '@/components/delegate/controls';
import { BottomBar, ScrollArea } from '@/components/delegate/screen';
import { cn } from '@/lib/utils';
import { groups as saveGroups } from '@/routes/delegate/draw';
import type { DrawTeam } from '@/types/delegate';

const LETTERS = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

/** 14 teams in 4 groups → "4, 4, 3, 3" (the same split as on the server). */
function sizes(teams: number, groups: number): number[] {
    return Array.from(
        { length: groups },
        (_, i) => Math.floor(teams / groups) + (i < teams % groups ? 1 : 0),
    );
}

export function GroupsDraw({
    tournamentId,
    teams,
}: {
    tournamentId: number;
    teams: DrawTeam[];
}) {
    // At least 3 teams in a group, or 2 when there are only 4 or 5 teams.
    const most = Math.max(2, Math.floor(teams.length / 3));
    const counts = Array.from({ length: most - 1 }, (_, i) => i + 2);

    const [groupCount, setGroupCount] = useState(
        Math.max(2, Math.min(most, Math.round(teams.length / 4))),
    );
    const [advance, setAdvance] = useState(teams.length < 6 ? 1 : 2);
    const [mode, setMode] = useState<'random' | 'manual'>('random');
    const [active, setActive] = useState(0);
    const [placed, setPlaced] = useState<Record<number, number>>({});

    const waiting = teams.filter((team) => placed[team.id] === undefined);
    const groups = Array.from({ length: groupCount }, (_, i) =>
        Object.keys(placed)
            .map(Number)
            .filter((id) => placed[id] === i)
            .map((id) => teams.find((team) => team.id === id))
            .filter((team) => team !== undefined),
    );
    const smallest =
        mode === 'random'
            ? Math.floor(teams.length / groupCount)
            : Math.min(...groups.map((group) => group.length));
    const ready =
        smallest > advance && (mode === 'random' || waiting.length === 0);

    const place = (teamId: number) => {
        const next = { ...placed, [teamId]: active };
        setPlaced(next);
        // Teams are drawn into the groups in turn: A, B, C, A, B...
        setActive((active + 1) % groupCount);
    };

    const save = () => {
        router.post(saveGroups(tournamentId), {
            mode,
            advance,
            group_count: groupCount,
            groups:
                mode === 'manual'
                    ? groups.map((group) => group.map((team) => team.id))
                    : null,
        });
    };

    return (
        <>
            <ScrollArea className="mt-3 flex flex-col gap-4">
                <Choice
                    label="Koliko grupa?"
                    options={counts.map((count) => ({
                        value: count,
                        label: String(count),
                    }))}
                    value={groupCount}
                    onChange={(count) => {
                        setGroupCount(count);
                        setPlaced({});
                        setActive(0);
                    }}
                />
                <Choice
                    label="Koliko ekipa prolazi iz grupe?"
                    options={[
                        { value: 1, label: 'Samo prva' },
                        { value: 2, label: 'Prva i druga' },
                    ]}
                    value={advance}
                    onChange={setAdvance}
                />
                <Choice
                    label="Kako se izvlače grupe?"
                    options={drawModes}
                    value={mode}
                    onChange={setMode}
                />

                {mode === 'random' ? (
                    <p className="rounded-xl bg-league-mist px-4 py-3 font-semibold">
                        Ekipa po grupama:{' '}
                        {sizes(teams.length, groupCount).join(', ')}
                    </p>
                ) : (
                    <>
                        {waiting.length > 0 && (
                            <div>
                                <p className="font-semibold">
                                    Pritisni ekipu izvučenu u grupu{' '}
                                    {LETTERS[active]}
                                </p>
                                <div className="mt-2 flex flex-wrap gap-2">
                                    {waiting.map((team) => (
                                        <TeamButton
                                            key={team.id}
                                            onClick={() => place(team.id)}
                                        >
                                            {team.name}
                                        </TeamButton>
                                    ))}
                                </div>
                            </div>
                        )}
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                            {groups.map((group, i) => (
                                <div
                                    key={i}
                                    className={cn(
                                        'rounded-xl border-2 p-3',
                                        i === active
                                            ? 'border-coal'
                                            : 'border-rule',
                                    )}
                                >
                                    <button
                                        type="button"
                                        aria-pressed={i === active}
                                        onClick={() => setActive(i)}
                                        className="min-h-11 w-full cursor-pointer text-left font-bold outline-none focus-visible:underline"
                                    >
                                        Grupa {LETTERS[i]}
                                    </button>
                                    <ul>
                                        {group.map((team) => (
                                            <li
                                                key={team.id}
                                                className="flex items-center justify-between gap-1"
                                            >
                                                <span className="truncate font-semibold">
                                                    {team.name}
                                                </span>
                                                <button
                                                    type="button"
                                                    aria-label={`Vrati: ${team.name}`}
                                                    onClick={() => {
                                                        const next = {
                                                            ...placed,
                                                        };
                                                        delete next[team.id];
                                                        setPlaced(next);
                                                        setActive(i);
                                                    }}
                                                    className="flex size-11 shrink-0 cursor-pointer items-center justify-center text-dim outline-none focus-visible:ring-2 focus-visible:ring-coal"
                                                >
                                                    <X className="size-4" />
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            ))}
                        </div>
                    </>
                )}

                {smallest <= advance &&
                    (mode === 'random' || waiting.length === 0) && (
                        <p className="font-semibold text-red-700">
                            U svakoj grupi mora biti više ekipa nego što ih
                            prolazi.
                        </p>
                    )}
            </ScrollArea>
            <BottomBar>
                <ConfirmButton
                    disabled={!ready}
                    question={
                        mode === 'random'
                            ? 'Izvući grupe?'
                            : 'Sačuvati ove grupe?'
                    }
                    detail={
                        mode === 'random'
                            ? 'Žrijeb možeš ponoviti dok ne počne prva utakmica. Raspored utakmica se pravi sam.'
                            : 'Provjeri još jednom. Grupe možeš promijeniti dok ne počne prva utakmica. Raspored utakmica se pravi sam.'
                    }
                    confirmLabel={mode === 'random' ? 'Izvuci' : 'Sačuvaj'}
                    onConfirm={save}
                >
                    {mode === 'random' ? 'Izvuci grupe' : 'Sačuvaj grupe'}
                </ConfirmButton>
            </BottomBar>
        </>
    );
}
