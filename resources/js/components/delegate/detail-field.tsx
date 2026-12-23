import { useState } from 'react';

type Props = {
    id: string;
    label: string;
    placeholder?: string;
    value: string | null;
    disabled: boolean;
    /** When the server refuses the value, call restore to show the saved one again. */
    onSave: (value: string | null, restore: () => void) => void;
};

/** One line of text, saved when the delegate leaves the field. */
export function DetailField({
    id,
    label,
    placeholder,
    value,
    disabled,
    onSave,
}: Props) {
    const [text, setText] = useState(value ?? '');

    return (
        <div>
            <label htmlFor={id} className="font-semibold">
                {label}
            </label>
            <input
                id={id}
                value={text}
                disabled={disabled}
                onChange={(event) => setText(event.target.value)}
                onBlur={() => {
                    const entered = text.trim() || null;

                    if (entered !== value) {
                        onSave(entered, () => setText(value ?? ''));
                    }
                }}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.currentTarget.blur();
                    }
                }}
                placeholder={placeholder}
                maxLength={255}
                autoComplete="off"
                className="mt-1.5 h-12 w-full rounded-xl border border-dim/60 px-3.5 text-lg font-semibold outline-none focus-visible:ring-2 focus-visible:ring-coal disabled:border-rule"
            />
        </div>
    );
}
