<?php

namespace App\Http\Controllers;

use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $categories = $request->user()->categories()
            ->select(['id', 'name', 'type', 'archived_at'])
            ->orderByRaw('lower(name)')
            ->orderBy('id')
            ->get()
            ->map(fn (Category $category) => [
                'id' => $category->id,
                'name' => $category->name,
                'type' => $category->type,
                'archived' => $category->isArchived(),
                'edit_url' => route('categories.edit', $category, absolute: false),
                'archive_url' => route('categories.archive', $category, absolute: false),
                'restore_url' => route('categories.restore', $category, absolute: false),
            ]);

        return Inertia::render('categories/index', [
            'categories' => $categories,
            'create_urls' => [
                'expense' => route('categories.create', ['type' => 'expense'], absolute: false),
                'income' => route('categories.create', ['type' => 'income'], absolute: false),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        // Only preselects a radio button. Anything other than a known type falls back to expense.
        $type = $request->query('type');

        return Inertia::render('categories/create', [
            'type' => in_array($type, Category::TYPES, true) ? $type : 'expense',
            'max_length' => Category::NAME_MAX_LENGTH,
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $category = new Category(['name' => $request->validated('name')]);
        $category->type = $request->validated('type');
        $category->user()->associate($request->user());

        $this->saveUniquely($category);

        return to_route('categories.index');
    }

    public function edit(Request $request, string $category): Response
    {
        $ownedCategory = $this->ownedCategory($request, $category);

        return Inertia::render('categories/edit', [
            'category' => [
                'id' => $ownedCategory->id,
                'name' => $ownedCategory->name,
                'type' => $ownedCategory->type,
                'archived' => $ownedCategory->isArchived(),
            ],
            'max_length' => Category::NAME_MAX_LENGTH,
            'update_url' => route('categories.update', $ownedCategory, absolute: false),
        ]);
    }

    public function update(UpdateCategoryRequest $request): RedirectResponse
    {
        $category = $request->category();
        $category->name = $request->validated('name');

        $this->saveUniquely($category);

        return to_route('categories.index');
    }

    /** Archiving twice changes nothing: the first archive time is kept. */
    public function archive(Request $request, string $category): RedirectResponse
    {
        $this->owned($this->ownedCategory($request, $category))
            ->whereNull('archived_at')
            ->update(['archived_at' => now()]);

        return to_route('categories.index');
    }

    /** Restoring a category that is not archived changes nothing. */
    public function restore(Request $request, string $category): RedirectResponse
    {
        $this->owned($this->ownedCategory($request, $category))
            ->whereNotNull('archived_at')
            ->update(['archived_at' => null]);

        return to_route('categories.index');
    }

    /** Another user's category, or a missing or malformed id, answers 404. */
    private function ownedCategory(Request $request, string $category): Category
    {
        return $request->user()->categories()->findOrFail(Category::idFromRoute($category));
    }

    /** @return Builder<Category> this category, still bound to its owner */
    private function owned(Category $category): Builder
    {
        return Category::query()->whereKey($category->id)->where('user_id', $category->user_id);
    }

    /**
     * The request already checked the name. Two requests at the same moment can still both pass that check; the unique
     * index then refuses the second, which is reported as the same validation error instead of a server error.
     */
    private function saveUniquely(Category $category): void
    {
        try {
            // A savepoint, so PostgreSQL can continue after the refused insert or update.
            DB::transaction(fn () => $category->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => StoreCategoryRequest::nameTakenMessage($category->type)]);
        }
    }
}
