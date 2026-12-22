import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { useState } from 'react';

type Data = Record<string, string | number | boolean | number[] | null>;

/**
 * Saves one entry at a time and tells when it did not reach the server
 * (sports halls often have a weak signal).
 */
export function useSave() {
    const [busy, setBusy] = useState(false);
    const [failed, setFailed] = useState(false);

    const fail = () => {
        setFailed(true);

        return false;
    };

    const save = (target: UrlMethodPair, data: Data = {}) => {
        router.post(target, data, {
            preserveScroll: true,
            onStart: () => {
                setBusy(true);
                setFailed(false);
            },
            onNetworkError: fail,
            onHttpException: fail,
            onFinish: () => setBusy(false),
        });
    };

    return { busy, failed, save };
}
