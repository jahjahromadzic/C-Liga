import { Link } from '@inertiajs/react';
import { GitFork, Users } from 'lucide-react';
import { cn } from '@/lib/utils';
import { show as draw } from '@/routes/delegate/draw';
import { index as teams } from '@/routes/delegate/teams';

type Props = { tournamentId: number; current?: 'teams' | 'draw' };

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
    ];

    return (
        <nav aria-label="Dijelovi turnira" className="border-b border-line">
            <div className="mx-auto flex w-full max-w-5xl gap-1 px-5 py-2">
                {steps.map((step) => (
                    <Link
                        key={step.key}
                        href={step.href}
                        aria-current={step.key === current ? 'page' : undefined}
                        className={cn(
                            'flex h-11 flex-1 items-center justify-center gap-2 rounded-lg px-5 font-semibold outline-none focus-visible:ring-2 focus-visible:ring-navy sm:flex-none',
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
