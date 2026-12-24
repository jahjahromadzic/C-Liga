import { ConfirmButton } from '@/components/delegate/controls';
import { BottomBar, ScrollArea } from '@/components/delegate/screen';
import { useSave } from '@/hooks/use-save';
import { pairs, teams, withdraw } from '@/routes/delegate/finals';
import type { FinalsState } from '@/types/delegate';

type Props = {
    tournamentId: number;
    finals: FinalsState;
    canEnterData: boolean;
};

const TEAMS = 6;

/** The Finale: teams and pairs follow the league table, nothing is drawn. */
export function FinalsPairs({ tournamentId, finals, canEnterData }: Props) {
    const { busy, save } = useSave();
    const complete = finals.teams.length === TEAMS;
    // Also when the league table changed after the teams were taken.
    const takeTeams = !finals.drawn && (!complete || finals.next === null);

    return (
        <>
            <ScrollArea className="flex flex-col gap-4">
                <div>
                    <h2 className="text-2xl font-bold">Finale lige</h2>
                    <p className="text-dim">
                        Nema žrijeba. Ekipe i parovi se prave iz tabele lige:
                        predkolo igraju četvrta i peta, te treća i šesta. Prva i
                        druga čekaju u polufinalu.
                    </p>
                </div>

                {finals.teams.length > 0 && (
                    <ol className="divide-y divide-rule">
                        {finals.teams.map((team) => (
                            <li
                                key={team.id}
                                className="flex min-h-12 items-center gap-3"
                            >
                                <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-league-mist font-bold">
                                    {team.seed}
                                </span>
                                <span className="min-w-0 flex-1 text-lg font-semibold">
                                    {team.name}
                                </span>
                                {canEnterData && !finals.drawn && (
                                    <Withdraw
                                        name={team.name}
                                        disabled={busy}
                                        onConfirm={() =>
                                            save(
                                                withdraw({
                                                    tournament: tournamentId,
                                                    registration: team.id,
                                                }),
                                            )
                                        }
                                    />
                                )}
                            </li>
                        ))}
                    </ol>
                )}

                {canEnterData && finals.message && (
                    <p className="rounded-xl bg-league-mist px-4 py-3 text-lg font-semibold">
                        {finals.message}
                    </p>
                )}
            </ScrollArea>
            {canEnterData && (takeTeams || finals.next) && (
                <BottomBar>
                    {takeTeams && (
                        <button
                            type="button"
                            disabled={busy}
                            onClick={() => save(teams(tournamentId))}
                            className="h-13 w-full cursor-pointer rounded-full bg-league px-6 text-lg font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:opacity-50"
                        >
                            Uzmi ekipe iz tabele lige
                        </button>
                    )}
                    {!takeTeams && finals.next && (
                        <ConfirmButton
                            disabled={busy}
                            question={`Napraviti ${finals.next}?`}
                            detail="Možeš ih poništiti dok ne počne prva utakmica."
                            confirmLabel="Napravi"
                            onConfirm={() => save(pairs(tournamentId))}
                        >
                            Napravi {finals.next}
                        </ConfirmButton>
                    )}
                </BottomBar>
            )}
        </>
    );
}

function Withdraw({
    name,
    disabled,
    onConfirm,
}: {
    name: string;
    disabled: boolean;
    onConfirm: () => void;
}) {
    return (
        <div className="w-24 shrink-0">
            <ConfirmButton
                quiet
                disabled={disabled}
                question={`${name} odustaje od Finala?`}
                detail="Ekipe ispod nje idu mjesto gore, a uključuje se sljedeća iz tabele."
                confirmLabel="Da, odustaje"
                onConfirm={onConfirm}
            >
                Odustaje
            </ConfirmButton>
        </div>
    );
}
