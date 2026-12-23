import { Link, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { ScrollArea } from '@/components/delegate/screen';
import { cn } from '@/lib/utils';
import { show, store } from '@/routes/delegate/teams';
import type { SimilarTeam, TeamRow } from '@/types/delegate';

type Props = {
    tournamentId: number;
    teams: TeamRow[];
    selectedId: number | null;
    /** Teams can be changed only until the draw. */
    editable: boolean;
    /** The Finale before the pairs are made. */
    fromTable: boolean;
    /** Players can be changed until the tournament is submitted. */
    playersEditable: boolean;
    matches: string[];
    /** Asked about, after a name was sent. */
    similar: SimilarTeam[];
};

export function TeamList({
    tournamentId,
    teams,
    selectedId,
    editable,
    fromTable,
    playersEditable,
    matches,
    similar,
}: Props) {
    return (
        <section className="flex flex-1 flex-col tall:min-h-0">
            <div className="flex shrink-0 items-baseline justify-between gap-4">
                <h2 className="text-xl font-bold">Prijavljene ekipe</h2>
                <span className="text-dim">Ukupno: {teams.length}</span>
            </div>

            {editable && (
                <AddTeam
                    tournamentId={tournamentId}
                    matches={matches}
                    similar={similar}
                />
            )}

            {fromTable && (
                <p className="mt-3 rounded-xl bg-league-mist px-4 py-3 font-semibold">
                    Ekipe za Finale se uzimaju iz tabele lige, u dijelu Žrijeb.
                </p>
            )}

            {teams.length === 0 && (
                <p className="mt-3 text-dim">Još nema prijavljenih ekipa.</p>
            )}

            <ScrollArea className="mt-2">
                <ul className="divide-y divide-rule">
                    {teams.map((team) => (
                        <li key={team.id}>
                            <Link
                                href={show({
                                    tournament: tournamentId,
                                    registration: team.id,
                                })}
                                preserveScroll
                                className={cn(
                                    'group flex min-h-17 items-center gap-3 px-2 outline-none focus-visible:ring-2 focus-visible:ring-coal',
                                    team.id === selectedId && 'bg-league-mist',
                                )}
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate text-lg leading-6 font-bold">
                                        {team.name}
                                    </span>
                                    <span className="block text-sm text-dim">
                                        {team.playerCount > 0
                                            ? `Igrača na spisku: ${team.playerCount}`
                                            : 'Nema igrača na spisku'}
                                    </span>
                                </span>
                                <span className="flex h-11 shrink-0 items-center rounded-full border border-coal bg-white px-4 font-semibold group-hover:bg-coal group-hover:text-white">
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
    similar,
}: {
    tournamentId: number;
    matches: string[];
    similar: SimilarTeam[];
}) {
    const [name, setName] = useState('');
    // The question about a similar team belongs to the name that was sent.
    const [asked, setAsked] = useState('');
    const { errors, transform, post, processing } = useForm({ name: '' });
    const timer = useRef<number | undefined>(undefined);
    const typed = name.trim();
    const question = typed !== '' && typed === asked && similar.length > 0;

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

    /** answer: which of the similar teams it is, or that it is another one. */
    const add = (
        value: string,
        answer: { team_id?: number; another_team?: boolean } = {},
    ) => {
        window.clearTimeout(timer.current);
        setAsked(value.trim());
        transform(() => ({ name: value, ...answer }));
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
                    className="h-12 min-w-0 flex-1 rounded-xl border border-dim/60 px-3.5 text-lg outline-none focus-visible:ring-2 focus-visible:ring-coal"
                />
                <button
                    type="submit"
                    disabled={processing || typed === ''}
                    className="h-12 cursor-pointer rounded-full bg-league px-5 font-semibold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:opacity-50"
                >
                    Dodaj
                </button>
            </div>
            {errors.name && (
                <p className="mt-1.5 text-sm font-semibold text-red-700">
                    {errors.name}
                </p>
            )}
            {question && (
                <div
                    role="alert"
                    className="mt-3 rounded-xl border-2 border-coal p-4"
                >
                    <p className="text-lg font-bold">
                        Je li ovo ekipa koja već postoji?
                    </p>
                    <p className="mt-1 text-dim">
                        Ako je samo dodala sponzora, izaberi je, pa joj se
                        bodovi sabiraju.
                    </p>
                    <div className="mt-3 flex flex-col gap-2">
                        {similar.map((team) => (
                            <button
                                key={team.id}
                                type="button"
                                disabled={processing || team.here}
                                onClick={() => add(name, { team_id: team.id })}
                                className="min-h-12 cursor-pointer rounded-xl bg-league px-4 py-2 text-left leading-5 font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:bg-league-mist"
                            >
                                {team.here
                                    ? `${team.name} je već na spisku`
                                    : `Da, ovo je ${team.name}`}
                            </button>
                        ))}
                        <button
                            type="button"
                            disabled={processing}
                            onClick={() => add(name, { another_team: true })}
                            className="min-h-12 cursor-pointer rounded-xl border border-coal px-4 py-2 text-left leading-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                        >
                            Ne, {typed} je druga ekipa
                        </button>
                    </div>
                </div>
            )}
            {!question && typed.length > 1 && matches.length > 0 && (
                <div className="mt-3">
                    <p className="text-sm text-dim">
                        Ekipe koje su već igrale u ligi:
                    </p>
                    <div className="mt-1.5 flex flex-wrap gap-2">
                        {matches.map((match) => (
                            <button
                                key={match}
                                type="button"
                                disabled={processing}
                                onClick={() => add(match)}
                                className="h-11 cursor-pointer rounded-xl border border-stone px-4 font-semibold outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-coal"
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
