import { router, useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { DetailField } from '@/components/delegate/detail-field';
import { ScrollArea } from '@/components/delegate/screen';
import { copy, destroy, store, update } from '@/routes/delegate/players';
import {
    destroy as removeTeam,
    update as updateTeam,
} from '@/routes/delegate/teams';
import { show as showPlayer } from '@/routes/players';
import type { PlayerMatch, Roster, RosterPlayer } from '@/types/delegate';

type Props = {
    tournamentId: number;
    roster: Roster;
    limits: { max: number; fee: number };
    matches: PlayerMatch[];
    sameName: PlayerMatch[];
    canEdit: boolean;
    canRemoveTeam: boolean;
    drawn: boolean;
};

export function RosterPanel({
    tournamentId,
    roster,
    limits,
    matches,
    sameName,
    canEdit,
    canRemoveTeam,
    drawn,
}: Props) {
    const team = { tournament: tournamentId, registration: roster.id };
    const full = roster.players.length >= limits.max;

    return (
        <section className="flex flex-1 flex-col tall:min-h-0">
            <div className="flex shrink-0 items-baseline justify-between gap-4">
                <h2 className="text-2xl font-bold">{roster.name}</h2>
                <span className="shrink-0 text-dim">
                    Igrača: {roster.players.length}, najviše {limits.max}
                </span>
            </div>

            {canEdit ? (
                <Sponsor team={team} roster={roster} drawn={drawn} />
            ) : (
                roster.name !== roster.leagueName && (
                    <p className="mt-1 shrink-0 text-dim">
                        U tabeli lige: {roster.leagueName}
                    </p>
                )
            )}

            {canEdit && roster.canCopy && (
                <button
                    type="button"
                    onClick={() => router.post(copy(team))}
                    className="mt-4 h-12 w-full shrink-0 cursor-pointer rounded-full bg-league px-5 font-semibold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal"
                >
                    Preuzmi spisak s prošlog turnira
                </button>
            )}

            {canEdit && !full && (
                <AddPlayer
                    key={roster.id}
                    team={team}
                    matches={matches}
                    sameName={sameName}
                />
            )}

            {canEdit && full && (
                <p className="mt-4 rounded-xl bg-league-mist px-4 py-3 font-semibold">
                    Spisak je pun.
                </p>
            )}

            <ScrollArea className="mt-3">
                {roster.players.length === 0 ? (
                    <p className="text-dim">Na spisku još nema igrača.</p>
                ) : (
                    <ul className="divide-y divide-rule">
                        {roster.players.map((player) => (
                            <PlayerRow
                                key={player.id}
                                team={team}
                                player={player}
                                fee={limits.fee}
                                canEdit={canEdit}
                                canRemove={canEdit && roster.canRemovePlayers}
                            />
                        ))}
                    </ul>
                )}

                {canRemoveTeam && roster.players.length === 0 && (
                    <button
                        type="button"
                        onClick={() => router.delete(removeTeam(team))}
                        className="mt-6 h-11 cursor-pointer font-semibold text-red-700 underline outline-none focus-visible:ring-2 focus-visible:ring-red-700"
                    >
                        Ukloni ekipu sa spiska
                    </button>
                )}
            </ScrollArea>
        </section>
    );
}

type TeamParams = { tournament: number; registration: number };

/** Added to the name of the team only at this tournament; the points go to the league name. */
function Sponsor({
    team,
    roster,
    drawn,
}: {
    team: TeamParams;
    roster: Roster;
    /** After the draw a sponsor can be added, not changed (čl. 5.4). */
    drawn: boolean;
}) {
    const save = (sponsor: string | null, restore?: () => void) =>
        router.patch(
            updateTeam(team),
            { sponsor },
            { preserveScroll: true, onFinish: restore },
        );

    return (
        <div className="mt-3 shrink-0">
            <DetailField
                key={`${roster.id}-${roster.sponsor}`}
                id="sponsor"
                label="Sponzor u imenu (ako ga ima)"
                placeholder="Npr. Autoservis ASKO"
                value={roster.sponsor}
                disabled={drawn && roster.sponsor !== null}
                onSave={save}
            />
            {roster.sponsor === null && roster.lastSponsor !== null && (
                <button
                    type="button"
                    onClick={() => save(roster.lastSponsor)}
                    className="mt-2 min-h-11 cursor-pointer rounded-xl border border-stone px-4 py-1.5 text-left leading-5 font-semibold outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-coal"
                >
                    Kao prošli put: {roster.lastSponsor}
                </button>
            )}
            {roster.sponsor !== null && (
                <p className="mt-1.5 text-sm text-dim">
                    Samo na ovom turniru. Bodovi idu ekipi {roster.leagueName}.
                    {drawn && ' Poslije žrijeba se ne mijenja.'}
                </p>
            )}
        </div>
    );
}

function PlayerRow({
    team,
    player,
    fee,
    canEdit,
    canRemove,
}: {
    team: TeamParams;
    player: RosterPlayer;
    fee: number;
    canEdit: boolean;
    canRemove: boolean;
}) {
    const params = { ...team, player: player.id };

    const saveNumber = (field: HTMLInputElement) => {
        const value = field.value.trim();
        const number = value === '' ? null : Number(value);
        // A saved number gets a new field (key), so this only undoes what was not saved.
        const restore = () => {
            field.value = String(player.number ?? '');
        };

        if (Number.isNaN(number)) {
            restore();
        } else if (number !== player.number) {
            router.patch(
                update(params),
                { number },
                { preserveScroll: true, onFinish: restore },
            );
        }
    };

    return (
        <li className="flex min-h-13 items-center gap-3">
            {canEdit ? (
                <input
                    key={player.number}
                    defaultValue={player.number ?? ''}
                    onBlur={(event) => saveNumber(event.target)}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter') {
                            event.currentTarget.blur();
                        }
                    }}
                    inputMode="numeric"
                    maxLength={2}
                    placeholder="Br."
                    aria-label={`Broj dresa: ${player.name}`}
                    className="h-11 w-12 shrink-0 rounded-xl border border-stone text-center font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                />
            ) : (
                <span className="w-12 shrink-0 text-center font-semibold text-dim">
                    {player.number}
                </span>
            )}
            <span className="min-w-0 flex-1 truncate text-lg font-semibold">
                {player.name}
            </span>
            {player.extra && (
                <span className="shrink-0 text-sm font-semibold text-amber-800">
                    taksa {fee} KM
                </span>
            )}
            {canRemove && (
                <button
                    type="button"
                    aria-label={`Ukloni: ${player.name}`}
                    onClick={() =>
                        router.delete(destroy(params), {
                            preserveScroll: true,
                        })
                    }
                    className="flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-xl text-dim outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-coal"
                >
                    <X className="size-5" />
                </button>
            )}
        </li>
    );
}

