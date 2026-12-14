import PageTitle from '@/components/page-title';
import TransactionFields, { hasFieldError } from '@/components/transaction-fields';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import AppLayout from '@/layouts/app-layout';
import { describeDeletion } from '@/lib/format-yen';
import { type CategoryChoices, type TransactionType } from '@/lib/transaction-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler, useEffect, useRef, useState } from 'react';

interface EditTransactionProps {
    account: { id: number; name: string };
    transaction: {
        id: number;
        type: TransactionType;
        amount: string;
        transaction_date: string;
        note: string | null;
        category_id: number | null;
        lock_version: number;
    };
    categories: CategoryChoices;
    today: string;
    earliest_date: string;
    links: { account: string; edit: string; update: string; destroy: string; add_category: Record<TransactionType, string> };
}

export default function EditTransaction({ account, transaction, categories, today, earliest_date, links }: EditTransactionProps) {
    // lock_version is the version this page was opened with. The server refuses a save or delete if it has changed.
    const { data, setData, put, processing, errors, clearErrors } = useForm({
        type: transaction.type,
        amount: transaction.amount,
        transaction_date: transaction.transaction_date,
        note: transaction.note ?? '',
        category_id: transaction.category_id === null ? '' : String(transaction.category_id),
        lock_version: transaction.lock_version,
    });
    const deletion = useForm({ lock_version: transaction.lock_version });
    const [confirmingDelete, setConfirmingDelete] = useState(false);
    const submitting = useRef(false);
    const deleting = useRef(false);
    // Set when the server refuses a delete, so the closing dialog hands focus to the alert instead of its trigger.
    const focusAlertOnClose = useRef(false);
    const staleAlert = useRef<HTMLDivElement>(null);
    const staleMessage = errors.lock_version ?? deletion.errors.lock_version;

    useEffect(() => {
        // Field errors are focused by TransactionFields. The version alert takes focus only on its own.
        if (staleMessage && !hasFieldError(errors)) {
            staleAlert.current?.focus();
        }
    }, [errors, staleMessage]);

    const busy = processing || deletion.processing;

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();

        if (submitting.current || busy) {
            return;
        }

        deletion.clearErrors();
        put(links.update, {
            onStart: () => {
                submitting.current = true;
            },
            onFinish: () => {
                submitting.current = false;
            },
        });
    };

    const confirmDelete: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();

        if (deleting.current || busy) {
            return;
        }

        deleting.current = true;
        // Clear both forms' errors, so an earlier refusal does not pull focus out of the open dialog.
        clearErrors();
        deletion.clearErrors();
        deletion.delete(links.destroy, {
            preserveScroll: true,
            // Close the dialog so the reason is shown on the page; nothing was deleted.
            onError: () => {
                focusAlertOnClose.current = true;
                setConfirmingDelete(false);
            },
            onFinish: () => {
                deleting.current = false;
            },
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Accounts', href: route('accounts.index') },
                { title: account.name, href: links.account },
                { title: 'Edit transaction', href: links.edit },
            ]}
        >
            <Head title="Edit transaction" />

            <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <div className="space-y-1">
                    <PageTitle>Edit transaction</PageTitle>
                    <p className="text-muted-foreground break-words">{account.name}</p>
                </div>

                {staleMessage && (
                    <div ref={staleAlert} tabIndex={-1} role="alert" className="border-destructive/50 text-destructive rounded-md border p-3 text-sm">
                        <p>{staleMessage}</p>
                        <Link href={links.edit} className="mt-1 inline-block font-medium underline underline-offset-4">
                            Load the latest version
                        </Link>
                    </div>
                )}

                <Dialog
                    open={confirmingDelete}
                    onOpenChange={(open) => {
                        // A delete in progress keeps the dialog open; it closes itself when the server answers.
                        if (open) {
                            focusAlertOnClose.current = false;
                        } else if (deletion.processing) {
                            return;
                        }

                        setConfirmingDelete(open);
                    }}
                >
                    <Card>
                        <form method="post" onSubmit={submit} aria-busy={processing}>
                            <div className="space-y-6 p-4 sm:p-6">
                                <TransactionFields
                                    data={data}
                                    errors={errors}
                                    processing={busy}
                                    today={today}
                                    earliestDate={earliest_date}
                                    categories={categories}
                                    addCategoryLinks={links.add_category}
                                    onChange={(changes) => setData({ ...data, ...changes })}
                                />
                            </div>

                            <div className="flex flex-col gap-2 border-t p-4 sm:flex-row sm:items-center sm:gap-3 sm:px-6">
                                <Button type="submit" disabled={busy}>
                                    {processing ? 'Saving changes…' : 'Save changes'}
                                </Button>
                                <Button asChild variant="ghost">
                                    <Link href={links.account}>Cancel</Link>
                                </Button>
                                <DialogTrigger asChild>
                                    <Button type="button" variant="destructive" className="sm:ml-auto" disabled={busy}>
                                        Delete transaction
                                    </Button>
                                </DialogTrigger>
                            </div>
                        </form>
                        <p role="status" className="sr-only">
                            {processing ? 'Saving changes…' : ''}
                        </p>
                    </Card>

                    <DialogContent
                        onCloseAutoFocus={(event) => {
                            if (focusAlertOnClose.current) {
                                focusAlertOnClose.current = false;
                                event.preventDefault();
                                staleAlert.current?.focus();
                            }
                        }}
                    >
                        <DialogTitle>Delete this transaction?</DialogTitle>
                        <DialogDescription>{describeDeletion(transaction.type, transaction.amount)} This cannot be undone.</DialogDescription>
                        <form onSubmit={confirmDelete}>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary" disabled={deletion.processing}>
                                        Cancel
                                    </Button>
                                </DialogClose>
                                <Button type="submit" variant="destructive" disabled={busy}>
                                    {deletion.processing ? 'Deleting…' : 'Delete transaction'}
                                </Button>
                            </DialogFooter>
                        </form>
                        <p role="status" className="sr-only">
                            {deletion.processing ? 'Deleting transaction…' : ''}
                        </p>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
