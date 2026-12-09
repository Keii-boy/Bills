const yenFormatter = new Intl.NumberFormat('en-JP', { style: 'currency', currency: 'JPY' });

export function formatYen(amount: string): string {
    return yenFormatter.format(BigInt(amount));
}

/** A positive whole-yen string shown with the direction of the money: "+¥2,000" for income, "-¥1,200" for an expense. */
export function formatSignedYen(type: 'income' | 'expense', amount: string): string {
    return type === 'income' ? `+${formatYen(amount)}` : formatYen(`-${amount}`);
}

/** What deleting a transaction does to its account's balance, in words. */
export function describeDeletion(type: 'income' | 'expense', amount: string): string {
    const yen = formatYen(amount);

    return type === 'income'
        ? `Deleting this ${yen} income lowers the balance by ${yen}.`
        : `Deleting this ${yen} expense raises the balance by ${yen}.`;
}
