import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { AwardPicker } from '@/components/delegate/award-picker';
import { DelegateHeader } from '@/components/delegate/delegate-header';
import { DetailField } from '@/components/delegate/detail-field';
import {
    BottomBar,
    Screen,
    ScreenMain,
    ScrollArea,
} from '@/components/delegate/screen';
import { SendCard } from '@/components/delegate/send-card';
import { TournamentNav } from '@/components/delegate/tournament-nav';
import { useSave } from '@/hooks/use-save';
import { index as matches } from '@/routes/delegate/matches';
import {
    award,
    card,
    charity,
    detail,
    submit,
} from '@/routes/delegate/submission';
import { show as showTournament } from '@/routes/delegate/tournaments';
import type { AwardName, AwardOption, DetailName } from '@/types/delegate';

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
    details: Record<DetailName, string | null>;
    /** Has to be entered before sending. */
    missing: string[];
    /** Empty, but may stay so. */
    emptyOptional: string[];
    withoutFouls: { count: number; matchId: number | null };
    /** Fines from this tournament that nobody paid yet. */
    unpaid: { count: number; amount: number };
};

const OFFICIALS: { name: DetailName; label: string; placeholder: string }[] = [
    {
        name: 'referees',
        label: 'Suci',
        placeholder: 'Imena, odvojena zarezom',
    },
    {
        name: 'leader',
        label: 'Voditelj turnira',
        placeholder: 'Ime i prezime',
    },
    {
        name: 'timekeeper',
        label: 'Osoba na semaforu',
        placeholder: 'Ime i prezime',
    },
    {
        name: 'organizer_president',
        label: 'Predsjednik organizacionog odbora',
        placeholder: 'Ime i prezime',
    },
    {
        name: 'medical_staff',
        label: 'Sanitet (ako je bio)',
        placeholder: 'Ime i prezime',
    },
    {
        name: 'extras',
        label: 'Dodatni sadržaj (ako je bio)',
        placeholder: 'Npr. vatromet, tombola',
    },
];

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
                    <div className="rounded-xl bg-league-mist px-4 py-4">
                        <p className="text-lg font-semibold">{problem}</p>
                        <Link
                            href={matches(tournament.id)}
                            className="mt-3 flex h-12 items-center justify-center rounded-full bg-league px-5 font-bold text-coal outline-none focus-visible:ring-2 focus-visible:ring-coal"
                        >
                            Idi na utakmice
                        </Link>
                    </div>
                ) : (
                    <>
                        {!canEnterData && (
                            <div className="mb-3 flex shrink-0 flex-wrap items-center justify-between gap-3 rounded-xl bg-league-mist px-4 py-3">
                                <p className="text-lg font-semibold">
                                    Karton je poslan adminu.
                                </p>
                                <a
                                    href={card.url(tournament.id)}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex h-11 items-center rounded-full bg-league px-5 font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal"
                                >
                                    Otvori PDF
                                </a>
                            </div>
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
    details,
    missing,
    emptyOptional,
    withoutFouls,
    unpaid,
}: Props) {
    const { busy, failed, save } = useSave();

    const choose = (name: AwardName) => (id: number | null) =>
        save(award(tournament.id), { award: name, id });

    return (
        <>
            <ScrollArea className="flex flex-col gap-8">
                <section>
                    <h2 className="text-xl font-bold">Konačan poredak</h2>
                    <ol className="mt-1 divide-y divide-rule">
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

                <section className="grid gap-5 lg:grid-cols-2">
                    <h2 className="text-xl font-bold lg:col-span-2">
                        Službena lica
                    </h2>
                    {OFFICIALS.map((field) => (
                        <DetailField
                            key={`${field.name}-${details[field.name]}`}
                            id={field.name}
                            label={field.label}
                            placeholder={field.placeholder}
                            value={details[field.name]}
                            disabled={!canEnterData}
                            onSave={(value) =>
                                save(detail(tournament.id), {
                                    name: field.name,
                                    value,
                                })
                            }
                        />
                    ))}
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
                            className="mb-3 rounded-xl bg-red-700 px-4 py-3 font-semibold text-white"
                        >
                            Zadnji unos nije spremljen. Provjeri internet, pa
                            pokušaj ponovo.
                        </p>
                    )}

                    <div className="flex flex-col gap-1 lg:flex-row-reverse lg:items-center lg:gap-5">
                        <SendCard
                            tournamentId={tournament.id}
                            busy={busy}
                            missing={missing}
                            emptyOptional={emptyOptional}
                            withoutFouls={withoutFouls}
                            unpaid={unpaid}
                            onSend={() => save(submit(tournament.id))}
                        />
                        <a
                            href={card.url(tournament.id)}
                            target="_blank"
                            rel="noreferrer"
                            className="flex h-11 shrink-0 items-center justify-center rounded-full px-4 font-semibold underline outline-none focus-visible:ring-2 focus-visible:ring-coal"
                        >
                            Pogledaj kako izgleda
                        </a>
                    </div>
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
                    <span className="font-normal text-dim">
                        , golova: {scorers.goals}
                    </span>
                )}
            </p>
            {scorers.players.length === 0 && (
                <p className="mt-1 text-dim">
                    Nijedan gol nema upisanog strijelca.
                </p>
            )}
            {scorers.players.length === 1 && (
                <p className="mt-1.5 flex min-h-12 items-center rounded-xl bg-league-mist px-3.5 text-lg font-bold">
                    {only.name}
                    <span className="ml-2 text-base font-normal text-dim">
                        {only.detail}
                    </span>
                </p>
            )}
            {scorers.players.length > 1 && (
                <>
                    <p className="mt-1 text-dim">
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
                                        ? 'flex min-h-12 cursor-pointer items-center rounded-xl border-2 border-coal bg-coal px-3.5 text-left text-lg font-bold text-white outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default'
                                        : 'flex min-h-12 cursor-pointer items-center rounded-xl border-2 border-rule px-3.5 text-left text-lg font-bold outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:cursor-default'
                                }
                            >
                                {player.name}
                                <span className="ml-2 text-base font-normal opacity-75">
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
        amount === null
            ? ''
            : amount
                  .toFixed(Number.isInteger(amount) ? 0 : 2)
                  .replace('.', ','),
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
                placeholder="Ako nije bilo, upiši 0"
                autoComplete="off"
                className="mt-2 h-12 w-full rounded-xl border border-dim/60 px-3.5 text-lg font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:border-rule"
            />
            {!valid && (
                <p className="mt-1 font-semibold text-red-700">
                    Upiši samo broj, npr. 701,20.
                </p>
            )}
        </section>
    );
}
