import { useCallback, useMemo, useSyncExternalStore } from 'react';
import { toast } from 'sonner';

export type MyTeam = { id: number; name: string };

const KEY = 'my-team';
const MAX_TEAMS = 3;
const CHANGED = 'my-team-changed';

function read(): string | null {
    try {
        return window.localStorage.getItem(KEY);
    } catch {
        return null; // private mode or blocked storage
    }
}

function subscribe(onChange: () => void): () => void {
    window.addEventListener('storage', onChange);
    window.addEventListener(CHANGED, onChange);

    return () => {
        window.removeEventListener('storage', onChange);
        window.removeEventListener(CHANGED, onChange);
    };
}

function isTeam(value: unknown): value is MyTeam {
    const team = value as Partial<MyTeam> | null;

    return typeof team?.id === 'number' && typeof team.name === 'string';
}

function parse(saved: string | null): MyTeam[] {
    try {
        // Until now one team was saved, not a list.
        return [JSON.parse(saved ?? '[]') as unknown].flat().filter(isTeam);
    } catch {
        return [];
    }
}

/** The teams a guest follows, remembered on his phone; no account is needed. */
export function useMyTeams() {
    const saved = useSyncExternalStore(subscribe, read, () => null);
    const teams = useMemo(() => parse(saved), [saved]);

    const toggle = useCallback((team: MyTeam) => {
        const current = parse(read());
        const others = current.filter((row) => row.id !== team.id);

        if (others.length === current.length && current.length >= MAX_TEAMS) {
            toast.error(
                `Možeš pratiti najviše ${MAX_TEAMS} ekipe. Prvo skini jednu.`,
            );

            return;
        }

        const next =
            others.length < current.length
                ? others
                : [...current, { id: team.id, name: team.name }];

        try {
            window.localStorage.setItem(KEY, JSON.stringify(next));
        } catch {
            return;
        }

        window.dispatchEvent(new Event(CHANGED));
    }, []);

    return { teams, toggle };
}
