<?php

namespace App\Http\Controllers;

use App\Http\Requests\Categories\SetupCategoriesRequest;
use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Models\Account;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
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
        // Opened from a transaction form (Phase 6.3): only the user's own account and transaction are carried on.
        [$account, $transaction] = $this->returnTarget($request->user(), $request->query('return_account'), $request->query('return_transaction'));

        return Inertia::render('categories/create', [
            'type' => in_array($type, Category::TYPES, true) ? $type : 'expense',
            'max_length' => Category::NAME_MAX_LENGTH,
            'return_to' => $account === null ? null : [
                'account' => $account->id,
                'transaction' => $transaction?->id,
                'url' => $this->transactionFormUrl($account, $transaction),
            ],
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $category = new Category(['name' => $request->validated('name')]);
        $category->type = $request->validated('type');
        $category->user()->associate($request->user());

        $this->saveUniquely($category);

        // Back to the transaction form the user came from, or to the list. The address is always built here from the
        // user's own records, never taken from the request, so it cannot point anywhere else.
        [$account, $transaction] = $this->returnTarget($request->user(), $request->input('return_account'), $request->input('return_transaction'));

        return $account === null
            ? to_route('categories.index')
            : redirect($this->transactionFormUrl($account, $transaction, $transaction === null ? $category : null));
    }

    /**
     * The one-time starter page shown after the first account (Phase 6.3). Suggestions the user already has, ignoring
     * letter case, are marked as added.
     */
    public function setup(Request $request): Response
    {
        $user = $request->user();
        $account = $this->ownedAccount($user, $request->query('account'));
        $existing = [];

        foreach ($user->categories()->selectRaw('type, lower(name) as lower_name')->get() as $category) {
            $existing[$category->type][$category->lower_name] = true;
        }

        $suggestions = array_fill_keys(Category::TYPES, []);

        foreach (Category::SUGGESTIONS as $key => [$type, $name]) {
            $suggestions[$type][] = ['key' => $key, 'name' => $name, 'added' => isset($existing[$type][strtolower($name)])];
        }

        return Inertia::render('categories/setup', [
            'suggestions' => $suggestions,
            'account' => $account?->id,
            'links' => [
                'store' => route('categories.setup.store', absolute: false),
                'continue' => $this->continueUrl($account),
                'add_own' => route('categories.create', absolute: false),
            ],
        ]);
    }

    /**
     * Creates the ticked suggestions the user does not have yet. A name the user already has is skipped, so sending the
     * form twice, or alongside another tab, never creates a duplicate or fails.
     */
    public function storeSetup(SetupCategoriesRequest $request): RedirectResponse
    {
        $user = $request->user();
        $keys = $request->suggestionKeys();

        DB::transaction(function () use ($user, $keys) {
            $missing = array_values(array_filter($keys, function (string $key) use ($user) {
                [$type, $name] = Category::SUGGESTIONS[$key];

                return ! $user->categories()->named($type, $name)->exists();
            }));

            foreach (Category::TYPES as $type) {
                $adding = count(array_filter($missing, fn (string $key) => Category::SUGGESTIONS[$key][0] === $type));

                if ($adding > 0 && $user->categories()->where('type', $type)->count() + $adding > Category::MAX_PER_TYPE) {
                    throw ValidationException::withMessages(['suggestions' => sprintf(
                        'These would take you past %d %s categories, archived ones included. Choose fewer, or rename existing ones.',
                        Category::MAX_PER_TYPE,
                        $type,
                    )]);
                }
            }

            foreach ($missing as $key) {
                [$type, $name] = Category::SUGGESTIONS[$key];
                $category = new Category(['name' => $name]);
                $category->type = $type;
                $category->user()->associate($user);

                try {
                    // A savepoint, so PostgreSQL can continue after a refused insert.
                    DB::transaction(fn () => $category->save());
                } catch (UniqueConstraintViolationException) {
                    // Added by another request meanwhile: the user has it, which is what was asked for.
                }
            }
        });

        return redirect($this->continueUrl($this->ownedAccount($user, $request->input('account'))));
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

    /** A positive id from a query or form value, or null. Never throws and never answers 404: callers fall back. */
    private static function positiveId(mixed $value): ?int
    {
        $id = is_string($value) || is_int($value) ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return $id === false ? null : $id;
    }

    private function ownedAccount(User $user, mixed $id): ?Account
    {
        $id = self::positiveId($id);

        return $id === null ? null : $user->accounts()->find($id);
    }

    /**
     * The user's own account and, if given, one of that account's transactions. Anything else, including another user's
     * records or a transaction of a different account, gives no target at all.
     *
     * @return array{0: Account|null, 1: Transaction|null}
     */
    private function returnTarget(User $user, mixed $accountId, mixed $transactionId): array
    {
        $account = $this->ownedAccount($user, $accountId);

        if ($account === null || $transactionId === null) {
            return [$account, null];
        }

        $id = self::positiveId($transactionId);
        $transaction = $id === null ? null : $account->transactions()->find($id);

        return $transaction === null ? [null, null] : [$account, $transaction];
    }

    /** The record form, with the new category chosen, or the edit form of the transaction. */
    private function transactionFormUrl(Account $account, ?Transaction $transaction, ?Category $chosen = null): string
    {
        if ($transaction !== null) {
            return route('accounts.transactions.edit', [$account, $transaction], absolute: false);
        }

        return route('accounts.transactions.create', $chosen === null ? $account : ['account' => $account, 'category' => $chosen->id], absolute: false);
    }

    private function continueUrl(?Account $account): string
    {
        return $account === null ? route('dashboard', absolute: false) : route('accounts.show', $account, absolute: false);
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
