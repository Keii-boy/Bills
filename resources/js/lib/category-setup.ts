/** One suggested starter category, as offered by the server. Only its key is ever sent back. */
export type CategorySuggestion = { key: string; name: string; added: boolean };

/** The ticked keys after one checkbox changes: each key at most once, in the order they were ticked. */
export function toggleSuggestion(ticked: readonly string[], key: string, checked: boolean): string[] {
    const without = ticked.filter((existing) => existing !== key);

    return checked ? [...without, key] : without;
}
