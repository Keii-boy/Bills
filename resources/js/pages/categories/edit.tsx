import InputError from '@/components/input-error';
import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type TransactionType } from '@/lib/transaction-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler, useEffect, useRef } from 'react';

interface EditCategoryProps {
    category: { id: number; name: string; type: TransactionType; archived: boolean };
    max_length: number;
    update_url: string;
}

const TYPE_LABELS: Record<TransactionType, string> = { expense: 'Expense', income: 'Income' };

export default function EditCategory({ category, max_length, update_url }: EditCategoryProps) {
    const indexUrl = route('categories.index');
    const { data, setData, put, processing, errors } = useForm({ name: category.name });
    const submitting = useRef(false);
    const nameInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (errors.name) {
            nameInput.current?.focus();
        }
    }, [errors]);

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();

        if (submitting.current) {
            return;
        }

        put(update_url, {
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
                { title: 'Categories', href: indexUrl },
                { title: 'Rename category', href: route('categories.edit', category.id) },
            ]}
        >
            <Head title="Rename category" />

            <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <div className="space-y-1">
                    <PageTitle>Rename category</PageTitle>
                    <p className="text-muted-foreground text-sm">
                        {TYPE_LABELS[category.type]} category{category.archived ? ' · Archived' : ''}
                    </p>
                </div>

                <Card>
                    <form method="post" onSubmit={submit} aria-busy={processing}>
                        <div className="space-y-6 p-4 sm:p-6">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    ref={nameInput}
                                    id="name"
                                    name="name"
                                    value={data.name}
                                    onChange={(event) => setData('name', event.target.value)}
                                    required
                                    autoComplete="off"
                                    readOnly={processing}
                                    aria-invalid={Boolean(errors.name)}
                                    aria-describedby={errors.name ? 'name-hint name-error' : 'name-hint'}
                                />
                                <p id="name-hint" className="text-muted-foreground text-sm">
                                    One line, up to {max_length} characters.
                                </p>
                                <InputError id="name-error" message={errors.name} role="alert" />
                            </div>
                        </div>

                        <div className="flex flex-col gap-2 border-t p-4 sm:flex-row sm:items-center sm:gap-3 sm:px-6">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Saving…' : 'Save name'}
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={indexUrl}>Cancel</Link>
                            </Button>
                        </div>
                    </form>
                    <p role="status" className="sr-only">
                        {processing ? 'Saving…' : ''}
                    </p>
                </Card>
            </div>
        </AppLayout>
    );
}
