import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { index as charges } from '@/routes/delegate/charges';
import { show as draw } from '@/routes/delegate/draw';
import { index as matches } from '@/routes/delegate/matches';
import { show as submission } from '@/routes/delegate/submission';
import { index as teams } from '@/routes/delegate/teams';

type Props = {
    tournamentId: number;
    current?: 'teams' | 'draw' | 'matches' | 'charges' | 'submission';
};

/** The steps of the tournament day, in order. */
export function TournamentNav({ tournamentId, current }: Props) {
    const steps = [
        {
            key: 'teams',
            label: 'Ekipe',
            href: teams(tournamentId),
        },
        {
            key: 'draw',
            label: 'Žrijeb',
            href: draw(tournamentId),
        },
        {
            key: 'matches',
            label: 'Utakmice',
            href: matches(tournamentId),
        },
        {
            key: 'charges',
            label: 'Uplate',
            href: charges(tournamentId),
        },
        {
            key: 'submission',
            label: 'Predaja',
            href: submission(tournamentId),
        },
    ];

    return (
        <nav aria-label="Dijelovi turnira" className="-mt-px shrink-0 bg-coal">
            <div className="mx-auto grid w-full max-w-7xl grid-cols-5 px-2 lg:flex lg:gap-4 lg:px-6">
                {steps.map((step) => (
                    <Link
                        key={step.key}
                        href={step.href}
                        aria-current={step.key === current ? 'page' : undefined}
                        className={cn(
                            'flex h-12 items-center justify-center border-b-4 text-sm font-semibold -outline-offset-2 outline-league focus-visible:outline-2 sm:text-[0.9375rem] lg:px-3',
                            step.key === current
                                ? 'border-league text-white'
                                : 'border-transparent text-white/75 hover:text-white',
                        )}
                    >
                        {step.label}
                    </Link>
                ))}
            </div>
        </nav>
    );
}
