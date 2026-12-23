import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { Choice, ConfirmButton } from '@/components/delegate/controls';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { DrawnRounds } from '@/components/delegate/drawn-rounds';
import { FinalsPairs } from '@/components/delegate/finals-pairs';
import { GroupTables } from '@/components/delegate/group-tables';
import { GroupsDraw } from '@/components/delegate/groups-draw';
import { PairsDraw } from '@/components/delegate/pairs-draw';
import { Reentries } from '@/components/delegate/reentries';
import {
    BottomBar,
    Screen,
    ScreenMain,
    ScrollArea,
    Tabs,
} from '@/components/delegate/screen';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { useSave } from '@/hooks/use-save';
import { undo as undoDraw } from '@/routes/delegate/draw';
import { show as showTournament } from '@/routes/delegate/tournaments';
import type {
    DrawnRound,
    FinalsState,
    GroupTable,
    NamedTeam,
    NextDraw,
    UndoableDraw,
} from '@/types/delegate';

type Props = {
    tournament: { id: number; name: string };
    canEnterData: boolean;
    draw: NextDraw;
    finals: FinalsState | null;
    reentries: { eligible: NamedTeam[]; waiting: NamedTeam[] };
    groups: GroupTable[];
    rounds: DrawnRound[];
    undo: UndoableDraw | null;
};

type View = 'draw' | 'reentry' | 'pairs' | 'groups';

export default function DrawIndex(props: Props) {
    const { tournament, rounds, groups } = props;
    const drawn = rounds.reduce((sum, round) => sum + round.matches.length, 0);

    return (
        <Screen>
            <Head title="Žrijeb" />
            <DelegateHeader
                title="Žrijeb"
                subtitle={tournament.name}
                back={{
                    href: showTournament(tournament.id),
                    label: 'Nazad na turnir',
                }}
            />
            <TournamentNav tournamentId={tournament.id} current="draw" />
            <ScreenMain>
                {/* After every draw it opens on what was just drawn. */}
                <Views key={`${drawn}-${groups.length}`} {...props} />
            </ScreenMain>
        </Screen>
    );
}

function Views({
    tournament,
    canEnterData,
    draw,
    finals,
    reentries,
    groups,
    rounds,
    undo,
}: Props) {
    const canDraw = finals
        ? !finals.drawn || (canEnterData && finals.next !== null)
        : canEnterData && (draw.stage === 'first' || draw.stage === 'next');
    const canReenter =
        canEnterData &&
        reentries.eligible.length + reentries.waiting.length > 0;
    const undecided = groups.some(
        (group) => group.tie.length > 0 && !group.decided,
    );

    const views: { key: View; label: string; shown: boolean }[] = [
        { key: 'draw', label: 'Izvlačenje', shown: canDraw },
        { key: 'reentry', label: 'Dokup', shown: canReenter },
        { key: 'pairs', label: 'Parovi', shown: rounds.length > 0 },
        { key: 'groups', label: 'Grupe', shown: groups.length > 0 },
    ];
    const shown = views.filter((view) => view.shown);

    const [chosen, setChosen] = useState<View | null>(
        (typeof window !== 'undefined' && window.location.hash === '#grupe') ||
            undecided
            ? 'groups'
            : null,
    );
    const view =
        shown.find((item) => item.key === chosen)?.key ?? shown[0]?.key ?? null;

    const message = finals
        ? finals.message
        : draw.stage === 'waiting'
          ? draw.message
          : null;

    return (
        <>
            {shown.length > 1 && view && (
                <Tabs
                    label="Dijelovi žrijeba"
                    tabs={shown}
                    current={view}
                    onChange={setChosen}
                />
            )}

            {canEnterData && message && view !== 'draw' && (
                <p className="mb-3 shrink-0 rounded-xl bg-league-mist px-4 py-2.5 font-semibold">
                    {message}
                </p>
            )}

            {view === 'draw' &&
                (finals ? (
                    <FinalsPairs
                        tournamentId={tournament.id}
                        finals={finals}
                        canEnterData={canEnterData}
                    />
                ) : (
                    <Draw
                        tournamentId={tournament.id}
                        draw={draw}
                        reentryPossible={reentries.eligible.length > 0}
                    />
                ))}
            {view === 'reentry' && (
                <Reentries tournamentId={tournament.id} {...reentries} />
            )}
            {view === 'pairs' && (
                <ScrollArea>
                    <DrawnRounds rounds={rounds} />
                </ScrollArea>
            )}
            {view === 'groups' && (
                <ScrollArea>
                    <GroupTables
                        tournamentId={tournament.id}
                        groups={groups}
                        canEnterData={canEnterData}
                    />
                </ScrollArea>
            )}
            {undo && view === (undo.groups ? 'groups' : 'pairs') && (
                <RepeatDraw tournamentId={tournament.id} undo={undo} />
            )}
        </>
    );
}

/** Until the first match of the last draw starts. */
function RepeatDraw({
    tournamentId,
    undo,
}: {
    tournamentId: number;
    undo: UndoableDraw;
}) {
    const { busy, save } = useSave();

    return (
        <BottomBar>
            <ConfirmButton
                quiet
                disabled={busy}
                question={`Ponoviti žrijeb: ${undo.title}?`}
                detail={`Briše se ovaj žrijeb i njegov raspored (utakmica: ${undo.matches}). Raniji rezultati i igrači ostaju. Poslije toga izvučeš ponovo.`}
                confirmLabel="Da, ponovi"
                onConfirm={() => save(undoDraw(tournamentId))}
            >
                Ponovi žrijeb ({undo.title})
            </ConfirmButton>
        </BottomBar>
    );
}

function Draw({
    tournamentId,
    draw,
    reentryPossible,
}: {
    tournamentId: number;
    draw: NextDraw;
    reentryPossible: boolean;
}) {
    const [system, setSystem] = useState<'knockout' | 'groups'>('knockout');

    return (
        <>
            <div className="flex shrink-0 items-baseline justify-between gap-4">
                <h2 className="text-xl font-bold">{draw.title}</h2>
                <span className="shrink-0 text-dim">
                    Ekipa: {draw.teams.length}
                </span>
            </div>
            {reentryPossible && (
                <p className="mt-1 shrink-0 text-dim">
                    Ako neko uzima dokup, prijavi ga prije izvlačenja, u dijelu
                    Dokup.
                </p>
            )}

            {draw.stage === 'first' && draw.teams.length >= 4 && (
                <div className="mt-3 shrink-0">
                    <Choice
                        label="Kako se igra turnir?"
                        options={[
                            { value: 'knockout', label: 'Kup' },
                            { value: 'groups', label: 'Grupe pa kup' },
                        ]}
                        value={system}
                        onChange={setSystem}
                    />
                </div>
            )}

            {draw.stage === 'next' || system === 'knockout' ? (
                <PairsDraw
                    // Starts again when the teams change (e.g. a re-entry).
                    key={draw.teams.map((team) => team.id).join()}
                    tournamentId={tournamentId}
                    teams={draw.teams}
                    isFinal={draw.isFinal}
                    canAddThirdPlace={draw.canAddThirdPlace}
                    canCross={draw.canCross}
                />
            ) : (
                <GroupsDraw tournamentId={tournamentId} teams={draw.teams} />
            )}
        </>
    );
}
