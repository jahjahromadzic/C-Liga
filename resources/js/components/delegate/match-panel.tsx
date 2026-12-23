import { Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmButton } from '@/components/delegate/controls';
import { EntryList } from '@/components/delegate/entry-list';
import { FinishMatch } from '@/components/delegate/finish-match';
import { MatchFouls } from '@/components/delegate/match-fouls';
import { NotPlayed } from '@/components/delegate/not-played';
import { Scoreboard } from '@/components/delegate/scoreboard';
import { useSave } from '@/hooks/use-save';
import { cn } from '@/lib/utils';
import {
    card,
    fine,
    finish,
    fouls as saveFouls,
    goal,
    notPlayed,
    remove,
    reopen,
    undo,
} from '@/routes/delegate/matches';
import { show as showTeam } from '@/routes/delegate/teams';
import type {
    MatchRow,
    MatchSheet,
    SheetPlayer,
    SheetSide,
} from '@/types/delegate';

type Mode = 'goal' | 'yellow' | 'red';

type Props = {
    tournamentId: number;
    match: MatchRow;
    sheet: MatchSheet;
    canEnterData: boolean;
};

/** Scoreboard and entry of one match: first what happened, then the player. */
export function MatchPanel({
    tournamentId,
    match,
    sheet,
    canEnterData,
}: Props) {
    const { busy, failed, save } = useSave();
    const [mode, setMode] = useState<Mode>('goal');

    const params = { tournament: tournamentId, match: sheet.id };
    const score = match.score ?? [0, 0];
    const editable = canEnterData && sheet.open && sheet.problem === null;

    const notPlayedButton = (
        <NotPlayed
            key={sheet.seen}
            sheet={sheet}
            score={score}
            disabled={busy}
            onConfirm={(reason, entryId) =>
                save(notPlayed(params), { reason, entry_id: entryId })
            }
        />
    );

    const addGoal = (side: SheetSide, playerId: number | null, own = false) => {
        save(goal(params), {
            entry_id: side.entryId,
            player_id: playerId,
            own_goal: own,
            seen: sheet.seen,
        });
    };

    const pick = (side: SheetSide, player: SheetPlayer) => {
        if (mode === 'goal') {
            addGoal(side, player.id);

            return;
        }

        save(card(params), {
            entry_id: side.entryId,
            player_id: player.id,
            type: mode,
            seen: sheet.seen,
        });
        setMode('goal');
    };

    return (
        <section
            className={cn(
                'min-w-0',
                editable && 'flex min-h-0 flex-1 flex-col',
            )}
        >
            <div className="-mx-4 -mt-px shrink-0 bg-coal px-4 pt-2 pb-4 lg:mt-0 lg:pt-4">
                <Scoreboard
                    home={match.home}
                    away={match.away}
                    score={score}
                    penalties={match.correcting ? null : match.penalties}
                    compact={editable}
                />
            </div>

            {match.forfeit && (
                <p className="mt-4 rounded-xl bg-league-mist px-4 py-3 font-semibold">
                    Utakmica nije odigrana do kraja, upisano je 3:0.
                </p>
            )}

            {canEnterData && sheet.fines.length > 0 && !editable && (
                <ul className="mt-4 flex flex-col gap-3">
                    {sheet.fines.map((item) => (
                        <li
                            key={item.id}
                            className="rounded-xl border border-red-700 p-4"
                        >
                            <p className="mb-3 text-lg font-semibold">
                                {item.type}:{' '}
                                {item.player
                                    ? `${item.player} (${item.team})`
                                    : item.team}
                                , {item.amount} KM nije plaćeno
                            </p>
                            <ConfirmButton
                                disabled={busy}
                                question={`Da li je plaćeno ${item.amount} KM?`}
                                detail={`${item.player ? `${item.player}, ` : ''}${item.team}. Uplata se bilježi na tvoje ime.`}
                                confirmLabel="Da, plaćeno je"
                                onConfirm={() =>
                                    save(fine(params), { charge_id: item.id })
                                }
                            >
                                Plaćeno
                            </ConfirmButton>
                        </li>
                    ))}
                </ul>
            )}

            {canEnterData && sheet.problem && (
                <div className="mt-4 rounded-xl bg-league-mist px-4 py-4">
                    <p className="text-lg font-semibold">{sheet.problem}</p>
                    <div className="mt-3 flex flex-wrap gap-2 empty:hidden">
                        {[sheet.home, sheet.away].map((side) => (
                            <Link
                                key={side.entryId}
                                href={showTeam({
                                    tournament: tournamentId,
                                    registration: side.rosterId,
                                })}
                                className="flex min-h-11 items-center rounded-3xl border border-coal bg-white px-4 py-1.5 leading-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                            >
                                Igrači: {side.name} ({side.players.length})
                            </Link>
                        ))}
                    </div>
                </div>
            )}

            {editable && sheet.correction && (
                <p className="mt-3 shrink-0 rounded-xl bg-league-mist px-4 py-2.5 font-semibold">
                    {sheet.correction}
                </p>
            )}

            {editable && (
                <>
                    <h3 className="mt-3 font-semibold">
                        1. Odaberi gol, žuti ili crveni
                    </h3>
                    <div className="mt-1.5 grid shrink-0 grid-cols-3 gap-2">
                        <ModeButton
                            active={mode === 'goal'}
                            onClick={() => setMode('goal')}
                        >
                            Gol
                        </ModeButton>
                        <ModeButton
                            active={mode === 'yellow'}
                            onClick={() => setMode('yellow')}
                        >
                            <CardMark type="yellow" /> Žuti
                        </ModeButton>
                        <ModeButton
                            active={mode === 'red'}
                            onClick={() => setMode('red')}
                        >
                            <CardMark type="red" /> Crveni
                        </ModeButton>
                    </div>
                    <h3 className="mt-3 font-semibold">2. Odaberi igrača</h3>
                </>
            )}

            <div
                className={cn(
                    'grid grid-cols-2 gap-5 lg:gap-8',
                    editable
                        ? 'mt-1.5'
                        : 'mt-3 rounded-2xl bg-white px-4 py-2 empty:hidden lg:mt-1.5 lg:p-0',
                    editable &&
                        '-mr-3 -ml-1 scroll-slim flex-1 content-start overscroll-contain py-1 pr-1.5 pl-1 tall:min-h-0 tall:overflow-y-auto',
                )}
            >
                {[sheet.home, sheet.away].map((side) =>
                    editable ? (
                        <div
                            key={side.entryId}
                            // The second team has a thin line on its left, between the two teams.
                            className="relative grid min-w-0 grid-cols-1 content-start gap-2 before:absolute before:inset-y-0 before:-left-2.5 before:w-px before:bg-stone first:before:hidden lg:before:-left-4 xl:grid-cols-2"
                        >
                            {side.players.map((player) => (
                                <EntryButton
                                    key={player.id}
                                    disabled={
                                        busy ||
                                        player.red ||
                                        player.out !== null
                                    }
                                    count={player.goals}
                                    onClick={() => pick(side, player)}
                                >
                                    <PlayerName player={player} />
                                </EntryButton>
                            ))}
                            {side.players.length === 0 && (
                                <Link
                                    href={showTeam({
                                        tournament: tournamentId,
                                        registration: side.rosterId,
                                    })}
                                    className="flex min-h-12 items-center rounded-xl px-2 font-semibold text-royal underline outline-none focus-visible:ring-2 focus-visible:ring-coal"
                                >
                                    Upiši igrače ove ekipe
                                </Link>
                            )}
                            {mode === 'goal' && (
                                <>
                                    <EntryButton
                                        disabled={busy}
                                        count={side.ownGoals}
                                        onClick={() =>
                                            addGoal(side, null, true)
                                        }
                                    >
                                        <OtherGoal label="Autogol protivnika" />
                                    </EntryButton>
                                    <EntryButton
                                        disabled={busy}
                                        count={side.unknownGoals}
                                        onClick={() => addGoal(side, null)}
                                    >
                                        <OtherGoal label="Nepoznat strijelac" />
                                    </EntryButton>
                                </>
                            )}
                        </div>
                    ) : (
                        <Summary key={side.entryId} side={side} />
                    ),
                )}
                {editable && (
                    <div className="col-span-2">{notPlayedButton}</div>
                )}
            </div>

            <div
                className={cn(
                    editable
                        ? 'sticky bottom-0 -mx-4 shrink-0 border-t border-rule bg-white px-4 py-3'
                        : 'mt-4',
                )}
            >
                {failed && (
                    <p
                        role="alert"
                        className="mb-3 rounded-xl bg-red-700 px-4 py-3 font-semibold text-white"
                    >
                        Zadnji unos nije spremljen. Provjeri internet, pa
                        pokušaj ponovo.
                    </p>
                )}
                {editable && (
                    <>
                        {sheet.last && (
                            <div className="mb-2 flex items-center justify-between gap-3 text-sm">
                                <p className="truncate text-dim">
                                    Zadnje upisano: {sheet.last}
                                </p>
                                <EntryList
                                    entries={sheet.entries}
                                    busy={busy}
                                    onRemove={({ kind, id }) =>
                                        save(remove(params), { kind, id })
                                    }
                                />
                            </div>
                        )}
                        <div className="grid grid-cols-[8.5rem_1fr] gap-3 lg:grid-cols-[12rem_1fr]">
                            <button
                                type="button"
                                disabled={busy || sheet.seen === 0}
                                onClick={() =>
                                    save(undo(params), { seen: sheet.seen })
                                }
                                className="h-13 cursor-pointer rounded-full border border-coal font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-50"
                            >
                                Poništi zadnje
                            </button>
                            <FinishMatch
                                key={sheet.seen}
                                match={match}
                                score={score}
                                disabled={busy}
                                onFinish={(penalties, fouls) =>
                                    save(finish(params), {
                                        home_penalties: penalties?.[0] ?? null,
                                        away_penalties: penalties?.[1] ?? null,
                                        home_fouls: fouls[0],
                                        away_fouls: fouls[1],
                                        seen: sheet.seen,
                                    })
                                }
                            />
                        </div>
                    </>
                )}
                {canEnterData && sheet.problem && notPlayedButton}
                {canEnterData && !sheet.open && !match.forfeit && (
                    <MatchFouls
                        key={match.fouls.join('-')}
                        match={match}
                        onSave={([home_fouls, away_fouls]) =>
                            save(saveFouls(params), { home_fouls, away_fouls })
                        }
                    />
                )}
                {canEnterData && !sheet.open && (
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => save(reopen(params))}
                        className="h-12 w-full cursor-pointer rounded-full border border-coal px-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:opacity-50"
                    >
                        Ispravi rezultat
                    </button>
                )}
            </div>
        </section>
    );
}

