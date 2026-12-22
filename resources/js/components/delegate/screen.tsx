import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = { children: ReactNode; className?: string };

/**
 * One screen of the delegate panel: exactly as tall as the window, so the header, the choices
 * and the main button stay in place and only a <ScrollArea> inside it scrolls. On very low
 * windows (a phone on its side) the whole page scrolls as usual.
 */
export function Screen({ children, className }: Props) {
    return (
        <div
            className={cn(
                'flex flex-1 flex-col tall:h-svh tall:flex-none',
                className,
            )}
        >
            {children}
        </div>
    );
}

/** Content under the header: one column that fills the rest of the screen. */
export function ScreenMain({ children, className }: Props) {
    return (
        <main
            className={cn(
                'mx-auto flex w-full max-w-2xl flex-1 flex-col px-5 pt-4 tall:min-h-0',
                className,
            )}
        >
            {children}
        </main>
    );
}

/** The part that scrolls (a list of teams, matches, players...). */
export function ScrollArea({ children, className }: Props) {
    return (
        <div
            className={cn(
                '-mr-3 -ml-1 scroll-slim min-w-0 flex-1 overscroll-contain pt-1 pr-1.5 pb-6 pl-1 tall:min-h-0 tall:overflow-y-auto',
                className,
            )}
        >
            {children}
        </div>
    );
}

/** The main button, always at the bottom. */
export function BottomBar({ children, className }: Props) {
    return (
        <div
            className={cn(
                'sticky bottom-0 -mx-5 shrink-0 border-t border-line bg-white px-5 py-3',
                className,
            )}
        >
            {children}
        </div>
    );
}

type TabsProps<T extends string> = {
    label: string;
    tabs: { key: T; label: string }[];
    current: T;
    onChange: (key: T) => void;
    children?: ReactNode;
};

export const tabClass = (active: boolean) =>
    cn(
        'flex h-11 flex-1 cursor-pointer items-center justify-center border-b-3 px-1 font-semibold whitespace-nowrap outline-none focus-visible:ring-2 focus-visible:ring-navy',
        active
            ? 'border-league text-ink'
            : 'border-transparent text-ink-soft hover:text-ink',
    );

/** Parts of one screen, only one of them shown at a time. */
export function Tabs<T extends string>({
    label,
    tabs,
    current,
    onChange,
    children,
}: TabsProps<T>) {
    return (
        <div
            role="group"
            aria-label={label}
            className="mb-3 flex shrink-0 gap-1 border-b border-line"
        >
            {tabs.map((tab) => (
                <button
                    key={tab.key}
                    type="button"
                    aria-pressed={tab.key === current}
                    onClick={() => onChange(tab.key)}
                    className={tabClass(tab.key === current)}
                >
                    {tab.label}
                </button>
            ))}
            {children}
        </div>
    );
}
