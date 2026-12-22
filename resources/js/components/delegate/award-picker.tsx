import { X } from 'lucide-react';
import { useState } from 'react';
import type { AwardOption } from '@/types/delegate';

type Props = {
    id: string;
    label: string;
    placeholder: string;
    options: AwardOption[];
    value: number | null;
    disabled: boolean;
    onChange: (id: number | null) => void;
};

const MAX_SHOWN = 6;

/** "Ćehić" is found by typing "cehic" too. */
function plain(text: string): string {
    return text
        .toLowerCase()
        .replaceAll('đ', 'd')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
}

/** Choose one player or team: type the beginning of a name and tap it. */
export function AwardPicker({
    id,
    label,
    placeholder,
    options,
    value,
    disabled,
    onChange,
}: Props) {
    const [query, setQuery] = useState('');

    const chosen = options.find((option) => option.id === value);
    const search = plain(query.trim());
    const found =
        search === ''
            ? []
            : options.filter((option) =>
                  plain(option.name)
                      .split(' ')
                      .some((_, i, words) =>
                          words.slice(i).join(' ').startsWith(search),
                      ),
              );

    if (chosen) {
        return (
            <div>
                <p className="font-semibold">{label}</p>
                <div className="mt-1.5 flex min-h-12 items-center gap-3 rounded-lg bg-league-mist pl-3.5">
                    <span className="min-w-0 flex-1 text-lg font-bold">
                        {chosen.name}
                        {chosen.detail && (
                            <span className="ml-2 text-base font-normal text-ink-soft">
                                {chosen.detail}
                            </span>
                        )}
                    </span>
                    {!disabled && (
                        <button
                            type="button"
                            aria-label={`Ukloni: ${label}`}
                            onClick={() => onChange(null)}
                            className="flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-lg text-ink-soft outline-none focus-visible:ring-2 focus-visible:ring-navy"
                        >
                            <X className="size-5" />
                        </button>
                    )}
                </div>
            </div>
        );
    }

    return (
        <div>
            <label htmlFor={id} className="font-semibold">
                {label}
            </label>
            {disabled ? (
                <p className="mt-1 text-ink-soft">Nije upisano</p>
            ) : (
                <input
                    id={id}
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    placeholder={placeholder}
                    autoComplete="off"
                    className="mt-1.5 h-12 w-full rounded-lg border border-ink-soft/60 px-3.5 text-lg outline-none focus-visible:ring-2 focus-visible:ring-navy"
                />
            )}
            {search !== '' && (
                <div className="mt-2 overflow-hidden rounded-lg border border-line">
                    {found.slice(0, MAX_SHOWN).map((option) => (
                        <button
                            key={option.id}
                            type="button"
                            onClick={() => {
                                setQuery('');
                                onChange(option.id);
                            }}
                            className="flex min-h-12 w-full cursor-pointer items-center justify-between gap-4 border-b border-line px-3.5 text-left outline-none last:border-b-0 hover:bg-league-mist focus-visible:bg-league-mist"
                        >
                            <span className="text-lg font-semibold">
                                {option.name}
                            </span>
                            <span className="text-sm text-ink-soft">
                                {option.detail}
                            </span>
                        </button>
                    ))}
                    {found.length === 0 && (
                        <p className="px-3.5 py-3 text-ink-soft">
                            Nema na ovom turniru.
                        </p>
                    )}
                    {found.length > MAX_SHOWN && (
                        <p className="px-3.5 py-2 text-sm text-ink-soft">
                            Upiši još slova, ima ih {found.length}.
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
