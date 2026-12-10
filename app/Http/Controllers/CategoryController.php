<?php

namespace App\Http\Controllers;

use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        $categories = $request->user()->categories()
            ->orderBy('type')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map($this->categoryProps(...));

        return Inertia::render('categories/index', ['categories' => $categories]);
    }

    public function create(): Response
    {
        return Inertia::render('categories/create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $request->user()->categories()->create($request->validated());

        return to_route('categories.index');
    }

    public function edit(Request $request, string $category): Response
    {
        $ownedCategory = $request->user()->categories()->findOrFail(Category::idFromRoute($category));

        return Inertia::render('categories/edit', ['category' => $this->categoryProps($ownedCategory)]);
    }

    public function update(UpdateCategoryRequest $request): RedirectResponse
    {
        // validated() holds only name and is_archived, so a submitted type or user_id can never change the record.
        $request->category()->update($request->validated());

        return to_route('categories.index');
    }

    /** @return array{id: int, name: string, type: string, is_archived: bool} */
    private function categoryProps(Category $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'type' => $category->type,
            'is_archived' => $category->is_archived,
        ];
    }
}
