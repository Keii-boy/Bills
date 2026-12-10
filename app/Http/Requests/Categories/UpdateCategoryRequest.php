<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Renames one of the signed-in user's categories. The type cannot change: it is not accepted from the request.
 */
class UpdateCategoryRequest extends FormRequest
{
    use CategoryNameRules;

    private ?Category $ownedCategory = null;

    /** Another user's category, or a missing or malformed id, answers 404 before any input is checked. */
    public function authorize(): bool
    {
        $this->ownedCategory = $this->user()->categories()->findOrFail(Category::idFromRoute($this->route('category')));

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => self::nameRules(),
        ];
    }

    public function messages(): array
    {
        return self::nameMessages();
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isEmpty()) {
                    $category = $this->category();
                    $this->checkNameIsFree($validator, $this->user()->categories(), $category->type, $category->id);
                }
            },
        ];
    }

    public function category(): Category
    {
        return $this->ownedCategory ?? throw new LogicException('The category is resolved during authorization.');
    }
}
