import { useEffect, useState } from 'react';

function readIds(storageKey: string): number[] {
    try {
        const ids = JSON.parse(sessionStorage.getItem(storageKey) || '[]');

        return Array.isArray(ids) ? ids.filter(Number.isInteger) : [];
    } catch {
        return [];
    }
}

/**
 * Selected row ids that survive pagination, Inertia visits and a page refresh.
 * sessionStorage: kept per browser tab and gone when the tab closes, so an old
 * selection cannot end up in an export days later.
 */
export function usePersistentSelection(storageKey: string) {
    const [ids, setIds] = useState<number[]>(() => readIds(storageKey));

    useEffect(() => {
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(ids));
        } catch {
            // Storage is blocked or full: the selection still works until the page is left
        }
    }, [storageKey, ids]);

    const selected = new Set(ids);

    return {
        ids,
        has: (id: number) => selected.has(id),
        toggle: (rowIds: number[], checked: boolean) =>
            setIds((prev) => (checked ? [...new Set([...prev, ...rowIds])] : prev.filter((id) => !rowIds.includes(id)))),
        clear: () => setIds([]),
    };
}
