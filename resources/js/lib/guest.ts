import type { PublicMatch } from '@/types/guest';

/** Lower case without č, ć, š, ž and đ, so "saric" finds "Šarić". */
export function plain(text: string): string {
    return text
        .toLowerCase()
        .normalize('NFD')
        .replace(/\p{M}/gu, '')
        .replace(/đ/g, 'd')
        .trim();
}

export function matchesSearch(search: string, ...texts: string[]): boolean {
    return texts.some((text) => plain(text).includes(plain(search)));
}

/** "1 ekipa", "2 ekipe", "5 ekipa", "21 ekipa". */
export function count(
    amount: number,
    one: string,
    few: string,
    many: string,
): string {
    const last = amount % 10;
    const teen = amount % 100 >= 11 && amount % 100 <= 14;

    if (!teen && last === 1) {
        return `${amount} ${one}`;
    }

    return !teen && last >= 2 && last <= 4
        ? `${amount} ${few}`
        : `${amount} ${many}`;
}

export const isWaiting = (match: PublicMatch): boolean =>
    match.status === 'on_pitch' ||
    match.status === 'next' ||
    match.status === 'upcoming';

export const playsIn = (match: PublicMatch, teamId: number): boolean =>
    match.home.teamId === teamId || match.away.teamId === teamId;

/** One round (or the group stage) per section, the latest first; in it matches to play, then results. */
export function sections(
    matches: PublicMatch[],
): { title: string; matches: PublicMatch[] }[] {
    const byTitle = new Map<string, PublicMatch[]>();

    for (const match of matches) {
        const title = match.stage === 'group' ? 'Grupna faza' : match.label;
        byTitle.set(title, [...(byTitle.get(title) ?? []), match]);
    }

    return [...byTitle.entries()].reverse().map(([title, list]) => ({
        title,
        matches: [
            ...list.filter(isWaiting),
            ...list.filter((match) => !isWaiting(match)).reverse(),
        ],
    }));
}

/** order: a team that plays sooner comes first, then the ones that played, then the registered ones. */
export type TeamNews = { text: string; order: number };

const ORDER_PLAYED = 1000;
export const ORDER_REGISTERED = 2000;

/** What a fan wants to know first: when his team plays, or how its last match ended. */
export function teamNews(
    teamId: number,
    matches: PublicMatch[],
): TeamNews | null {
    const waiting = matches.filter(isWaiting);
    const index = waiting.findIndex((match) => playsIn(match, teamId));

    if (index !== -1) {
        const match = waiting[index];
        const opponent = (
            match.home.teamId === teamId ? match.away : match.home
        ).name;

        if (match.status === 'on_pitch') {
            return { text: `Na terenu, protiv ${opponent}`, order: index };
        }

        return {
            text:
                match.status === 'next'
                    ? `Igra sljedeću, protiv ${opponent}`
                    : `Protiv ${opponent}, prije toga još ${count(index, 'utakmica', 'utakmice', 'utakmica')}`,
            order: index,
        };
    }

    const last = matches.findLast(
        (match) => match.score !== null && playsIn(match, teamId),
    );

    if (!last?.score) {
        return null;
    }

    const atHome = last.home.teamId === teamId;
    const opponent = (atHome ? last.away : last.home).name;
    const view = ([home, away]: [number, number]) =>
        atHome ? `${home}:${away}` : `${away}:${home}`;
    const penalties = last.penalties ? `, penali ${view(last.penalties)}` : '';
    const result =
        last.winner === null
            ? 'Neriješeno'
            : (last.winner === 'home') === atHome
              ? 'Pobjeda'
              : 'Poraz';

    return {
        text: `${result} ${view(last.score)}${penalties}, protiv ${opponent}`,
        order: ORDER_PLAYED,
    };
}