function ModeButton({
    active,
    onClick,
    children,
}: {
    active: boolean;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            aria-pressed={active}
            onClick={onClick}
            className={cn(
                'flex h-12 cursor-pointer items-center justify-center gap-2 rounded-xl border-2 font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal',
                active
                    ? 'border-coal bg-coal text-white'
                    : 'border-stone bg-white',
            )}
        >
            {children}
        </button>
    );
}

function EntryButton({
    disabled,
    count,
    onClick,
    children,
}: {
    disabled: boolean;
    /** Goals already entered. */
    count: number;
    onClick: () => void;
    children: ReactNode;
}) {
    return (
        <button
            type="button"
            disabled={disabled}
            onClick={onClick}
            className={cn(
                'flex min-h-12 cursor-pointer items-center gap-1.5 rounded-xl border px-2 text-left font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default disabled:opacity-60',
                count > 0
                    ? 'border-league bg-league-mist'
                    : 'border-stone bg-white',
            )}
        >
            {children}
            {count > 0 && (
                <span className="flex size-6.5 shrink-0 items-center justify-center rounded-full bg-coal font-bold text-white">
                    {count}
                </span>
            )}
        </button>
    );
}

function OtherGoal({ label }: { label: string }) {
    return (
        <span className="min-w-0 flex-1 pl-1 text-[15px] leading-5">
            {label}
        </span>
    );
}

