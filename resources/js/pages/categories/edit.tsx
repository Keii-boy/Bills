import CategoryFields from '@/components/category-fields';
import InputError from '@/components/input-error';
import PageTitle from '@/components/page-title';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type Category } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEventHandler, useRef } from 'react';

export default function EditCategory({ category }: { category: Category }) {
    const categoriesUrl = route('categories.index');
    const { data, setData, put, processing, errors } = useForm({
        name: category.name,
        type: category.type,
        is_archived: category.is_archived,
    });
    const submitting = useRef(false);

    const submit: FormEventHandler<HTMLFormElement> = (event) => {
        event.preventDefault();

        if (submitting.current) {
            return;
        }

        put(route('categories.update', category.id), {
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
                { title: 'Edit category', href: route('categories.edit', category.id) },
            ]}
        >
            <Head title="Edit category" />

            <div className="mx-auto w-full max-w-2xl space-y-6 px-4 py-6 sm:px-6 md:space-y-8 md:px-8 md:py-10">
                <PageTitle>Edit category</PageTitle>

                <Card>
                    <form method="post" onSubmit={submit} aria-busy={processing}>
                        <div className="space-y-6 p-4 sm:p-6">
                            <CategoryFields
                                data={data}
                                errors={errors}
                                processing={processing}
                                lockType
                                onChange={(changes) => setData({ ...data, ...changes })}
                            />

                            <div className="grid gap-2">
                                <div className="flex items-center gap-2">
                                    <Checkbox
                                        id="is_archived"
                                        name="is_archived"
                                        checked={data.is_archived}
                                        onCheckedChange={(checked) => setData('is_archived', checked === true)}
                                        disabled={processing}
                                        aria-invalid={Boolean(errors.is_archived)}
                                        aria-describedby={errors.is_archived ? 'is-archived-error' : 'is-archived-hint'}
                                    />
                                    <Label htmlFor="is_archived">Archived</Label>
                                </div>
                                <p id="is-archived-hint" className="text-muted-foreground text-sm">
                                    Archived categories stay on existing records but will not be offered for new ones.
                                </p>
                                <InputError id="is-archived-error" message={errors.is_archived} role="alert" />
                            </div>
                        </div>

                        <div className="flex flex-col gap-2 border-t p-4 sm:flex-row sm:items-center sm:gap-3 sm:px-6">
                            <Button type="submit" disabled={processing}>
                                {processing ? 'Saving changes…' : 'Save changes'}
                            </Button>
                            <Button asChild variant="ghost">
                                <Link href={categoriesUrl}>Cancel</Link>
                            </Button>
                        </div>
                    </form>
                    <p role="status" className="sr-only">
                        {processing ? 'Saving changes…' : ''}
                    </p>
                </Card>
            </div>
        </AppLayout>
    );
}
