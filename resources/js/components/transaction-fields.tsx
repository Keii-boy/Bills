import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type TransactionFieldValues, type TransactionType } from '@/lib/transaction-form';
import { useEffect, useRef } from 'react';

const TYPE_OPTIONS: { value: TransactionType; label: string }[] = [
    { value: 'expense', label: 'Expense' },
    { value: 'income', label: 'Income' },
];

type FieldErrors = Partial<Record<keyof TransactionFieldValues, string>>;

/** True when any of the shared transaction fields has an error, so a form-level alert should not take focus. */
export function hasFieldError(errors: FieldErrors): boolean {
    return Boolean(errors.type || errors.amount || errors.transaction_date || errors.note);
}

interface TransactionFieldsProps {
    data: TransactionFieldValues;
    errors: FieldErrors;
    processing: boolean;
    today: string;
    earliestDate: string;
    onChange: (changes: Partial<TransactionFieldValues>) => void;
}

/** The type, amount, date, and note fields shared by the record and edit forms. Focuses the first invalid field. */
export default function TransactionFields({ data, errors, processing, today, earliestDate, onChange }: TransactionFieldsProps) {
    const typeInput = useRef<HTMLInputElement>(null);
    const amountInput = useRef<HTMLInputElement>(null);
    const dateInput = useRef<HTMLInputElement>(null);
    const noteInput = useRef<HTMLInputElement>(null);

    useEffect(() => {
        if (errors.type) {
            typeInput.current?.focus();
        } else if (errors.amount) {
            amountInput.current?.focus();
        } else if (errors.transaction_date) {
            dateInput.current?.focus();
        } else if (errors.note) {
            noteInput.current?.focus();
        }
    }, [errors]);

    return (
        <>
            <fieldset className="grid gap-2" aria-describedby={errors.type ? 'type-error' : undefined}>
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
                                disabled={processing}
                                aria-invalid={Boolean(errors.type)}
                                className="accent-primary"
                            />
                            {option.label}
                        </label>
                    ))}
                </div>
                <InputError id="type-error" message={errors.type} role="alert" />
            </fieldset>

            <div className="grid gap-2">
                <Label htmlFor="amount">Amount (JPY)</Label>
                <div className="relative">
                    <span
                        aria-hidden="true"
                        className="text-muted-foreground pointer-events-none absolute inset-y-0 left-3 flex items-center text-sm"
                    >
                        ¥
                    </span>
                    <Input
                        ref={amountInput}
                        id="amount"
                        name="amount"
                        type="text"
                        inputMode="numeric"
                        autoComplete="off"
                        className="pl-8 tabular-nums"
                        value={data.amount}
                        onChange={(event) => onChange({ amount: event.target.value })}
                        required
                        readOnly={processing}
                        aria-invalid={Boolean(errors.amount)}
                        aria-describedby={errors.amount ? 'amount-hint amount-error' : 'amount-hint'}
                    />
                </div>
                <p id="amount-hint" className="text-muted-foreground text-sm">
                    Enter a positive whole-yen amount, using up to 12 digits without commas or leading zeros. For example, 1200.
                </p>
                <InputError id="amount-error" message={errors.amount} role="alert" />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="transaction_date">Date</Label>
                <Input
                    ref={dateInput}
                    id="transaction_date"
                    name="transaction_date"
                    type="date"
                    className="tabular-nums"
                    value={data.transaction_date}
                    min={earliestDate}
                    max={today}
                    onChange={(event) => onChange({ transaction_date: event.target.value })}
                    required
                    readOnly={processing}
                    aria-invalid={Boolean(errors.transaction_date)}
                    aria-describedby={errors.transaction_date ? 'transaction-date-error' : undefined}
                />
                <InputError id="transaction-date-error" message={errors.transaction_date} role="alert" />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="note">Note (optional)</Label>
                <Input
                    ref={noteInput}
                    id="note"
                    name="note"
                    value={data.note}
                    onChange={(event) => onChange({ note: event.target.value })}
                    placeholder="e.g. Groceries"
                    maxLength={255}
                    readOnly={processing}
                    aria-invalid={Boolean(errors.note)}
                    aria-describedby={errors.note ? 'note-error' : undefined}
                />
                <InputError id="note-error" message={errors.note} role="alert" />
            </div>
        </>
    );
}
