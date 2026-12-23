import { Head } from '@inertiajs/react';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { RosterPanel } from '@/components/delegate/roster-panel';
import { Screen } from '@/components/delegate/screen';
import { TeamList } from '@/components/delegate/team-list';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { cn } from '@/lib/utils';
import { index } from '@/routes/delegate/teams';
import { show as showTournament } from '@/routes/delegate/tournaments';
import type { PlayerMatch, Roster, TeamRow } from '@/types/delegate';

type Props = {
    tournament: { id: number; name: string };
    canEnterData: boolean;
    drawn: boolean;
    teams: TeamRow[];
    selected: Roster | null;
    limits: { max: number; fee: number };
    teamMatches: string[];
    playerMatches: PlayerMatch[];
    /** Players with the name of the new player that was just typed. */
    sameName: PlayerMatch[];
};

/** Phone: the list, or the players of the chosen team. Laptop: both side by side. */
export default function TeamsIndex({
    tournament,
    canEnterData,
    drawn,
    teams,
    selected,
    limits,
    teamMatches,
    playerMatches,
    sameName,
}: Props) {
    const teamsEditable = canEnterData && !drawn;

    return (
        <Screen>
            <Head title={selected?.name ?? 'Ekipe'} />
            <DelegateHeader
                title={selected?.name ?? 'Ekipe i igrači'}
                subtitle={tournament.name}
                back={
                    selected
                        ? {
                              href: index(tournament.id),
                              label: 'Nazad na ekipe',
                          }
                        : {
                              href: showTournament(tournament.id),
                              label: 'Nazad na turnir',
                          }
                }
            />

            <TournamentNav tournamentId={tournament.id} current="teams" />

            <main className="mx-auto grid w-full max-w-6xl flex-1 gap-x-12 px-5 pt-4 lg:grid-cols-[2fr_3fr] tall:min-h-0 tall:grid-rows-[minmax(0,1fr)]">
                <div
                    className={cn(
                        'min-w-0 flex-col tall:min-h-0',
                        selected ? 'hidden lg:flex' : 'flex',
                    )}
                >
                    <TeamList
                        tournamentId={tournament.id}
                        teams={teams}
                        selectedId={selected?.id ?? null}
                        editable={teamsEditable}
                        playersEditable={canEnterData}
                        matches={teamMatches}
                    />
                </div>
                <div
                    className={cn(
                        'min-w-0 flex-col tall:min-h-0',
                        selected ? 'flex' : 'hidden lg:flex',
                    )}
                >
                    {selected ? (
                        <RosterPanel
                            tournamentId={tournament.id}
                            roster={selected}
                            limits={limits}
                            matches={playerMatches}
                            sameName={sameName}
                            canEdit={canEnterData}
                            canRemoveTeam={teamsEditable}
                        />
                    ) : (
                        <p className="text-lg text-ink-soft">
                            Odaberi ekipu da vidiš njene igrače.
                        </p>
                    )}
                </div>
            </main>
        </Screen>
    );
}
