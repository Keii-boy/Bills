export interface ExpenseCategoryTotal {
    /** null for expenses without a category. */
    id: number | null;
    name: string | null;
    archived: boolean;
    /** Exact whole yen as a string. */
    total: string;
    /** The share of the month's expenses in thousandths, rounded down by the server. */
    share_permille: number;
}

export interface MonthlySummary {
    value: string;
    label: string;
    is_current: boolean;
    has_transactions: boolean;
    income: string;
    expenses: string;
    net: string;
    expense_categories: ExpenseCategoryTotal[];
    links: { previous: string | null; next: string | null; current: string | null };
}

/** The smallest bar still drawn for a category with spending, so no row looks empty. In thousandths: 0.5%. */
const MINIMUM_VISIBLE_PERMILLE = 5;

/** The CSS width of a category's bar. A share from the server is clamped to 0.5%–100%. */
export function barWidth(sharePermille: number): string {
    const permille = Math.min(Math.max(Number.isFinite(sharePermille) ? Math.trunc(sharePermille) : 0, MINIMUM_VISIBLE_PERMILLE), 1000);

    return `${permille / 10}%`;
}

/**
 * The sign to show before a formatted net amount. formatYen() already writes "-" for a negative amount, so only a
 * positive net needs "+": "+¥800", "-¥1,200", "¥0".
 */
export function netSign(net: string): '+' | '' {
    return BigInt(net) > 0n ? '+' : '';
}

/** A category row's name as shown: "No category", or "Name (archived)" for an archived one. */
export function categoryLabel(category: Pick<ExpenseCategoryTotal, 'name' | 'archived'>): string {
    if (category.name === null) {
        return 'No category';
    }

    return category.archived ? `${category.name} (archived)` : category.name;
}
