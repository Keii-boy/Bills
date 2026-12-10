<?php

namespace App\Http\Requests\Categories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Validator;

/**
 * The name rules shared by creating and renaming a category, so the two cannot drift.
 */
trait CategoryNameRules
{
    /**
     * One line of visible text. Rejected anywhere in the name:
     * - control characters (C0 and C1, which include tab, line feed and NEL), line and paragraph separators, surrogates
     *   and private-use code points;
     * - bidi marks, embeddings, overrides and isolates (U+061C, U+200E, U+200F, U+202A–U+202E, U+2066–U+2069), which can
     *   reorder how text displays;
     * - invisible characters that would let two names look identical (U+200B, U+2060–U+2064, U+FEFF).
     * At least one letter, number, punctuation mark or symbol is required, not counting characters that render as blank
     * (Hangul fillers U+115F, U+1160, U+3164, U+FFA0 and the blank Braille pattern U+2800), so a name cannot look empty.
     * Joiners U+200C and U+200D (some scripts, emoji sequences) stay allowed. Code points newer than PHP's Unicode tables
     * are allowed and count as visible, so the latest emoji work.
     */
    public const NAME_PATTERN = '/\A(?=.*(?![\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}])[\p{L}\p{N}\p{P}\p{S}\p{Cn}])'
        .'[^\p{Cc}\p{Zl}\p{Zp}\p{Cs}\p{Co}\x{061C}\x{200B}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]+\z/u';

    public const NAME_TAKEN_MESSAGE = 'You already have a %s category with this name. Names are compared without letter case, archived categories included.';

    /** @return array<int, string> */
    protected static function nameRules(): array
    {
        // Laravel trims the input first. The /u flag rejects invalid UTF-8.
        return ['bail', 'required', 'string', 'max:'.Category::NAME_MAX_LENGTH, 'regex:'.self::NAME_PATTERN];
    }

    /** @return array<string, string> */
    protected static function nameMessages(): array
    {
        return [
            'name.required' => 'Enter a category name.',
            'name.string' => 'Enter a category name.',
            'name.max' => 'Use '.Category::NAME_MAX_LENGTH.' characters or fewer.',
            'name.regex' => 'Use one line of plain text with at least one letter, number or symbol.',
        ];
    }

    public static function nameTakenMessage(string $type): string
    {
        return sprintf(self::NAME_TAKEN_MESSAGE, $type);
    }

    /** @param HasMany<Category> $categories the signed-in user's categories */
    protected function checkNameIsFree(Validator $validator, HasMany $categories, string $type, ?int $ignoreId = null): void
    {
        $taken = (clone $categories)
            ->named($type, (string) $this->input('name'))
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($taken) {
            $validator->errors()->add('name', self::nameTakenMessage($type));
        }
    }
}