function AddPlayer({
    team,
    matches,
    sameName,
}: {
    team: TeamParams;
    matches: PlayerMatch[];
    sameName: PlayerMatch[];
}) {
    const [query, setQuery] = useState('');
    const [isNew, setIsNew] = useState(false);
    const input = useRef<HTMLInputElement>(null);
    const timer = useRef<number | undefined>(undefined);
    const words = query.trim().split(/\s+/);

    const search = (value: string) => {
        setQuery(value);
        window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            router.reload({
                data: { q: value },
                only: ['playerMatches'],
                preserveUrl: true,
            });
        }, 250);
    };

    const done = () => {
        setQuery('');
        setIsNew(false);
        input.current?.focus();
    };

    const add = (playerId: number) => {
        window.clearTimeout(timer.current);
        router.post(
            store(team),
            { player_id: playerId },
            { preserveScroll: true, onSuccess: done },
        );
    };

    return (
        <div className="mt-3 shrink-0">
            <label htmlFor="player-search" className="font-semibold">
                Dodaj igrača
            </label>
            <input
                id="player-search"
                ref={input}
                value={query}
                onChange={(event) => search(event.target.value)}
                placeholder="Upiši prezime"
                autoComplete="off"
                className="mt-1.5 h-12 w-full rounded-xl border border-dim/60 px-3.5 text-lg outline-none focus-visible:ring-2 focus-visible:ring-coal"
            />

            {query.trim().length > 1 && !isNew && (
                <div className="mt-2 max-h-[45svh] scroll-slim overflow-y-auto rounded-xl border border-rule">
                    {matches.map((player) => (
                        <KnownPlayer
                            key={player.id}
                            player={player}
                            onPick={() => add(player.id)}
                        />
                    ))}
                    <button
                        type="button"
                        onClick={() => setIsNew(true)}
                        className="min-h-13 w-full cursor-pointer px-3.5 text-left font-semibold text-royal outline-none hover:bg-league-mist focus-visible:bg-league-mist"
                    >
                        Nije na listi, dodaj novog igrača
                    </button>
                </div>
            )}

            {isNew && (
                <NewPlayer
                    team={team}
                    lastName={words[0] ?? ''}
                    firstName={words.slice(1).join(' ')}
                    sameName={sameName}
                    onPick={add}
                    onDone={done}
                    onCancel={() => setIsNew(false)}
                />
            )}
        </div>
    );
}

