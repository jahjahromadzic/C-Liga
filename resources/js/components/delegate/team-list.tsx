import { Link, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ScrollArea } from '@/components/delegate/screen';
import { cn } from '@/lib/utils';
import { show, store } from '@/routes/delegate/teams';
import type { TeamRow } from '@/types/delegate';

type Props = {
    tournamentId: number;
    teams: TeamRow[];
    selectedId: number | null;
    /** Teams can be changed only until the draw. */
    editable: boolean;
    /** Players can be changed until the tournament is submitted. */
    playersEditable: boolean;
    matches: string[];
};

export function TeamList({
    tournamentId,
    teams,
    selectedId,
    editable,
    playersEditable,
    matches,
}: Props) {
    return (
        <section className="flex flex-1 flex-col tall:min-h-0">
            <div className="flex shrink-0 items-baseline justify-between gap-4">
                <h2 className="text-xl font-bold">Prijavljene ekipe</h2>
                <span className="text-ink-soft">Ukupno: {teams.length}</span>
            </div>

            {editable && (
                <AddTeam tournamentId={tournamentId} matches={matches} />
            )}

            {teams.length === 0 && (
                <p className="mt-3 text-ink-soft">
                    Još nema prijavljenih ekipa.
                </p>
            )}

            <ScrollArea className="mt-2">
                <ul className="divide-y divide-line">
                    {teams.map((team) => (
                        <li key={team.id}>
                            <Link
                                href={show({
                                    tournament: tournamentId,
                                    registration: team.id,
                                })}
                                preserveScroll
                                className={cn(
                                    'group flex min-h-17 items-center gap-3 px-2 outline-none focus-visible:ring-2 focus-visible:ring-navy',
                                    team.id === selectedId && 'bg-league-mist',
                                )}
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-lg leading-6 font-bold">
                                        {team.name}
                                    </span>
                                    <span className="block text-sm text-ink-soft">
                                        {team.playerCount > 0
                                            ? `Igrača na spisku: ${team.playerCount}`
                                            : 'Nema igrača na spisku'}
                                    </span>
                                </span>
                                <span className="flex h-11 shrink-0 items-center rounded-lg border border-navy bg-white px-4 font-semibold text-navy group-hover:bg-navy group-hover:text-white">
                                    {playersEditable
                                        ? 'Uredi igrače'
                                        : 'Igrači'}
                                </span>
                            </Link>
                        </li>
                    ))}
                </ul>
            </ScrollArea>
        </section>
    );
}

function AddTeam({
    tournamentId,
    matches,
}: {
    tournamentId: number;
    matches: string[];
}) {
    const [name, setName] = useState('');
    const { errors, transform, post, processing } = useForm({ name: '' });
    const timer = useRef<number | undefined>(undefined);

    const search = (value: string) => {
        setName(value);
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            router.reload({
                data: { q: value },
                only: ['teamMatches'],
                preserveUrl: true,
            });
        }, 250);
    };

    const add = (value: string) => {
        window.clearTimeout(timer.current);
        transform(() => ({ name: value }));
        post(store(tournamentId).url, { onSuccess: () => setName('') });
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        add(name);
    };

    return (
        <form onSubmit={submit} className="mt-3 shrink-0">
            <label htmlFor="team-name" className="font-semibold">
                Dodaj ekipu
            </label>
            <div className="mt-1.5 flex gap-2">
                <input
                    id="team-name"
                    value={name}
                    onChange={(event) => search(event.target.value)}
                    placeholder="Naziv ekipe"
                    autoComplete="off"
                    className="h-12 min-w-0 flex-1 rounded-lg border border-ink-soft/60 px-3.5 text-lg outline-none focus-visible:ring-2 focus-visible:ring-navy"
                />
                <button
                    type="submit"
                    disabled={processing || name.trim() === ''}
                    className="h-12 cursor-pointer rounded-lg bg-navy px-5 font-semibold text-white outline-none focus-visible:ring-2 focus-visible:ring-league disabled:opacity-50"
                >
                    Dodaj
                </button>
            </div>
            {errors.name && (
                <p className="mt-1.5 text-sm font-semibold text-red-700">
                    {errors.name}
                </p>
            )}
            {name.trim().length > 1 && matches.length > 0 && (
                <div className="mt-3">
                    <p className="text-sm text-ink-soft">
                        Ekipe koje su već igrale u ligi:
                    </p>
                    <div className="mt-1.5 flex flex-wrap gap-2">
                        {matches.map((match) => (
                            <button
                                key={match}
                                type="button"
                                disabled={processing}
                                onClick={() => add(match)}
                                className="h-11 cursor-pointer rounded-lg border border-ink-soft/40 px-4 font-semibold outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-navy"
                            >
                                {match}
                            </button>
                        ))}
                    </div>
                </div>
            )}
        </form>
    );
}
