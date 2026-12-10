<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

class UpdateCategoryRequest extends FormRequest
{
    private ?Category $ownedCategory = null;

    /**
     * Runs before validation. The category comes only from the URL and only from the signed-in user's own
     * categories, so another user's category answers 404 before any input is checked or stored.
     */
    public function authorize(): bool
    {
        $this->ownedCategory = $this->user()->categories()->findOrFail(Category::idFromRoute($this->route('category')));

        return true;
    }

    public function category(): Category
    {
        return $this->ownedCategory ?? throw new LogicException('The category is resolved during authorization.');
    }

    public function rules(): array
    {
        $category = $this->category();

        return [
            // Type is not editable: it is fixed at creation, so the uniqueness check keeps the stored type.
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('categories')
                    ->where('user_id', $this->user()->id)
                    ->where('type', $category->type)
                    ->ignore($category->id),
            ],
            'is_archived' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.unique' => 'You already have a category with this name and type.',
        ];
    }
}
