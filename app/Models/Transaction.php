<?php

namespace App\Models;

use App\Models\Concerns\HasRouteId;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory, HasRouteId;

    public const TYPE_INCOME = 'income';

    public const TYPE_EXPENSE = 'expense';

    public const TYPES = [self::TYPE_INCOME, self::TYPE_EXPENSE];

    /** The earliest transaction date accepted from a form. */
    public const EARLIEST_DATE = '1900-01-01';

    /** Transaction dates are calendar days in Japan. The application clock itself stays in UTC. */
    public const DATE_TIMEZONE = 'Asia/Tokyo';

    /** Today's date in Japan, as "Y-m-d". */
    public static function today(): string
    {
        return now(self::DATE_TIMEZONE)->toDateString();
    }

    /**
     * account_id and category_id are deliberately not fillable: each is set only after it is confirmed to belong to the
     * user.
     */
    protected $fillable = [
        'type',
        'amount',
        'transaction_date',
        'note',
    ];

    protected $attributes = [
        'lock_version' => 0,
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** The optional category. The database guarantees it has the same owner and type as the transaction. */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    protected function casts(): array
    {
        return [
            // A whole-yen string such as "1200", never a float.
            'amount' => 'decimal:0',
            // transaction_date is deliberately not cast. A date cast would write "Y-m-d H:i:s", which SQLite keeps as
            // text while PostgreSQL drops the time, so the same query could match differently. It stays a "Y-m-d" string.
            'lock_version' => 'integer',
            'category_id' => 'integer',
        ];
    }
}
