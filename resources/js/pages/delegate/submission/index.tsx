import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { AwardPicker } from '@/components/delegate/award-picker';
import { ConfirmButton } from '@/components/delegate/controls';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import {
    BottomBar,
    Screen,
    ScreenMain,
    ScrollArea,
} from '@/components/delegate/screen';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { useSave } from '@/hooks/use-save';
import { index as matches } from '@/routes/delegate/matches';
import { award, charity, submit } from '@/routes/delegate/submission';
import { show as showTournament } from '@/routes/delegate/tournaments';
import type { AwardName, AwardOption } from '@/types/delegate';

type Props = {
    tournament: { id: number; name: string };
    canEnterData: boolean;
    /** Why it is too early; null when every match is finished. */
    problem: string | null;
    podium: string[];
    /** Teams among which the admin chooses the third one. */
    thirdPlaceOpen: string[];
    players: AwardOption[];
    teams: AwardOption[];
    scorers: { goals: number; players: AwardOption[] };
    awards: Record<AwardName, number | null>;
    charity: number | null;
    missing: string[];
    unpaidRedCards: number;
};

export default function SubmissionIndex(props: Props) {
    const { tournament, canEnterData, problem } = props;

    return (
        <Screen>
            <Head title="Predaja turnira" />
            <DelegateHeader
                title="Predaja turnira"
                subtitle={tournament.name}
                back={{
                    href: showTournament(tournament.id),
                    label: 'Nazad na turnir',
                }}
            />
            <TournamentNav tournamentId={tournament.id} current="submission" />

            <ScreenMain>
                {problem ? (
                    <div className="rounded-lg bg-league-mist px-4 py-4">
                        <p className="text-lg font-semibold">{problem}</p>
                        <Link
                            href={matches(tournament.id)}
                            className="mt-3 flex h-12 items-center justify-center rounded-lg bg-navy px-5 font-bold text-white outline-none focus-visible:ring-2 focus-visible:ring-league"
                        >
                            Idi na utakmice
                        </Link>
                    </div>
                ) : (
                    <>
                        {!canEnterData && (
                            <p className="mb-3 shrink-0 rounded-lg bg-league-mist px-4 py-3 text-lg font-semibold">
                                Turnir je predan adminu.
                            </p>
                        )}
                        <Form {...props} />
                    </>
                )}
            </ScreenMain>
        </Screen>
    );
}

function Form({
    tournament,
    canEnterData,
    podium,
    thirdPlaceOpen,
    players,
    teams,
    scorers,
    awards,
    charity: charityAmount,
    missing,
    unpaidRedCards,
}: Props) {
    const { busy, failed, save } = useSave();

    const choose = (name: AwardName) => (id: number | null) =>
        save(award(tournament.id), { award: name, id });

    const warnings = [
        missing.length > 0 ? `Nije upisano: ${missing.join(', ')}.` : '',
        unpaidRedCards > 0
            ? `Neplaćenih crvenih kartona: ${unpaidRedCards}.`
            : '',
        'Poslije predaje više ne možeš ništa mijenjati.',
    ];

    return (
        <>
            <ScrollArea className="flex flex-col gap-8">
                <section>
                    <h2 className="text-xl font-bold">Konačan poredak</h2>
                    <ol className="mt-1 divide-y divide-line">
                        {podium.map((team, i) => (
                            <PodiumRow key={team} place={i + 1}>
                                <span className="text-lg font-bold">
                                    {team}
                                </span>
                            </PodiumRow>
                        ))}
                        {thirdPlaceOpen.length > 0 && (
                            <PodiumRow place={3}>
                                <span>
                                    {thirdPlaceOpen.join(' ili ')}, odlučuje
                                    admin
                                </span>
                            </PodiumRow>
                        )}
                    </ol>
                </section>

                <section className="flex flex-col gap-5">
                    <h2 className="text-xl font-bold">Najbolji pojedinci</h2>

                    <TopScorer
                        scorers={scorers}
                        value={awards.top_scorer}
                        disabled={!canEnterData || busy}
                        onChange={choose('top_scorer')}
                    />
                    <AwardPicker
                        id="best-player"
                        label="Najbolji igrač"
                        placeholder="Upiši prezime"
                        options={players}
                        value={awards.best_player}
                        disabled={!canEnterData}
                        onChange={choose('best_player')}
                    />
                    <AwardPicker
                        id="best-goalkeeper"
                        label="Najbolji vratar"
                        placeholder="Upiši prezime"
                        options={players}
                        value={awards.best_goalkeeper}
                        disabled={!canEnterData}
                        onChange={choose('best_goalkeeper')}
                    />
                    <AwardPicker
                        id="fair-play"
                        label="Fair play ekipa (ako je izabrana)"
                        placeholder="Upiši naziv ekipe"
                        options={teams}
                        value={awards.fair_play}
                        disabled={!canEnterData}
                        onChange={choose('fair_play')}
                    />
                </section>

                <Charity
                    key={charityAmount}
                    amount={charityAmount}
                    disabled={!canEnterData}
                    onSave={(amount) =>
                        save(charity(tournament.id), { amount })
                    }
                />
            </ScrollArea>
            {canEnterData && (
                <BottomBar>
                    {failed && (
                        <p
                            role="alert"
                            className="mb-3 rounded-lg bg-red-700 px-4 py-3 font-semibold text-white"
                        >
                            Zadnji unos nije spremljen. Provjeri internet, pa
                            pokušaj ponovo.
                        </p>
                    )}

                    <ConfirmButton
                        disabled={busy}
                        question="Predati turnir adminu?"
                        detail={warnings.filter(Boolean).join(' ')}
                        confirmLabel="Predaj"
                        onConfirm={() => save(submit(tournament.id))}
                    >
                        Predaj turnir adminu
                    </ConfirmButton>
                </BottomBar>
            )}
        </>
    );
}

