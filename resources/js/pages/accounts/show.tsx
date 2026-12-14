import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatSignedYen, formatYen } from '@/lib/format-yen';
import { type Account, type TransactionHistory } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, ChevronLeft, ChevronRight, Plus } from 'lucide-react';

const TYPE_LABELS = { income: 'Income', expense: 'Expense' } as const;

interface ShowAccountProps {
    account: Account;
    transactions: TransactionHistory;
    links: { record_transaction: string };
}

export default function ShowAccount({ account, transactions, links }: ShowAccountProps) {
    const accountsUrl = route('accounts.index');

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Accounts', href: accountsUrl },
                { title: account.name, href: route('accounts.show', account.id) },
            ]}
        >
            <Head title="Account details" />

            <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <header className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <PageTitle>{account.name}</PageTitle>
                    <div className="flex shrink-0 flex-col-reverse gap-2 sm:flex-row sm:items-center">
                        <Button asChild variant="ghost" className="-ml-3 self-start px-3 sm:ml-0">
                            <Link href={accountsUrl}>
                                <ArrowLeft aria-hidden="true" />
                                Back to accounts
                            </Link>
                        </Button>
                        <Button asChild className="self-start">
                            <Link href={links.record_transaction}>
                                <Plus aria-hidden="true" />
                                Record transaction
                            </Link>
                        </Button>
                    </div>
                </header>

                <Card className="overflow-hidden">
                    <dl className="grid md:grid-cols-[3fr_2fr]">
                        <div className="bg-accent text-accent-foreground min-w-0 px-4 py-8 sm:px-6 md:p-8">
                            <dt className="text-sm font-medium">Current balance</dt>
                            <dd className="mt-2 text-3xl font-semibold tracking-tight break-words tabular-nums sm:text-4xl">
                                {formatYen(account.current_balance)}
                            </dd>
                        </div>
                        <div className="min-w-0 border-t p-4 sm:p-6 md:border-t-0 md:border-l md:p-8">
                            <dt className="text-muted-foreground text-sm font-medium">Opening balance</dt>
                            <dd className="mt-2 text-2xl font-semibold tracking-tight break-words tabular-nums">
                                {formatYen(account.opening_balance)}
                            </dd>
                            <dd className="text-muted-foreground mt-2 text-sm">Starting balance before recorded income and expenses.</dd>
                        </div>
                    </dl>
                </Card>

                <section aria-labelledby="transactions-heading" className="space-y-3">
                    <h2 id="transactions-heading" className="text-section-title font-semibold tracking-tight">
                        Transactions
                    </h2>

                    {transactions.data.length === 0 ? (
                        <Card className="flex flex-col items-start gap-3 p-4 sm:p-6">
                            <p className="text-muted-foreground">No transactions recorded yet.</p>
                            <Button asChild variant="outline">
                                <Link href={links.record_transaction}>
                                    <Plus aria-hidden="true" />
                                    Record transaction
                                </Link>
                            </Button>
                        </Card>
                    ) : (
                        <Card className="p-1">
                            <ul role="list" className="divide-y">
                                {transactions.data.map((transaction) => (
                                    <li key={transaction.id}>
                                        <Link
                                            href={transaction.edit_url}
                                            className="group hover:bg-accent/60 focus-visible:outline-ring grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-1 rounded-md px-3 py-3 focus-visible:outline-2 focus-visible:-outline-offset-2 motion-safe:transition-colors sm:px-4"
                                        >
                                            <span className="min-w-0 font-medium break-words underline-offset-4 group-hover:underline group-focus-visible:underline">
                                                <span className="sr-only">Edit </span>
                                                {/* bdi keeps right-to-left or invisible control characters in a note inside its own row. */}
                                                <bdi>{transaction.note ?? TYPE_LABELS[transaction.type]}</bdi>
                                            </span>
                                            <span className="row-span-2 text-right font-semibold break-words tabular-nums">
                                                {formatSignedYen(transaction.type, transaction.amount)}
                                            </span>
                                            <span className="text-muted-foreground text-sm">
                                                <time dateTime={transaction.transaction_date} className="tabular-nums">
                                                    {transaction.transaction_date}
                                                </time>
                                                {' · '}
                                                {TYPE_LABELS[transaction.type]}
                                                {transaction.category !== null && (
                                                    <>
                                                        {' · '}
                                                        <bdi>{transaction.category}</bdi>
                                                    </>
                                                )}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    {(transactions.links.newer || transactions.links.older) && (
                        <nav aria-label="Transaction pages" className="flex justify-between gap-2">
                            {transactions.links.newer ? (
                                <Button asChild variant="ghost">
                                    <Link href={transactions.links.newer} preserveScroll>
                                        <ChevronLeft aria-hidden="true" />
                                        Newer
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            {transactions.links.older && (
                                <Button asChild variant="ghost">
                                    <Link href={transactions.links.older} preserveScroll>
                                        Older
                                        <ChevronRight aria-hidden="true" />
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
