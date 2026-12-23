export type TournamentSummary = {
    id: number;
    name: string;
    location: string;
    dates: string;
    status: 'planned' | 'live' | 'finished';
};

export type MatchSide = {
    teamId: number;
    name: string;
    /** Scorers, as in "Halid Delić 2"; empty until the match is finished. */
    goals: string[];
};

export type PublicMatch = {
    id: number;
    stage: 'group' | 'knockout' | 'third_place' | 'final';
    /** "1. krug", "Četvrtfinale", "Grupa A"... */
    label: string;
    status: 'finished' | 'on_pitch' | 'next' | 'upcoming' | 'cancelled';
    home: MatchSide;
    away: MatchSide;
    /** Only for a finished match. */
    score: [number, number] | null;
    penalties: [number, number] | null;
    winner: 'home' | 'away' | null;
    forfeit: boolean;
};

export type Bye = { label: string; name: string };

export type GroupTable = {
    name: string;
    /** How many teams go through. */
    advance: number;
    rows: {
        teamId: number;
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
};

export type Scorer = {
    id: number;
    rank: number;
    name: string;
    /** At one tournament; in a season only for players with the same name. */
    team?: string | null;
    goals: number;
};

export type TableRow = {
    teamId: number;
    rank: number;
    name: string;
    tournaments: number;
    points: number;
    /** Goes to the Finale as the table stands now. */
    finals: boolean;
};

export type InfoRow = { label: string; value: string };

export type TournamentWithMatches = {
    tournament: TournamentSummary;
    matches: PublicMatch[];
};

export type UpcomingTournament = {
    tournament: TournamentSummary;
    teamIds: number[];
};

export type SearchResults = {
    text: string;
    tournaments: TournamentSummary[];
    teams: { id: number; name: string; rank: number | null; points: number }[];
    players: { id: number; name: string; team: string; goals: number }[];
};