function PodiumRow({
    place,
    children,
}: {
    place: number;
    children: ReactNode;
}) {
    return (
        <li className="flex min-h-12 items-center gap-3">
            <span
                className={
                    place === 1
                        ? 'flex size-8 shrink-0 items-center justify-center rounded-full bg-league font-bold'
                        : 'flex size-8 shrink-0 items-center justify-center rounded-full bg-league-mist font-bold'
                }
            >
                {place}
            </span>
            {children}
        </li>
    );
}

/** Worked out from the goals; a choice only between players who are equal. */
function TopScorer({
    scorers,
    value,
    disabled,
    onChange,
}: {
    scorers: Props['scorers'];
    value: number | null;
    disabled: boolean;
    onChange: (id: number) => void;
}) {
    const [only] = scorers.players;

    return (
        <div>
            <p className="font-semibold">
                Najbolji strijelac
                {scorers.goals > 0 && (
                    <span className="font-normal text-ink-soft">
                        , golova: {scorers.goals}
                    </span>
                )}
            </p>
            {scorers.players.length === 0 && (
                <p className="mt-1 text-ink-soft">
                    Nijedan gol nema upisanog strijelca.
                </p>
            )}
            {scorers.players.length === 1 && (
                <p className="mt-1.5 flex min-h-12 items-center rounded-lg bg-league-mist px-3.5 text-lg font-bold">
                    {only.name}
                    <span className="ml-2 text-base font-normal text-ink-soft">
                        {only.detail}
                    </span>
                </p>
            )}
            {scorers.players.length > 1 && (
                <>
                    <p className="mt-1 text-ink-soft">
                        Isti broj golova. Izaberi onoga ko je dao više golova u
                        završnici, ili je iz bolje plasirane ekipe.
                    </p>
                    <div className="mt-2 flex flex-col gap-2">
                        {scorers.players.map((player) => (
                            <button
                                key={player.id}
                                type="button"
                                disabled={disabled}
                                aria-pressed={player.id === value}
                                onClick={() => onChange(player.id)}
                                className={
                                    player.id === value
                                        ? 'flex min-h-12 cursor-pointer items-center rounded-lg border-2 border-navy bg-navy-soft/40 px-3.5 text-left text-lg font-bold outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:cursor-default'
                                        : 'flex min-h-12 cursor-pointer items-center rounded-lg border-2 border-line px-3.5 text-left text-lg font-bold outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:cursor-default'
                                }
                            >
                                {player.name}
                                <span className="ml-2 text-base font-normal text-ink-soft">
                                    {player.detail}
                                </span>
                            </button>
                        ))}
                    </div>
                </>
            )}
        </div>
    );
}

/** Saved when the delegate leaves the field, like the shirt numbers. */
function Charity({
    amount,
    disabled,
    onSave,
}: {
    amount: number | null;
    disabled: boolean;
    onSave: (amount: number | null) => void;
}) {
    const [text, setText] = useState(
        amount === null ? '' : String(amount).replace('.', ','),
    );
    // "1.600,50" and "1600.50" both mean the same.
    const cleaned = text.includes(',')
        ? text.replaceAll('.', '').replace(',', '.')
        : text.replace(/\.(?=\d{3}(\D|$))/g, '');
    const parsed = cleaned.trim() === '' ? null : Number(cleaned);
    const valid = parsed === null || (parsed >= 0 && parsed <= 9999999);

    return (
        <section>
            <label htmlFor="charity" className="text-xl font-bold">
                C-Duga, prikupljeno (KM)
            </label>
            <input
                id="charity"
                value={text}
                disabled={disabled}
                onChange={(event) => setText(event.target.value)}
                onBlur={() => {
                    if (valid && parsed !== amount) {
                        onSave(parsed);
                    }
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.currentTarget.blur();
                    }
                }}
                inputMode="decimal"
                placeholder="Upiši iznos"
                autoComplete="off"
                className="mt-2 h-12 w-full rounded-lg border border-ink-soft/60 px-3.5 text-lg font-semibold outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:border-line"
            />
            {!valid && (
                <p className="mt-1 font-semibold text-red-700">
                    Upiši samo broj, npr. 701,20.
                </p>
            )}
        </section>
    );
}
