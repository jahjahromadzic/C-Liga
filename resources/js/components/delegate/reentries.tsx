import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { TeamButton } from '@/components/delegate/controls';
import { ScrollArea } from '@/components/delegate/screen';
import { useSave } from '@/hooks/use-save';
import { destroy, store } from '@/routes/delegate/reentries';
import type { NamedTeam } from '@/types/delegate';

type Props = {
    tournamentId: number;
    /** Lost their first match and may enter again. */
    eligible: NamedTeam[];
    /** Entered again, not drawn yet. */
    waiting: NamedTeam[];
};

/** Re-entry (dokup): possible until round 2 is drawn. */
export function Reentries({ tournamentId, eligible, waiting }: Props) {
    const { busy, save } = useSave();

    return (
        <ScrollArea>
            <p className="text-ink-soft">
                Ekipa koja je izgubila prvu utakmicu može se jednom ponovo
                prijaviti, dok se ne izvuče 2. krug.
            </p>

            {waiting.length > 0 && (
                <ul className="mt-3 divide-y divide-line">
                    {waiting.map((team) => (
                        <li
                            key={team.id}
                            className="flex min-h-12 items-center justify-between gap-3 text-lg font-semibold"
                        >
                            {team.name}
                            <button
                                type="button"
                                aria-label={`Ukloni dodatnu prijavu: ${team.name}`}
                                onClick={() =>
                                    router.delete(
                                        destroy({
                                            tournament: tournamentId,
                                            registration: team.id,
                                        }),
                                        { preserveScroll: true },
                                    )
                                }
                                className="flex size-11 cursor-pointer items-center justify-center rounded-lg text-ink-soft outline-none hover:bg-league-mist focus-visible:ring-2 focus-visible:ring-navy"
                            >
                                <X className="size-5" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            {eligible.length > 0 && (
                <div className="mt-5">
                    <p className="font-semibold">
                        Pritisni ekipu koja se ponovo prijavljuje
                    </p>
                    <div className="mt-2 flex flex-wrap gap-2">
                        {eligible.map((team) => (
                            <TeamButton
                                key={team.id}
                                onClick={() => {
                                    if (!busy) {
                                        save(
                                            store({
                                                tournament: tournamentId,
                                                registration: team.id,
                                            }),
                                        );
                                    }
                                }}
                            >
                                {team.name}
                            </TeamButton>
                        ))}
                    </div>
                </div>
            )}
        </ScrollArea>
    );
}
