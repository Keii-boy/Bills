import InputError from '@/components/input-error';
import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { initialTransactionForm, type TransactionType } from '@/lib/transaction-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

interface CreateTransactionProps {
    account: { id: number; name: string };
    today: string;
    earliest_date: string;
    links: { account: string; store: string };
}

const TYPE_OPTIONS: { value: TransactionType; label: string }[] = [
    { value: 'expense', label: 'Expense' },
    { value: 'income', label: 'Income' },
];

export default function CreateTransaction({ account, today, earliest_date, links }: CreateTransactionProps) {
    // One submission key for this opened form. It survives validation errors, so a corrected retry still counts once.
    const [initialData] = useState(() => initialTransactionForm(today));
    const { data, setData, post, processing, errors } = useForm(initialData);
    const submitting = useRef(false);
    const typeInput = useRef<HTMLInputElement>(null);
    const amountInput = useRef<HTMLInputElement>(null);
    const dateInput = useRef<HTMLInputElement>(null);
    const noteInput = useRef<HTMLInputElement>(null);
    const formAlert = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (errors.type) {
            typeInput.current?.focus();
        } else if (errors.amount) {
            amountInput.current?.focus();
        } else if (errors.transaction_date) {
            dateInput.current?.focus();
        } else if (errors.note) {
            noteInput.current?.focus();
        } else if (errors.idempotency_key) {
            formAlert.current?.focus();
        }
    }, [errors]);

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();

        if (submitting.current) {
            return;
        }

        post(links.store, {
            onStart: () => {
                submitting.current = true;
            },
            onFinish: () => {
                submitting.current = false;
            },
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Accounts', href: route('accounts.index') },
                { title: account.name, href: links.account },
                { title: 'Record transaction', href: route('accounts.transactions.create', account.id) },
            ]}
        >
            <Head title="Record transaction" />

            <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <div className="space-y-1">
                    <PageTitle>Record transaction</PageTitle>
                    <p className="text-muted-foreground break-words">{account.name}</p>
                </div>

                <Card>
                    <form method="post" onSubmit={submit} aria-busy={processing}>
                        <div className="space-y-6 p-4 sm:p-6">
                            {errors.idempotency_key && (
                                <div
                                    ref={formAlert}
                                    tabIndex={-1}
                                    role="alert"
                                    className="border-destructive/50 text-destructive rounded-md border p-3 text-sm"
                                >
                                    <p>{errors.idempotency_key}</p>
                                    <Link href={links.account} className="mt-1 inline-block font-medium underline underline-offset-4">
                                        Open the account
                                    </Link>
                                </div>
                            )}

                            <fieldset className="grid gap-2" aria-describedby={errors.type ? 'type-error' : undefined}>
                                <legend className="mb-2 text-sm leading-none font-medium">Type</legend>
                                <div className="grid grid-cols-2 gap-2">
                                    {TYPE_OPTIONS.map((option, index) => (
                                        <label
                                            key={option.value}
                                            className="has-[:checked]:border-primary has-[:checked]:bg-accent has-[:focus-visible]:ring-ring/50 flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm has-[:focus-visible]:ring-[3px]"
                                        >
                                            <input
                                                ref={index === 0 ? typeInput : undefined}
                                                type="radio"
                                                name="type"
                                                value={option.value}
                                                checked={data.type === option.value}
                                                onChange={() => setData('type', option.value)}
                                                disabled={processing}
                                                aria-invalid={Boolean(errors.type)}
                                                className="accent-primary"
                                            />
                                            {option.label}
                                        </label>
                                    ))}
                                </div>
                                <InputError id="type-error" message={errors.type} role="alert" />
                            </fieldset>

                            <div className="grid gap-2">
                                <Label htmlFor="amount">Amount (JPY)</Label>
                                <div className="relative">
                                    <span
                                        aria-hidden="true"
                                        className="text-muted-foreground pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm"
                                    >
                                        ¥
                                    </span>
                                    <Input
                                        ref={amountInput}
                                        id="amount"
                                        name="amount"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="off"
                                        className="pl-8 tabular-nums"
                                        value={data.amount}
                                        onChange={(event) => setData('amount', event.target.value)}
                                        required
                                        readOnly={processing}
                                        aria-invalid={Boolean(errors.amount)}
                                        aria-describedby={errors.amount ? 'amount-hint amount-error' : 'amount-hint'}
                                    />
                                </div>
                                <p id="amount-hint" className="text-muted-foreground text-sm">
                                    Enter a positive whole-yen amount, using up to 12 digits without commas or leading zeros. For example, 1200.
                                </p>
                                <InputError id="amount-error" message={errors.amount} role="alert" />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="transaction_date">Date</Label>
                                <Input
                                    ref={dateInput}
                                    id="transaction_date"
                                    name="transaction_date"
                                    type="date"
                                    className="tabular-nums"
                                    value={data.transaction_date}
                                    min={earliest_date}
                                    max={today}
                                    onChange={(event) => setData('transaction_date', event.target.value)}
                                    required
                                    readOnly={processing}
                                    aria-invalid={Boolean(errors.transaction_date)}
                                    aria-describedby={errors.transaction_date ? 'transaction-date-error' : undefined}
                                />
                                <InputError id="transaction-date-error" message={errors.transaction_date} role="alert" />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="note">Note (optional)</Label>
                                <Input
                                    ref={noteInput}
                                    id="note"
                                    name="note"
                                    value={data.note}
                                    onChange={(event) => setData('note', event.target.value)}
                                    placeholder="e.g. Groceries"
                                    maxLength={255}
                                    readOnly={processing}
                                    aria-invalid={Boolean(errors.note)}
                                    aria-describedby={errors.note ? 'note-error' : undefined}
                                />
                                <InputError id="note-error" message={errors.note} role="alert" />
                            </div>
                        </div>

                        <div className="flex flex-col gap-2 border-t p-4 sm:flex-row sm:items-center sm:gap-3 sm:px-6">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Recording transaction…' : 'Record transaction'}
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={links.account}>Cancel</Link>
                            </Button>
                        </div>
                    </form>
                    <p role="status" className="sr-only">
                        {processing ? 'Recording transaction…' : ''}
                    </p>
                </Card>
            </div>
        </AppLayout>
    );
}
