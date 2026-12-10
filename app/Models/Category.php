<?php

namespace App\Models;

use App\Models\Concerns\HasRouteId;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, HasRouteId;

    /** Categories use the same two types as transactions, so a category can only classify matching transactions. */
    public const TYPES = Transaction::TYPES;

    /** The most categories one user may have of each type, archived ones included. */
    public const MAX_PER_TYPE = 100;

    public const NAME_MAX_LENGTH = 50;

    /**
     * Only the name is fillable. The owner and the type are set explicitly when the category is created, and the type
     * never changes afterwards. archived_at changes only through archive() and restore().
     */
    protected $fillable = [
        'name',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Another category of the same owner and type with this name, ignoring letter case. Uses the database's own lower(),
     * the same function as the unique index, so the check and the index always agree.
     *
     * @param  Builder<Category>  $query
     */
    public function scopeNamed(Builder $query, string $type, string $name): void
    {
        $query->where('type', $type)->whereRaw('lower(name) = lower(?)', [$name]);
    }

    protected function casts(): array
    {
        return [
            'archived_at' => 'immutable_datetime',
        ];
    }
}
