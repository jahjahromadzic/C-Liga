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
    matchMinutes: number;
    organizer: string | null;
    organizerPhone: string | null;
    teamCount: number;
};
