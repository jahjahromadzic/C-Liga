import { useState } from 'react';
import { NumberPair, toFouls, toText } from '@/components/delegate/number-pair';
import type { Fouls } from '@/components/delegate/number-pair';
import type { MatchRow } from '@/types/delegate';

/** Team fouls of a finished match: added later or fixed, saved when the delegate leaves the field. */
export function MatchFouls({
    match,
    onSave,
}: {
    match: MatchRow;
    onSave: (fouls: Fouls) => void;
}) {
    const [text, setText] = useState(toText(match.fouls));

    return (
        <section className="mb-4 rounded-2xl bg-white px-4 py-3 lg:px-0">
            <h3 className="mb-2 font-bold">Prekršaji u utakmici</h3>
            <NumberPair
                id="saved-fouls"
                match={match}
                value={text}
                onChange={setText}
                onBlur={() => {
                    const fouls = toFouls(text);

                    if (fouls.join() !== match.fouls.join()) {
                        onSave(fouls);
                    }
                }}
            />
        </section>
    );
}
