<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreCategoryRequest extends FormRequest
{
    use CategoryNameRules;

    public function rules(): array
    {
        return [
            'type' => ['bail', 'required', 'string', Rule::in(Category::TYPES)],
            'name' => self::nameRules(),
        ];
    }

    public function messages(): array
    {
        return [
            'type.*' => 'Choose expense or income.',
            ...self::nameMessages(),
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                // validated() would run validation (and this callback) again, so read the input that has just passed.
                $type = (string) $this->input('type');
                $categories = $this->user()->categories();

                if ((clone $categories)->where('type', $type)->count() >= Category::MAX_PER_TYPE) {
                    $validator->errors()->add('name', sprintf(
                        'You already have %d %s categories, archived ones included. Rename one instead of adding another.',
                        Category::MAX_PER_TYPE,
                        $type,
                    ));

                    return;
                }

                $this->checkNameIsFree($validator, $categories, $type);
            },
        ];
    }
}
