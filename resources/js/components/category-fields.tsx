import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type CategoryType } from '@/lib/category-form';
import { useEffect, useRef } from 'react';

const TYPE_OPTIONS: { value: CategoryType; label: string }[] = [
    { value: 'expense', label: 'Expense' },
    { value: 'income', label: 'Income' },
];

export interface CategoryFieldValues {
    name: string;
    type: CategoryType;
}

type FieldErrors = Partial<Record<keyof CategoryFieldValues, string>>;

interface CategoryFieldsProps {
    data: CategoryFieldValues;
    errors: FieldErrors;
    processing: boolean;
    /** On the edit form the type is fixed, so the choices are shown disabled. */
    lockType?: boolean;
    onChange: (changes: Partial<CategoryFieldValues>) => void;
}

/** The name and type fields shared by the create and edit category forms. Focuses the first invalid field. */
export default function CategoryFields({ data, errors, processing, lockType = false, onChange }: CategoryFieldsProps) {
    const nameInput = useRef<HTMLInputElement>(null);
    const typeInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (errors.name) {
            nameInput.current?.focus();
        } else if (errors.type) {
            typeInput.current?.focus();
        }
    }, [errors]);

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor="name">Category name</Label>
                <Input
                    ref={nameInput}
                    id="name"
                    name="name"
                    value={data.name}
                    onChange={(event) => onChange({ name: event.target.value })}
                    placeholder="e.g. Groceries"
                    maxLength={100}
                    required
                    readOnly={processing}
                    aria-invalid={Boolean(errors.name)}
                    aria-describedby={errors.name ? 'name-error' : undefined}
                />
                <InputError id="name-error" message={errors.name} role="alert" />
            </div>

            <fieldset className="grid gap-2" aria-describedby={errors.type ? 'type-error' : 'type-hint'}>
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
                                onChange={() => onChange({ type: option.value })}
                                disabled={processing || lockType}
                                aria-invalid={Boolean(errors.type)}
                                className="accent-primary"
                            />
                            {option.label}
                        </label>
                    ))}
                </div>
                {lockType && (
                    <p id="type-hint" className="text-muted-foreground text-sm">
                        The type is fixed when a category is created, so it cannot be changed here.
                    </p>
                )}
                <InputError id="type-error" message={errors.type} role="alert" />
            </fieldset>
        </>
    );
}
