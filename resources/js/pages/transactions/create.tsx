import PageTitle from '@/components/page-title';
import TransactionFields, { hasFieldError } from '@/components/transaction-fields';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type CategoryChoices, type CategoryPreset, initialTransactionForm, type TransactionType } from '@/lib/transaction-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

interface CreateTransactionProps {
    account: { id: number; name: string };
    /** The category just added from this form, already checked by the server. */
    preset: CategoryPreset | null;
    categories: CategoryChoices;
    today: string;
    earliest_date: string;
    links: { account: string; store: string; add_category: Record<TransactionType, string> };
}

export default function CreateTransaction({ account, preset, categories, today, earliest_date, links }: CreateTransactionProps) {
    // One submission key for this opened form. It survives validation errors, so a corrected retry still counts once.
    const [initialData] = useState(() => initialTransactionForm(today, undefined, preset));
    const { data, setData, post, processing, errors } = useForm(initialData);
    const submitting = useRef(false);
    const formAlert = useRef<HTMLDivElement>(null);

    useEffect(() => {
        // Field errors are focused by TransactionFields. The form-level alert takes focus only on its own.
        if (errors.idempotency_key && !hasFieldError(errors)) {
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

                            <TransactionFields
                                data={data}
                                errors={errors}
                                processing={processing}
                                today={today}
                                earliestDate={earliest_date}
                                categories={categories}
                                addCategoryLinks={links.add_category}
                                onChange={(changes) => setData({ ...data, ...changes })}
                            />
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
