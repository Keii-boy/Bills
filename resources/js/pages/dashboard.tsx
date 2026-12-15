import AccountBalanceList from '@/components/account-balance-list';
import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatYen } from '@/lib/format-yen';
import { barWidth, categoryLabel, type MonthlySummary, netSign } from '@/lib/monthly-summary';
import { type AccountBalanceLink } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Plus, Wallet } from 'lucide-react';
import { useEffect, useRef } from 'react';

interface DashboardProps {
    total_balance: string;
    accounts: AccountBalanceLink[];
    month: MonthlySummary;
    links: {
        dashboard: string;
        accounts: string;
        create_account: string;
    };
}

/**
 * The month's income, expenses, net and expenses by category (Phase 7). Month links keep the page mounted and its scroll
 * position; after a month change, focus moves to the new month's heading so screen readers read it and keyboard users
 * continue from the month links. The clicked link itself may no longer exist, so focus cannot stay on it.
 */
function MonthlySummarySection({ month }: { month: MonthlySummary }) {
    const heading = useRef<HTMLHeadingElement>(null);
    const shownMonth = useRef(month.value);

    useEffect(() => {
        if (shownMonth.current !== month.value) {
            shownMonth.current = month.value;
            heading.current?.focus({ preventScroll: true });
        }
    }, [month.value]);

    const figures = [
        { label: 'Income', value: formatYen(month.income) },
        { label: 'Expenses', value: formatYen(month.expenses) },
        { label: 'Net', value: `${netSign(month.net)}${formatYen(month.net)}` },
    ];

    return (
        <section aria-labelledby="monthly-summary-title" className="space-y-3">
            <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                <h2
                    ref={heading}
                    id="monthly-summary-title"
                    tabIndex={-1}
                    className="text-section-title focus-visible:outline-ring rounded-sm font-semibold tracking-tight focus-visible:outline-2 focus-visible:outline-offset-4"
                >
                    {month.label}
                </h2>
                <nav aria-label="Months" className="flex flex-wrap gap-2">
                    {month.links.previous && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={month.links.previous} preserveState preserveScroll>
                                <ChevronLeft aria-hidden="true" />
                                Previous month
                            </Link>
                        </Button>
                    )}
                    {month.links.current && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={month.links.current} preserveState preserveScroll>
                                This month
                            </Link>
                        </Button>
                    )}
                    {month.links.next && (
                        <Button asChild variant="outline" size="sm">
                            <Link href={month.links.next} preserveState preserveScroll>
                                Next month
                                <ChevronRight aria-hidden="true" />
                            </Link>
                        </Button>
                    )}
                </nav>
            </header>

            <Card className="p-4 sm:p-6">
                <dl className="grid gap-4 sm:grid-cols-3">
                    {figures.map((figure) => (
                        <div key={figure.label} className="min-w-0">
                            <dt className="text-muted-foreground text-sm">{figure.label}</dt>
                            <dd className="mt-1 text-xl font-semibold break-words tabular-nums sm:text-2xl">{figure.value}</dd>
                        </div>
                    ))}
                </dl>
                <p className="text-muted-foreground mt-4 text-sm">
                    {month.has_transactions
                        ? 'Totals of transactions dated in this month. Opening balances are not included.'
                        : `No transactions in ${month.label}.`}
                </p>
            </Card>

            {month.expense_categories.length > 0 && (
                <Card className="p-4 sm:p-6">
                    <h3 className="font-semibold">Expenses by category</h3>
                    <ul role="list" className="mt-4 space-y-4">
                        {month.expense_categories.map((category) => (
                            <li key={category.id ?? 'none'} className="space-y-1.5">
                                <div className="flex items-baseline justify-between gap-4 text-sm">
                                    <span
                                        className={`min-w-0 break-words ${category.name === null || category.archived ? 'text-muted-foreground' : ''}`}
                                    >
                                        {categoryLabel(category)}
                                    </span>
                                    <span className="font-semibold whitespace-nowrap tabular-nums">{formatYen(category.total)}</span>
                                </div>
                                <div aria-hidden="true" className="bg-muted h-2 overflow-hidden rounded-full">
                                    <div className="bg-primary h-full rounded-full" style={{ width: barWidth(category.share_permille) }} />
                                </div>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </section>
    );
}

export default function Dashboard({ total_balance, accounts, month, links }: DashboardProps) {
    const hasAccounts = accounts.length > 0;

    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard', href: links.dashboard }]}>
            <Head title="Dashboard" />

            <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <PageTitle>Dashboard</PageTitle>

                <section aria-labelledby="total-balance-title">
                    <Card className="bg-accent text-accent-foreground p-5 sm:p-8">
                        <h2 id="total-balance-title" className="text-sm font-medium">
                            Total balance
                        </h2>
                        <p className="mt-2 text-[clamp(1.25rem,6vw,1.875rem)] font-semibold tracking-tight break-words tabular-nums sm:text-5xl">
                            {formatYen(total_balance)}
                        </p>
                        {hasAccounts && (
                            <p className="mt-3 text-sm">
                                Across {accounts.length} {accounts.length === 1 ? 'account' : 'accounts'}
                            </p>
                        )}
                    </Card>
                </section>

                {hasAccounts && <MonthlySummarySection month={month} />}

                <section aria-labelledby="accounts-overview-title" className="space-y-3">
                    <header className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <h2 id="accounts-overview-title" className="text-section-title font-semibold tracking-tight">
                            Accounts overview
                        </h2>
                        {hasAccounts && (
                            <Button asChild variant="outline">
                                <Link href={links.accounts}>Manage accounts</Link>
                            </Button>
                        )}
                    </header>

                    {hasAccounts ? (
                        <AccountBalanceList accounts={accounts} />
                    ) : (
                        <Card className="flex flex-col items-center px-4 py-10 text-center sm:py-14">
                            <span className="bg-accent text-accent-foreground mb-4 grid size-12 place-items-center rounded-lg">
                                <Wallet aria-hidden="true" className="size-6" />
                            </span>
                            <h3 className="font-semibold">No accounts yet</h3>
                            <p className="text-muted-foreground mt-2 text-sm">Create an account to see its balance on your dashboard.</p>
                            <Button asChild className="mt-6 w-full sm:w-auto">
                                <Link href={links.create_account}>
                                    <Plus aria-hidden="true" />
                                    Create account
                                </Link>
                            </Button>
                        </Card>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
