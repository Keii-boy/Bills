import CategoryFields from '@/components/category-fields';
import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type CategoryType } from '@/lib/category-form';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler, useRef } from 'react';

export default function CreateCategory() {
    const categoriesUrl = route('categories.index');
    const { data, setData, post, processing, errors } = useForm({ name: '', type: 'expense' as CategoryType });
    const submitting = useRef(false);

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
                { title: 'Categories', href: categoriesUrl },
                { title: 'Create category', href: route('categories.create') },
            ]}
        >
            <Head title="Create category" />

            <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <PageTitle>Create category</PageTitle>

                <Card>
                    <form method="post" onSubmit={submit} aria-busy={processing}>
                        <div className="space-y-6 p-4 sm:p-6">
                            <CategoryFields
                                data={data}
                                errors={errors}
                                processing={processing}
                                onChange={(changes) => setData({ ...data, ...changes })}
                            />
                        </div>

                        <div className="flex flex-col gap-2 border-t p-4 sm:flex-row sm:items-center sm:gap-3 sm:px-6">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Creating category…' : 'Create category'}
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={categoriesUrl}>Cancel</Link>
                            </Button>
                        </div>
                    </form>
                    <p role="status" className="sr-only">
                        {processing ? 'Creating category…' : ''}
                    </p>
                </Card>
            </div>
        </AppLayout>
    );
}
