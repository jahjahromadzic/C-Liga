import { Head } from '@inertiajs/react';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { RosterPanel } from '@/components/delegate/roster-panel';
import { cardClass, Screen } from '@/components/delegate/screen';
import { TeamList } from '@/components/delegate/team-list';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { cn } from '@/lib/utils';
import { index } from '@/routes/delegate/teams';
import { show as showTournament } from '@/routes/delegate/tournaments';
import type {
    PlayerMatch,
    Roster,
    SimilarTeam,
    TeamRow,
} from '@/types/delegate';

type Props = {
    tournament: { id: number; name: string };
    canEnterData: boolean;
    drawn: boolean;
    /** The teams come from the league table and are not entered here. */
    finals: boolean;
    teams: TeamRow[];
    selected: Roster | null;
    limits: { max: number; fee: number };
    teamMatches: string[];
    playerMatches: PlayerMatch[];
    /** Players with the name of the new player that was just typed. */
    sameName: PlayerMatch[];
    /** Teams of the league whose name looks like the one that was just typed. */
    similarTeams: SimilarTeam[];
};

/** Phone: the list, or the players of the chosen team. Laptop: both side by side. */
export default function TeamsIndex({
    tournament,
    canEnterData,
    drawn,
    finals,
    teams,
    selected,
    limits,
    teamMatches,
    playerMatches,
    sameName,
    similarTeams,
}: Props) {
    const teamsEditable = canEnterData && !drawn && !finals;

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

            <main className="mx-auto grid w-full max-w-7xl flex-1 gap-5 p-3 lg:grid-cols-[2fr_3fr] lg:px-8 lg:py-6 tall:min-h-0 tall:grid-rows-[minmax(0,1fr)]">
                <div className={cn(cardClass, selected && 'hidden lg:flex')}>
                    <TeamList
                        tournamentId={tournament.id}
                        teams={teams}
                        selectedId={selected?.id ?? null}
                        editable={teamsEditable}
                        fromTable={finals && !drawn}
                        playersEditable={canEnterData}
                        matches={teamMatches}
                        similar={similarTeams}
                    />
                </div>
                <div className={cn(cardClass, !selected && 'hidden lg:flex')}>
                    {selected ? (
                        <RosterPanel
                            tournamentId={tournament.id}
                            roster={selected}
                            limits={limits}
                            matches={playerMatches}
                            sameName={sameName}
                            canEdit={canEnterData}
                            canRemoveTeam={teamsEditable}
                            drawn={drawn}
                        />
                    ) : (
                        <p className="text-lg text-dim">
                            Odaberi ekipu da vidiš njene igrače.
                        </p>
                    )}
                </div>
            </main>
        </Screen>
    );
}
