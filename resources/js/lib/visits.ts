import { router } from '@inertiajs/react';

const KEY = 'c-liga:visits';

/** Pages opened in this tab, the current one last. Kept through a reload of the page. */
const read = (): string[] => {
    try {
        return JSON.parse(sessionStorage.getItem(KEY) ?? '[]') as string[];
    } catch {
        return [];
    }
};

/** Remembers the way through the site, so that "Nazad" leads to where the visitor came from. */
export function trackVisits(): void {
    router.on('navigate', (event) => {
        const path = event.detail.page.url.split(/[?#]/)[0];
        const visits = read();

        if (visits.at(-1) === path) {
            return;
        }

        if (visits.at(-2) === path) {
            visits.pop();
        } else {
            visits.push(path);
        }

        try {
            sessionStorage.setItem(KEY, JSON.stringify(visits.slice(-50)));
        } catch {
            // Without storage "Nazad" goes to the page one level up.
        }
    });
}

/** Whether the visitor came to this page from another page of the site. */
export const cameFromSite = (): boolean => read().length > 1;
