import { Link } from '@inertiajs/react';
import { CalendarDays, GitFork, Send, Users } from 'lucide-react';
import { cn } from '@/lib/utils';
import { show as draw } from '@/routes/delegate/draw';
import { index as matches } from '@/routes/delegate/matches';
import { show as submission } from '@/routes/delegate/submission';
import { index as teams } from '@/routes/delegate/teams';

type Props = {
    tournamentId: number;
    current?: 'teams' | 'draw' | 'matches' | 'submission';
};

/** The steps of the tournament day, in order. */
export function TournamentNav({ tournamentId, current }: Props) {
    const steps = [
        {
            key: 'teams',
            label: 'Ekipe',
            icon: Users,
            href: teams(tournamentId),
        },
        {
            key: 'draw',
            label: 'Žrijeb',
            icon: GitFork,
            href: draw(tournamentId),
        },
        {
            key: 'matches',
            label: 'Utakmice',
            icon: CalendarDays,
            href: matches(tournamentId),
        },
        {
            key: 'submission',
            label: 'Predaja',
            icon: Send,
            href: submission(tournamentId),
        },
    ];

    return (
        <nav aria-label="Dijelovi turnira" className="border-b border-line">
            <div className="mx-auto flex w-full max-w-6xl gap-1 px-3 py-1.5 sm:px-5 sm:py-2">
                {steps.map((step) => (
                    <Link
                        key={step.key}
                        href={step.href}
                        aria-current={step.key === current ? 'page' : undefined}
                        className={cn(
                            'flex h-14 flex-1 flex-col items-center justify-center gap-0.5 rounded-lg text-sm font-semibold outline-none focus-visible:ring-2 focus-visible:ring-navy sm:h-11 sm:flex-none sm:flex-row sm:gap-2 sm:px-5 sm:text-base',
                            step.key === current
                                ? 'bg-league-mist text-navy'
                                : 'text-ink-soft hover:bg-league-mist',
                        )}
                    >
                        <step.icon className="size-5" />
                        {step.label}
                    </Link>
                ))}
            </div>
        </nav>
    );
}
