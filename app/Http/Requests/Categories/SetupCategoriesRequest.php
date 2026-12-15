<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The first-time setup form: a list of suggestion keys the user ticked. Only known keys are accepted, so a category name
 * never comes from this request.
 */
class SetupCategoriesRequest extends FormRequest
{
    public const CHOOSE_MESSAGE = 'Choose at least one category, or use Skip for now.';

    public const UNKNOWN_MESSAGE = 'Choose only from the suggested categories.';

    public function rules(): array
    {
        return [
            // One closure instead of wildcard rules: the list is checked in a single pass, and the size limit runs first.
            'suggestions' => [
                'bail',
                'required',
                'array',
                'max:'.count(Category::SUGGESTIONS),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! array_is_list($value)) {
                        $fail(self::UNKNOWN_MESSAGE);

                        return;
                    }

                    foreach ($value as $key) {
                        if (! is_string($key) || ! array_key_exists($key, Category::SUGGESTIONS)) {
                            $fail(self::UNKNOWN_MESSAGE);

                            return;
                        }
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'suggestions.required' => self::CHOOSE_MESSAGE,
            'suggestions.array' => self::UNKNOWN_MESSAGE,
            'suggestions.max' => self::UNKNOWN_MESSAGE,
        ];
    }

    /**
     * The ticked suggestion keys, each once, in the order of Category::SUGGESTIONS.
     *
     * @return list<string>
     */
    public function suggestionKeys(): array
    {
        $ticked = array_flip($this->validated('suggestions'));

        return array_values(array_filter(array_keys(Category::SUGGESTIONS), fn (string $key) => isset($ticked[$key])));
    }
}
