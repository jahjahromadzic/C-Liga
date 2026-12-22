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
    teamCount: number;
};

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
    name: string;
    canCopy: boolean;
    players: RosterPlayer[];
};

export type PlayerMatch = {
    id: number;
    name: string;
    lastTeam: string | null;
    taken: boolean;
};

export type DrawTeam = { id: number; name: string; hadBye: boolean };

export type NextDraw = {
    /** first: also choose the system; next: a knockout round; waiting: see message; done: final drawn */
    stage: 'first' | 'next' | 'waiting' | 'done';
    message: string | null;
    title: string;
    teams: DrawTeam[];
    canAddThirdPlace: boolean;
    canCross: boolean;
};

export type DrawnGroup = { name: string; advance: number; teams: string[] };

export type DrawnRound = {
    title: string;
    matches: { home: string; away: string | null }[];
};
