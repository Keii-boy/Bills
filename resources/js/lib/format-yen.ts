const yenFormatter = new Intl.NumberFormat('en-JP', { style: 'currency', currency: 'JPY' });

export function formatYen(amount: string): string {
    return yenFormatter.format(BigInt(amount));
}

/** A positive whole-yen string shown with the direction of the money: "+¥2,000" for income, "-¥1,200" for an expense. */
export function formatSignedYen(type: 'income' | 'expense', amount: string): string {
    return type === 'income' ? `+${formatYen(amount)}` : formatYen(`-${amount}`);
}
