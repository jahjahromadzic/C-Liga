import { Head, Link } from '@inertiajs/react';
import { Search, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { home, login } from '@/routes';
import { scorers, table, teams } from '@/routes/league';
import { index as tournaments } from '@/routes/tournaments';

type Section = 'home' | 'tournaments' | 'table' | 'scorers' | 'teams';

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
const PHONE_MENU = [HOME, TOURNAMENTS, ...OTHERS];
const LAPTOP_MENU = [HOME, TOURNAMENTS, TABLE, ...OTHERS];

type Props = {
    section: Section;
    title: string;
    subtitle?: string;
    /** On the right of the title: status or the season. */
    aside?: ReactNode;
    search?: { value: string; onChange: (value: string) => void; hint: string };
    /** Tabs at the bottom of the header. */
    tabs?: ReactNode;
    /** Changes with the tab, so a new tab starts from the top. */
    view?: string;
    /** One list on the whole page: only that list scrolls, on a phone too. */
    single?: boolean;
    children: ReactNode;
};

/**
 * Frame of every public page: title, search under it, and the menu (at the bottom of the
 * screen on a phone, at the top on a laptop). They stay in place, only the lists scroll; the
 * whole page scrolls just on very low screens.
 */
export function GuestPage({
    section,
    title,
    subtitle,
    aside,
    search,
    tabs,
    view,
    single = false,
    children,
}: Props) {
    return (
        <div
            data-panel="public"
            className="flex min-h-svh flex-col bg-fog font-guest text-coal tall:h-dvh tall:overflow-hidden"
        >
            <Head title={title} />
            <header className="shrink-0 bg-coal text-white">
                <div className="mx-auto grid max-w-7xl grid-cols-[auto_1fr_auto] items-center gap-x-3 gap-y-3.5 px-4 pt-4 lg:grid-cols-[auto_1fr_20rem] lg:gap-x-7 lg:px-8">
                    <Link
                        href={home()}
                        aria-label="Početna"
                        className="flex items-center gap-3 rounded-full outline-offset-2 outline-league focus-visible:outline-2"
                    >
                        <img
                            src="/images/c-liga-logo-round.png"
                            alt="Malonogometna C-Liga"
                            className="size-13"
                        />
                        <span className="hidden text-xl font-extrabold lg:block">
                            Malonogometna C-Liga
                        </span>
                    </Link>
                    <nav
                        aria-label="Glavni meni"
                        className="hidden gap-7 lg:flex"
                    >
                        {LAPTOP_MENU.map((item) => (
                            <Link
                                key={item.section}
                                href={item.href}
                                aria-current={
                                    item.section === section
                                        ? 'page'
                                        : undefined
                                }
                                className={cn(
                                    'flex h-11 items-center font-semibold outline-offset-2 outline-league hover:text-league focus-visible:outline-2',
                                    item.section === section && 'text-league',
                                )}
                            >
                                {item.label}
                            </Link>
                        ))}
                    </nav>
                    <div
                        className={cn(
                            'min-w-0 lg:col-span-2 lg:col-start-1 lg:row-start-2 lg:flex lg:items-baseline lg:gap-4',
                            // The name of the league is already next to the logo.
                            section === 'home' && 'lg:sr-only',
                        )}
                    >
                        <h1
                            className={cn(
                                'leading-7 font-extrabold text-balance lg:text-2xl lg:leading-8',
                                section === 'home'
                                    ? 'text-[clamp(1.0625rem,5.1vw,1.375rem)]'
                                    : 'text-[1.375rem]',
                            )}
                        >
                            {title}
                        </h1>
                        {subtitle && (
                            <p className="mt-0.5 text-[0.9375rem] leading-5 text-white/75">
                                {subtitle}
                            </p>
                        )}
                    </div>
                    <div
                        className={cn(
                            'justify-self-end lg:row-start-2',
                            section === 'home' && 'lg:hidden',
                        )}
                    >
                        {aside}
                    </div>
                    {search && (
                        <SearchBox
                            {...search}
                            className="col-span-3 lg:col-span-1 lg:col-start-3 lg:row-start-1"
                        />
                    )}
                </div>
                <div className="mx-auto max-w-7xl px-2 lg:px-6">
                    {tabs ?? <div className="h-4" />}
                </div>
            </header>

            <main
                key={view}
                scroll-region=""
                className={cn(
                    'relative mx-auto flex w-full max-w-7xl flex-1 flex-col gap-3 px-3 pt-3 pb-24 lg:gap-5 lg:px-8 lg:pt-6 lg:pb-0 tall:min-h-0',
                    single
                        ? 'tall:overflow-hidden'
                        : 'tall:overflow-y-auto lg:tall:overflow-hidden',
                )}
            >
                {children}
                {!single && <Footer className="lg:hidden" />}
            </main>
            <Footer className="hidden lg:block" />

            <nav
                aria-label="Glavni meni"
                className="fixed inset-x-3 bottom-[max(0.75rem,env(safe-area-inset-bottom))] z-10 mx-auto grid max-w-md grid-cols-4 rounded-full bg-coal p-1.5 lg:hidden"
            >
                {PHONE_MENU.map((item) => {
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
        </div>
    );
}

function Footer({ className }: { className: string }) {
    return (
        <footer
            className={cn(
                'shrink-0 px-4 py-1 text-center text-sm text-dim',
                className,
            )}
        >
            Udruženje „C-Liga“ Cazin
            <Link
                href={login()}
                className="ml-3 inline-flex h-11 items-center font-semibold underline outline-offset-2 outline-coal focus-visible:outline-2"
            >
                Prijava za delegate
            </Link>
        </footer>
    );
}

function SearchBox({
    value,
    onChange,
    hint,
    className,
}: {
    value: string;
    onChange: (value: string) => void;
    hint: string;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex h-11.5 items-center gap-2.5 rounded-xl bg-white pl-3.5 text-coal outline-offset-2 outline-league focus-within:outline-2',
                className,
            )}
        >
            <Search aria-hidden className="size-5 shrink-0" />
            <input
                type="text"
                inputMode="search"
                enterKeyHint="search"
                autoComplete="off"
                value={value}
                onChange={(event) => onChange(event.target.value)}
                placeholder={hint}
                aria-label={hint}
                className="h-full min-w-0 flex-1 bg-transparent outline-none placeholder:text-dim"
            />
            {value !== '' && (
                <button
                    type="button"
                    aria-label="Obriši pretragu"
                    onClick={() => onChange('')}
                    className="flex size-11 cursor-pointer items-center justify-center rounded-xl outline-coal focus-visible:outline-2"
                >
                    <X aria-hidden className="size-5" />
                </button>
            )}
        </div>
    );
}

/** Other seasons, when there is more than one. */
export function SeasonPicker({
    season,
    years,
    onPick,
}: {
    season: number | null;
    years: number[];
    onPick: (year: number) => void;
}) {
    if (season === null) {
        return null;
    }

    if (years.length < 2) {
        return <span className="font-semibold">{season}.</span>;
    }

    return (
        <select
            aria-label="Sezona"
            value={season}
            onChange={(event) => onPick(Number(event.target.value))}
            className="h-11 cursor-pointer rounded-xl border border-white/40 bg-coal px-3 font-semibold outline-offset-2 outline-league focus-visible:outline-2"
        >
            {years.map((year) => (
                <option key={year} value={year}>
                    {year}.
                </option>
            ))}
        </select>
    );
}
