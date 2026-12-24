export type TournamentStatus =
    | 'planned'
    | 'in_progress'
    | 'submitted'
    | 'approved';

export type TournamentSummary = {
    id: number;
    name: string;
    location: string;
    dates: string;
    status: TournamentStatus;
    statusLabel: string;
};

export type TournamentDetails = TournamentSummary & {
    format: string;
    organizer: string | null;
    organizerPhone: string | null;
    day: TournamentDay;
};

/** How far the tournament day has come and what the delegate does next. */
export type TournamentDay = {
    teams: number;
    matches: number;
    played: number;
    /** Unpaid fines and fees, older debts of the teams here included. */
    unpaid: number;
    /** null: the Finale, which has no entry fee. */
    entryFees: { paid: number; of: number } | null;
    /** A few matches before and after the one that is played now. */
    schedule: {
        id: number;
        home: string;
        away: string;
        status: MatchRow['status'];
        score: [number, number] | null;
        penalties: [number, number] | null;
    }[];
    /** Teams entered so far; empty once there are matches. */
    entered: { id: number; name: string; players: number }[];
    step: {
        kind: 'teams' | 'draw' | 'start' | 'match' | 'submission';
        label: string;
        title: string;
        /** The two teams, when the step is a match. */
        pair: [string, string] | null;
        action: string;
        matchId: number | null;
    };
};

export type CurrentTournament = TournamentSummary & { day: TournamentDay };

export type TeamRow = {
    id: number;
    name: string;
    playerCount: number;
};

export type RosterPlayer = {
    id: number;
    number: number | null;
    name: string;
    /** Over the free limit: owes the fee. */
    extra: boolean;
};

export type Roster = {
    id: number;
    /** At this tournament, maybe with a sponsor. */
    name: string;
    /** In the league table. */
    leagueName: string;
    /** Added to the name only here. */
    sponsor: string | null;
    /** From another tournament, to offer it again. */
    lastSponsor: string | null;
    canCopy: boolean;
    /** False once the team has played. */
    canRemovePlayers: boolean;
    players: RosterPlayer[];
};

/** A team of the league whose name looks like the one just typed. "here": already at this tournament. */
export type SimilarTeam = { id: number; name: string; here: boolean };

export type PlayerMatch = {
    id: number;
    name: string;
    /** Teams he played for, the last one first: two players may have the same name. */
    teams: string[];
    /** His team at this tournament: he cannot be added to another one. */
    takenBy: string | null;
};

export type DrawTeam = { id: number; name: string; hadBye: boolean };

export type NextDraw = {
    /** first: also choose the system; next: a knockout round; waiting: see message; done: final drawn */
    stage: 'first' | 'next' | 'waiting' | 'done';
    message: string | null;
    title: string;
    teams: DrawTeam[];
    isFinal: boolean;
    canAddThirdPlace: boolean;
    canCross: boolean;
};

export type NamedTeam = { id: number; name: string };

export type GroupTable = {
    id: number;
    name: string;
    /** How many teams go through. */
    advance: number;
    rows: {
        id: number;
        name: string;
        played: number;
        won: number;
        drawn: number;
        lost: number;
        goals: string;
        points: number;
        /** Its matches do not count: it lost one by an awarded result. */
        annulled: boolean;
    }[];
    /** Equal on every rule at the line for going through: the delegate decides. */
    tie: NamedTeam[];
    decided: boolean;
};

export type FinalsState = {
    teams: { id: number; name: string; seed: number }[];
    drawn: boolean;
    /** What can be made now; null: see message. */
    next: string | null;
    message: string | null;
};

export type DrawnRound = {
    title: string;
    matches: { home: string; away: string | null }[];
};

/** The last draw, when it can still be made again. */
export type UndoableDraw = {
    title: string;
    groups: boolean;
    matches: number;
};

export type MatchRow = {
    id: number;
    number: number;
    label: string;
    home: string;
    away: string;
    status: 'finished' | 'on_pitch' | 'next' | 'upcoming' | 'cancelled';
    score: [number, number] | null;
    penalties: [number, number] | null;
    /** Team fouls of the whole match; null when they were not entered. */
    fouls: [number | null, number | null];
    winner: 'home' | 'away' | null;
    forfeit: boolean;
    /** Finished, but opened again to fix goals or cards. Its score is the one being entered. */
    correcting: boolean;
};

export type SheetPlayer = {
    id: number;
    number: number | null;
    name: string;
    goals: number;
    yellow: boolean;
    /** Sent off: a red card or two yellows. */
    red: boolean;
    /** May not play this match: third yellow at the tournament, or an unpaid red card fine. */
    out: 'yellows' | 'fine' | null;
};

export type SheetSide = {
    entryId: number;
    /** Registration whose list of players is used (a re-entry has none of its own). */
    rosterId: number;
    name: string;
    players: SheetPlayer[];
    ownGoals: number;
    unknownGoals: number;
    /** Not at the tournament so far: not coming costs points and a fine. */
    absencePenalty: boolean;
};

export type MatchSheet = {
    id: number;
    open: boolean;
    /** A finished match is being corrected: what has to stay as it is. */
    correction: string | null;
    /** Why the match cannot start yet. */
    problem: string | null;
    /** Unpaid fines to settle before somebody here may play. */
    fines: {
        id: number;
        /** "Crveni karton", "Nedolazak ekipe" */
        type: string;
        /** null: the team owes it. */
        player: string | null;
        team: string;
        amount: number;
    }[];
    /** Penalty for a team that never came. */
    absence: { points: number; fine: number };
    home: SheetSide;
    away: SheetSide;
    /** Number of the last entry on this screen; the server refuses an entry that arrives twice. */
    seen: number;
    last: string | null;
    /** Everything entered, latest first. */
    entries: SheetEntry[];
};

export type SheetEntry = {
    kind: 'goal' | 'card';
    id: number;
    /** "Gol, Alić" */
    text: string;
    team: string;
};

/** A player (detail: his team) or a team that can get an award. */
export type AwardOption = { id: number; name: string; detail: string };

/** Officials and the like, for the Karton turnira. */
export type DetailName =
    | 'organizer_president'
    | 'leader'
    | 'referees'
    | 'timekeeper'
    | 'medical_staff'
    | 'extras';

export type AwardName =
    | 'top_scorer'
    | 'best_player'
    | 'best_goalkeeper'
    | 'fair_play';
