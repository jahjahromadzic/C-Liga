import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import { index as myTournaments } from '@/routes/delegate/tournaments';
import { scorers, table, teams } from '@/routes/league';
import { index as tournaments } from '@/routes/tournaments';

export type Section =
    | 'home'
    | 'tournaments'
    | 'table'
    | 'scorers'
    | 'teams'
    | 'mine';

type MenuItem = { section: Section; label: string; href: string };

const HOME: MenuItem = { section: 'home', label: 'Početna', href: home.url() };
const TABLE: MenuItem = {
    section: 'table',
    label: 'Tabela',
    href: table.url(),
};
const OTHERS: MenuItem[] = [
    { section: 'scorers', label: 'Strijelci', href: scorers.url() },
    { section: 'teams', label: 'Ekipe', href: teams.url() },
];
const TOURNAMENTS: MenuItem = {
    section: 'tournaments',
    label: 'Turniri',
    href: tournaments.url(),
};

/** On a phone the home page is the league table, so the table has no place of its own. */
const GUEST = {
    phone: [HOME, TOURNAMENTS, ...OTHERS],
    laptop: [HOME, TOURNAMENTS, TABLE, ...OTHERS],
};

/** A signed-in delegate: his own tournaments first, and the way back to them from every page. */
const DELEGATE = {
    phone: [
        { section: 'mine', label: 'Turniri', href: myTournaments.url() },
        TABLE,
        ...OTHERS,
    ] satisfies MenuItem[],
    laptop: [
        { section: 'mine', label: 'Moji turniri', href: myTournaments.url() },
        TABLE,
        ...OTHERS,
    ] satisfies MenuItem[],
};

type Props = { section: Section; delegate: boolean };

/** In the header of a laptop page. */
export function LaptopMenu({ section, delegate }: Props) {
    return (
        <nav aria-label="Glavni meni" className="hidden gap-7 lg:flex">
            {(delegate ? DELEGATE : GUEST).laptop.map((item) => (
                <Link
                    key={item.section}
                    href={item.href}
                    aria-current={item.section === section ? 'page' : undefined}
                    className={cn(
                        'flex h-11 items-center font-semibold outline-offset-2 outline-league hover:text-league focus-visible:outline-2',
                        item.section === section && 'text-league',
                    )}
                >
                    {item.label}
                </Link>
            ))}
        </nav>
    );
}

/** At the bottom of the screen on a phone. */
export function PhoneMenu({ section, delegate }: Props) {
    return (
        <nav
            aria-label="Glavni meni"
            className="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-10 mx-auto grid max-w-md grid-cols-4 rounded-full bg-coal p-1.5 lg:hidden"
        >
            {(delegate ? DELEGATE : GUEST).phone.map((item) => {
                const active =
                    item.section === section ||
                    (item.section === 'home' && section === 'table');

                return (
                    <Link
                        key={item.section}
                        href={item.href}
                        aria-current={active ? 'page' : undefined}
                        className={cn(
                            'flex h-11.5 items-center justify-center rounded-full text-[0.9375rem] font-bold outline-offset-2 outline-white focus-visible:outline-2',
                            active ? 'bg-league text-coal' : 'text-white',
                        )}
                    >
                        {item.label}
                    </Link>
                );
            })}
        </nav>
    );
}
