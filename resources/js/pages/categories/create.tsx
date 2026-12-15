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

const TYPE_OPTIONS: { value: TransactionType; label: string }[] = [
    { value: 'expense', label: 'Expense' },
    { value: 'income', label: 'Income' },
];

/** Set when the page was opened from a transaction form: saving returns there (Phase 6.3). */
type ReturnTo = { account: number; transaction: number | null; url: string };

interface CreateCategoryProps {
    type: TransactionType;
    max_length: number;
    return_to: ReturnTo | null;
}

export default function CreateCategory({ type, max_length, return_to }: CreateCategoryProps) {
    const indexUrl = route('categories.index');
    // The server checks the return ids again and builds the address itself; they only say where the user came from.
    const { data, setData, post, processing, errors } = useForm({
        type,
        name: '',
        return_account: return_to?.account ?? null,
        return_transaction: return_to?.transaction ?? null,
    });
    const submitting = useRef(false);
    const typeInput = useRef<HTMLInputElement>(null);
    const nameInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (errors.type) {
            typeInput.current?.focus();
        } else if (errors.name) {
            nameInput.current?.focus();
        }
    }, [errors]);

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();

        if (submitting.current) {
            return;
        }

        post(route('categories.store'), {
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
                { title: 'Add category', href: route('categories.create') },
            ]}
        >
            <Head title="Add category" />

            <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <div className="space-y-1">
                    <PageTitle>Add category</PageTitle>
                    {return_to && (
                        <p className="text-muted-foreground">
                            After saving, you go back to the transaction form, where the new category can be chosen.
                        </p>
                    )}
                </div>

                <Card>
                    <form method="post" onSubmit={submit} aria-busy={processing}>
                        <div className="space-y-6 p-4 sm:p-6">
                            <fieldset className="grid gap-2" aria-describedby={errors.type ? 'type-hint type-error' : 'type-hint'}>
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
                                <p id="type-hint" className="text-muted-foreground text-sm">
                                    The type cannot be changed later.
                                </p>
                                <InputError id="type-error" message={errors.type} role="alert" />
                            </fieldset>

                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    ref={nameInput}
                                    id="name"
                                    name="name"
                                    value={data.name}
                                    onChange={(event) => setData('name', event.target.value)}
                                    placeholder={data.type === 'income' ? 'e.g. Salary' : 'e.g. Food'}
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
                                {processing ? 'Adding category…' : 'Add category'}
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={return_to?.url ?? indexUrl}>Cancel</Link>
                            </Button>
                        </div>
                    </form>
                    <p role="status" className="sr-only">
                        {processing ? 'Adding category…' : ''}
                    </p>
                </Card>
            </div>
        </AppLayout>
    );
}
