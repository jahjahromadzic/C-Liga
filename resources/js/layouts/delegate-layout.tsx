import type { ReactNode } from 'react';

/**
 * Delegate panel (/delegat): always light, the look of the public pages.
 * Used on a phone and on a laptop (docs/UI_GUIDELINES.md).
 */
export default function DelegateLayout({ children }: { children: ReactNode }) {
    return (
        <div
            data-panel="delegate"
            className="flex min-h-svh flex-col bg-fog font-guest text-coal"
        >
            {children}
        </div>
    );
}