/** A player from the league's register, with the teams he played for and a link to his profile. */
function KnownPlayer({
    player,
    onPick,
}: {
    player: PlayerMatch;
    onPick: () => void;
}) {
    return (
        <div className="flex items-stretch border-b border-rule">
            <button
                type="button"
                disabled={player.takenBy !== null}
                onClick={onPick}
                className="min-h-14 min-w-0 flex-1 cursor-pointer px-3.5 py-1.5 text-left outline-none hover:bg-league-mist focus-visible:bg-league-mist disabled:cursor-default disabled:bg-white disabled:text-dim"
            >
                <span className="block text-lg leading-6 font-semibold">
                    {player.name}
                </span>
                <span className="block text-sm leading-5 text-dim">
                    {player.takenBy !== null
                        ? `Već je na spisku ekipe ${player.takenBy}`
                        : player.teams.length > 0
                          ? `Igrao za: ${teamList(player.teams)}`
                          : 'Još nije igrao ni za jednu ekipu'}
                </span>
            </button>
            <a
                href={showPlayer.url(player.id)}
                target="_blank"
                rel="noreferrer"
                aria-label={`Profil: ${player.name}`}
                className="flex shrink-0 items-center px-3.5 font-semibold text-royal underline -outline-offset-2 outline-coal focus-visible:outline-2"
            >
                Profil
            </a>
        </div>
    );
}

const teamList = (teams: string[]): string =>
    teams.length > 3
        ? `${teams.slice(0, 3).join(', ')} i još ${teams.length - 3}`
        : teams.join(', ');

function NewPlayer({
    team,
    lastName,
    firstName,
    sameName,
    onPick,
    onDone,
    onCancel,
}: {
    team: TeamParams;
    lastName: string;
    firstName: string;
    sameName: PlayerMatch[];
    /** It is a player who is already in the register. */
    onPick: (playerId: number) => void;
    onDone: () => void;
    onCancel: () => void;
}) {
    const form = useForm({ last_name: lastName, first_name: firstName });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(store(team).url, {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    // The name was not saved: somebody already has it, so the delegate says who this is.
    const { same_name: nameExists } = form.errors as { same_name?: string };

    if (nameExists && sameName.length > 0) {
        return (
            <div className="mt-3 rounded-xl border-2 border-coal">
                <div className="px-3.5 pt-3 pb-2">
                    <p className="text-lg font-bold">
                        {form.data.last_name} {form.data.first_name} već
                        postoji. Je li to on?
                    </p>
                    <p className="text-dim">
                        Pogledaj za koga je igrao, ili otvori profil.
                    </p>
                </div>
                <div className="max-h-[35svh] scroll-slim overflow-y-auto border-t border-rule">
                    {sameName.map((player) => (
                        <KnownPlayer
                            key={player.id}
                            player={player}
                            onPick={() => onPick(player.id)}
                        />
                    ))}
                </div>
                <div className="flex flex-wrap gap-2 p-3">
                    <button
                        type="button"
                        onClick={() =>
                            router.post(
                                store(team),
                                { ...form.data, another_person: true },
                                { preserveScroll: true, onSuccess: onDone },
                            )
                        }
                        className="h-12 flex-1 cursor-pointer rounded-full bg-league px-4 font-semibold whitespace-nowrap text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal"
                    >
                        Ne, ovo je drugi igrač
                    </button>
                    <button
                        type="button"
                        onClick={onCancel}
                        className="h-12 cursor-pointer rounded-full px-4 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                    >
                        Odustani
                    </button>
                </div>
            </div>
        );
    }

    const fields = [
        { name: 'last_name', label: 'Prezime' },
        { name: 'first_name', label: 'Ime' },
    ] as const;

    return (
        <form
            onSubmit={submit}
            className="mt-3 rounded-xl border border-rule p-4"
        >
            <div className="grid gap-3 sm:grid-cols-2">
                {fields.map((field) => (
                    <div key={field.name}>
                        <label
                            htmlFor={field.name}
                            className="text-sm font-semibold"
                        >
                            {field.label}
                        </label>
                        <input
                            id={field.name}
                            value={form.data[field.name]}
                            onChange={(event) =>
                                form.setData(field.name, event.target.value)
                            }
                            autoComplete="off"
                            className="mt-1 h-12 w-full rounded-xl border border-dim/60 px-3.5 text-lg outline-none focus-visible:ring-2 focus-visible:ring-coal"
                        />
                        {form.errors[field.name] && (
                            <p className="mt-1 text-sm font-semibold text-red-700">
                                {form.errors[field.name]}
                            </p>
                        )}
                    </div>
                ))}
            </div>
            <div className="mt-4 flex gap-2">
                <button
                    type="submit"
                    disabled={form.processing}
                    className="h-12 flex-1 cursor-pointer rounded-full bg-league px-5 font-semibold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:opacity-50"
                >
                    Dodaj igrača
                </button>
                <button
                    type="button"
                    onClick={onCancel}
                    className="h-12 cursor-pointer rounded-full px-4 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                >
                    Odustani
                </button>
            </div>
        </form>
    );
}
