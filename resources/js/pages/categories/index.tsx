import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type Category } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Pencil, Plus, Tag } from 'lucide-react';

const TYPE_LABELS = { income: 'Income', expense: 'Expense' } as const;

export default function CategoriesIndex({ categories }: { categories: Category[] }) {
    const categoriesUrl = route('categories.index');
    const createUrl = route('categories.create');
    const hasCategories = categories.length > 0;

    return (
        <AppLayout breadcrumbs={[{ title: 'Categories', href: categoriesUrl }]}>
            <Head title="Categories" />

            <div className="mx-auto w-full max-w-5xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <PageTitle>Categories</PageTitle>
                    {hasCategories && (
                        <Button asChild>
                            <Link href={createUrl}>
                                <Plus aria-hidden="true" />
                                Create category
                            </Link>
                        </Button>
                    )}
                </header>

                {hasCategories ? (
                    <Card className="p-1">
                        <ul role="list" className="divide-y">
                            {categories.map((category) => (
                                <li key={category.id}>
                                    <Link
                                        href={route('categories.edit', category.id)}
                                        className="group hover:bg-accent/60 focus-visible:outline-ring grid grid-cols-[minmax(0,1fr)_auto] items-start gap-x-4 gap-y-1 rounded-md px-3 py-3 focus-visible:outline-2 focus-visible:-outline-offset-2 motion-safe:transition-colors sm:px-4"
                                    >
                                        <span className="min-w-0 font-medium break-words underline-offset-4 group-hover:underline group-focus-visible:underline">
                                            <span className="sr-only">Edit </span>
                                            <bdi>{category.name}</bdi>
                                        </span>
                                        <span className="text-muted-foreground flex items-center gap-1 text-sm">
                                            <Pencil aria-hidden="true" className="size-4" />
                                            Edit
                                        </span>
                                        <span className="text-muted-foreground text-sm">
                                            {TYPE_LABELS[category.type]}
                                            {category.is_archived ? ' · Archived' : ''}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Card>
                ) : (
                    <section aria-labelledby="empty-categories-title">
                        <Card className="flex flex-col items-center px-4 py-12 text-center sm:py-16">
                            <span className="bg-accent text-accent-foreground mb-5 grid size-12 place-items-center rounded-lg">
                                <Tag aria-hidden="true" className="size-6" />
                            </span>
                            <h2 id="empty-categories-title" className="text-section-title font-semibold tracking-tight">
                                No categories yet
                            </h2>
                            <p className="text-muted-foreground mt-2 max-w-xs text-sm">
                                Add income and expense categories, such as Salary or Groceries, to organise your transactions.
                            </p>
                            <Button asChild className="mt-6 w-full sm:w-auto">
                                <Link href={createUrl}>
                                    <Plus aria-hidden="true" />
                                    Create category
                                </Link>
                            </Button>
                        </Card>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