function PlayerName({ player }: { player: SheetPlayer }) {
    return (
        <>
            <span className="w-6 shrink-0 text-center text-[15px] text-dim xl:w-5">
                {player.number}
            </span>
            <span className="min-w-0 flex-1 text-[17px] leading-5 break-words xl:text-base xl:leading-5">
                {player.name}
            </span>
            {player.out && (
                <span className="shrink-0 text-sm">
                    {player.out === 'yellows' ? 'pauza' : 'kazna'}
                </span>
            )}
            {player.yellow && <CardMark type="yellow" />}
            {player.red && <CardMark type="red" />}
        </>
    );
}

function CardMark({ type }: { type: 'yellow' | 'red' }) {
    return (
        <span
            aria-hidden="true"
            className={cn(
                'h-4 w-3 shrink-0 rounded-xs border',
                type === 'yellow'
                    ? 'border-yellow-700 bg-yellow-400'
                    : 'border-red-700 bg-red-600',
            )}
        />
    );
}

/** Finished match: only the scorers and the cards. */
function Summary({ side }: { side: SheetSide }) {
    const rows = side.players.filter(
        (player) => player.goals > 0 || player.yellow || player.red,
    );
    const others = [
        { label: 'Autogol protivnika', count: side.ownGoals },
        { label: 'Nepoznat strijelac', count: side.unknownGoals },
    ].filter((other) => other.count > 0);

    return (
        <ul className="min-w-0 lg:mt-2">
            {rows.length + others.length === 0 && (
                <li className="flex min-h-9 items-center text-dim">
                    Bez golova i kartona
                </li>
            )}
            {rows.map((player) => (
                <li
                    key={player.id}
                    className="flex min-h-9 items-center gap-2 font-semibold"
                >
                    <span className="min-w-0 flex-1 truncate">
                        {player.name}
                    </span>
                    {player.yellow && <CardMark type="yellow" />}
                    {player.red && <CardMark type="red" />}
                    <span className="w-5 text-right font-bold">
                        {player.goals > 0 && player.goals}
                    </span>
                </li>
            ))}
            {others.map((other) => (
                <li
                    key={other.label}
                    className="flex min-h-9 items-center gap-2 text-dim"
                >
                    <span className="min-w-0 flex-1">{other.label}</span>
                    <span className="font-bold">{other.count}</span>
                </li>
            ))}
        </ul>
    );
}
