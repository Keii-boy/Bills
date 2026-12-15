import InputError from '@/components/input-error';
import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type CategorySuggestion, toggleSuggestion } from '@/lib/category-setup';
import { type TransactionType } from '@/lib/transaction-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler, useEffect, useRef } from 'react';

const GROUPS: { type: TransactionType; legend: string }[] = [
    { type: 'expense', legend: 'Expense categories' },
    { type: 'income', legend: 'Income categories' },
];

interface SetupCategoriesProps {
    suggestions: Record<TransactionType, CategorySuggestion[]>;
    /** The account just created, so the user continues to it after saving or skipping. */
    account: number | null;
    links: { store: string; continue: string; add_own: string };
}

/** The one-time starter page after the first account (Phase 6.3). Nothing is ticked until the user ticks it. */
export default function SetupCategories({ suggestions, account, links }: SetupCategoriesProps) {
    const { data, setData, post, processing, errors } = useForm<{ suggestions: string[]; account: number | null }>({
        suggestions: [],
        account,
    });
    const submitting = useRef(false);
    const errorAlert = useRef<HTMLDivElement>(null);
    // When the user already has every suggestion, there is nothing to add: only continuing makes sense.
    const anyToAdd = GROUPS.some((group) => suggestions[group.type].some((suggestion) => !suggestion.added));

    useEffect(() => {
        if (errors.suggestions) {
            errorAlert.current?.focus();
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
        <AppLayout breadcrumbs={[{ title: 'Set up categories', href: route('categories.setup') }]}>
            <Head title="Set up categories" />

            <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <div className="space-y-2">
                    <PageTitle>Set up categories</PageTitle>
                    <p className="text-muted-foreground">
                        Categories group your transactions by why money moved, such as Food or Salary. They are optional: a transaction without a
                        category still counts toward its account balance. You can add, rename or archive categories later on the Categories page.
                    </p>
                </div>

                {errors.suggestions && (
                    <div ref={errorAlert} tabIndex={-1} role="alert" className="border-destructive/50 text-destructive rounded-md border p-3 text-sm">
                        <InputError message={errors.suggestions} />
                    </div>
                )}

                <Card>
                    <form method="post" onSubmit={submit} aria-busy={processing}>
                        <div className="grid gap-6 p-4 sm:grid-cols-2 sm:p-6">
                            {GROUPS.map((group) => (
                                <fieldset key={group.type} className="grid content-start gap-2">
                                    <legend className="mb-2 text-sm leading-none font-medium">{group.legend}</legend>
                                    {suggestions[group.type].map((suggestion) => (
                                        <label
                                            key={suggestion.key}
                                            className="has-[:checked]:border-primary has-[:checked]:bg-accent has-[:focus-visible]:ring-ring/50 data-[added]:text-muted-foreground flex cursor-pointer items-center gap-2 rounded-md border px-3 py-2 text-sm has-[:focus-visible]:ring-[3px] data-[added]:cursor-default data-[added]:border-dashed"
                                            data-added={suggestion.added || undefined}
                                        >
                                            {/* An added suggestion stays unticked, so it never looks like a new choice. */}
                                            <input
                                                type="checkbox"
                                                name="suggestions[]"
                                                value={suggestion.key}
                                                checked={!suggestion.added && data.suggestions.includes(suggestion.key)}
                                                onChange={(event) =>
                                                    setData('suggestions', toggleSuggestion(data.suggestions, suggestion.key, event.target.checked))
                                                }
                                                disabled={processing || suggestion.added}
                                                className="accent-primary size-4"
                                            />
                                            <span>
                                                {suggestion.name}
                                                {suggestion.added && <span className="text-muted-foreground"> (already added)</span>}
                                            </span>
                                        </label>
                                    ))}
                                </fieldset>
                            ))}
                        </div>

                        {!anyToAdd && (
                            <p className="text-muted-foreground border-t px-4 pt-4 text-sm sm:px-6">You already have all of these categories.</p>
                        )}
                        <div className="flex flex-col gap-2 border-t p-4 sm:flex-row sm:items-center sm:gap-3 sm:px-6">
                            {anyToAdd && (
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Adding categories…' : 'Add selected categories'}
                                </Button>
                            )}
                            <Button asChild variant={anyToAdd ? 'ghost' : 'default'}>
                                <Link href={links.continue}>{anyToAdd ? 'Skip for now' : 'Continue'}</Link>
                            </Button>
                            <Link href={links.add_own} className="text-sm font-medium underline underline-offset-4 sm:ml-auto">
                                Add your own category
                            </Link>
                        </div>
                    </form>
                    <p role="status" className="sr-only">
                        {processing ? 'Adding categories…' : ''}
                    </p>
                </Card>
            </div>
        </AppLayout>
    );
}
