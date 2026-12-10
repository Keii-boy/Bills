import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type TransactionType } from '@/lib/transaction-form';
import { type CategoryRow } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';

const SECTIONS: { type: TransactionType; title: string; hint: string }[] = [
    { type: 'expense', title: 'Expense categories', hint: 'Why money went out, such as Food or Rent.' },
    { type: 'income', title: 'Income categories', hint: 'Where money came from, such as Salary.' },
];

/** The row whose Archive or Restore button should take focus once it appears in its new list. */
type FocusTarget = { id: number; archived: boolean } | null;

interface RowActions {
    busyId: number | null;
    focusTarget: FocusTarget;
    onFocused: () => void;
    onToggle: (category: CategoryRow) => void;
}

interface CategoriesIndexProps {
    categories: CategoryRow[];
    create_urls: Record<TransactionType, string>;
}

export default function CategoriesIndex({ categories, create_urls }: CategoriesIndexProps) {
    const [announcement, setAnnouncement] = useState('');
    const [focusTarget, setFocusTarget] = useState<FocusTarget>(null);
    const [busyId, setBusyId] = useState<number | null>(null);
    const toggling = useRef(false);
    const onFocused = useCallback(() => setFocusTarget(null), []);

    const onToggle = (category: CategoryRow) => {
        if (toggling.current) {
            return;
        }

        const archiving = !category.archived;
        setAnnouncement('');
        router.patch(
            archiving ? category.archive_url : category.restore_url,
            {},
            {
                preserveScroll: true,
                // Keep this page mounted, so the announcement and focus target set in onSuccess survive the new props.
                preserveState: true,
                // Set only once the request really starts: a visit cancelled before it is sent (for example offline)
                // runs neither onStart nor onFinish, and must not leave the buttons blocked.
                onStart: () => {
                    toggling.current = true;
                    setBusyId(category.id);
                },
                onSuccess: () => {
                    // The row moves to the other list, so focus follows it there and the change is announced.
                    setAnnouncement(`${category.name} ${archiving ? 'archived' : 'restored'}.`);
                    setFocusTarget({ id: category.id, archived: archiving });
                },
                onFinish: () => {
                    toggling.current = false;
                    setBusyId(null);
                },
            },
        );
    };

    const actions: RowActions = { busyId, focusTarget, onFocused, onToggle };

    return (
        <AppLayout breadcrumbs={[{ title: 'Categories', href: route('categories.index') }]}>
            <Head title="Categories" />

            <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <header className="space-y-2">
                    <PageTitle>Categories</PageTitle>
                    <p className="text-muted-foreground max-w-prose text-sm">
                        Categories are optional. They group transactions for summaries and budgets. A transaction without a category still counts
                        toward its account balance.
                    </p>
                </header>

                <div className="grid items-start gap-6 lg:grid-cols-2">
                    {SECTIONS.map((section) => (
                        <CategorySection
                            key={section.type}
                            {...section}
                            categories={categories.filter((category) => category.type === section.type)}
                            createUrl={create_urls[section.type]}
                            actions={actions}
                        />
                    ))}
                </div>

                <p role="status" className="sr-only">
                    {announcement}
                </p>
            </div>
        </AppLayout>
    );
}

interface CategorySectionProps {
    type: TransactionType;
    title: string;
    hint: string;
    categories: CategoryRow[];
    createUrl: string;
    actions: RowActions;
}

function CategorySection({ type, title, hint, categories, createUrl, actions }: CategorySectionProps) {
    const active = categories.filter((category) => !category.archived);
    const archived = categories.filter((category) => category.archived);
    const headingId = `${type}-categories-title`;

    return (
        <section aria-labelledby={headingId}>
            <Card>
                <div className="flex items-start justify-between gap-4 border-b p-4 sm:px-6">
                    <div className="space-y-1">
                        <h2 id={headingId} className="text-section-title font-semibold tracking-tight">
                            {title}
                        </h2>
                        <p className="text-muted-foreground text-sm">{hint}</p>
                    </div>
                    <Button asChild size="sm" variant="outline" className="shrink-0">
                        <Link href={createUrl}>
                            <Plus aria-hidden="true" />
                            Add<span className="sr-only"> {type} category</span>
                        </Link>
                    </Button>
                </div>

                {active.length === 0 ? (
                    <p className="text-muted-foreground p-4 text-sm sm:px-6">
                        {archived.length === 0
                            ? `No ${type} categories yet.`
                            : `No ${type} categories in use. Restore an archived one below, or add a new one.`}
                    </p>
                ) : (
                    <ul role="list" className="divide-y">
                        {active.map((category) => (
                            <CategoryItem key={category.id} category={category} actions={actions} />
                        ))}
                    </ul>
                )}

                {archived.length > 0 && (
                    <div className="border-t">
                        <h3 className="text-muted-foreground px-4 pt-3 text-sm font-medium sm:px-6">Archived</h3>
                        <p className="text-muted-foreground px-4 text-xs sm:px-6">Not offered for new transactions. Restore one to use it again.</p>
                        <ul role="list" className="divide-y">
                            {archived.map((category) => (
                                <CategoryItem key={category.id} category={category} actions={actions} />
                            ))}
                        </ul>
                    </div>
                )}
            </Card>
        </section>
    );
}

function CategoryItem({ category, actions }: { category: CategoryRow; actions: RowActions }) {
    const { busyId, focusTarget, onFocused, onToggle } = actions;
    const toggleButton = useRef<HTMLButtonElement>(null);
    const busy = busyId === category.id;

    useEffect(() => {
        // Runs once the row has been rendered in the list that matches its new state.
        if (focusTarget?.id === category.id && focusTarget.archived === category.archived) {
            toggleButton.current?.focus();
            onFocused();
        }
    }, [focusTarget, category.id, category.archived, onFocused]);

    return (
        <li className="flex items-center justify-between gap-3 px-4 py-2 sm:px-6">
            <span className={category.archived ? 'text-muted-foreground min-w-0 break-words' : 'min-w-0 font-medium break-words'}>
                <bdi>{category.name}</bdi>
            </span>
            <span className="flex shrink-0 gap-1">
                <Button asChild variant="ghost" size="sm">
                    <Link href={category.edit_url}>
                        Rename
                        <span className="sr-only">
                            {' '}
                            <bdi>{category.name}</bdi>
                        </span>
                    </Link>
                </Button>
                {/* aria-disabled, not disabled, so a pressed button keeps focus while its request runs. */}
                <Button
                    ref={toggleButton}
                    type="button"
                    variant="ghost"
                    size="sm"
                    aria-disabled={busyId !== null || undefined}
                    onClick={() => onToggle(category)}
                >
                    {busy ? (category.archived ? 'Restoring…' : 'Archiving…') : category.archived ? 'Restore' : 'Archive'}
                    <span className="sr-only">
                        {' '}
                        <bdi>{category.name}</bdi>
                    </span>
                </Button>
            </span>
        </li>
    );
}
