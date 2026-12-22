import type { ReactNode } from 'react';

/**
 * Delegate panel (/delegat): always light, league colours, Barlow font.
 * Used on a phone and on a laptop (docs/UI_GUIDELINES.md).
 */
export default function DelegateLayout({ children }: { children: ReactNode }) {
    return (
        <div
            data-panel="delegate"
            className="flex min-h-svh flex-col bg-white font-panel text-ink"
        >
            {children}
        </div>
    );
}
