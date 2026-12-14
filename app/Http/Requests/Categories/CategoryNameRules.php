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
     * - format characters (\p{Cf}): bidi marks, embeddings, overrides and isolates, which can reorder how text displays,
     *   and invisible ones such as U+00AD, U+200B, U+2060 and U+FEFF that would let two names look identical. Only the
     *   joiners U+200C and U+200D stay allowed (Persian, Indic scripts, emoji sequences), and tag characters only in the
     *   flags of England, Scotland and Wales (U+1F3F4, the tags gbeng, gbsct or gbwls, then U+E007F);
     * - other invisible characters: U+034F, the Hangul fillers U+115F, U+1160, U+3164 and U+FFA0, and U+17B4, U+17B5;
     * - unassigned code points that Unicode reserves as invisible (U+2065, U+FFF0 to U+FFF8, the rest of U+E0000 to
     *   U+E0FFF) and the 66 noncharacters.
     * At least one letter, number, punctuation mark or symbol is required, not counting the blank Braille pattern
     * U+2800, so a name cannot look empty. Other unassigned code points are allowed and count as visible, so emoji newer
     * than PHP's Unicode tables work. Variation selectors stay allowed, because emoji need them.
     * Known limit: joiners and variation selectors (including Mongolian ones) are accepted anywhere, so two names can
     * still differ only by an invisible character. Categories are visible only to their owner, so this cannot spoof
     * anyone else's names.
     */
    public const NAME_PATTERN = '/\A(?=.*(?!\x{2800})[\p{L}\p{N}\p{P}\p{S}\p{Cn}])(?:'
        .'[\x{200C}\x{200D}]'
        .'|\x{1F3F4}\x{E0067}\x{E0062}(?:\x{E0065}\x{E006E}\x{E0067}|\x{E0073}\x{E0063}\x{E0074}|\x{E0077}\x{E006C}\x{E0073})\x{E007F}'
        .'|[^\p{Cc}\p{Zl}\p{Zp}\p{Cs}\p{Co}\p{Cf}\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{2065}\x{3164}\x{FFA0}'
        .'\x{FFF0}-\x{FFF8}\x{E0000}-\x{E00FF}\x{E01F0}-\x{E0FFF}\x{FDD0}-\x{FDEF}\x{FFFE}\x{FFFF}'
        .'\x{1FFFE}\x{1FFFF}\x{2FFFE}\x{2FFFF}\x{3FFFE}\x{3FFFF}\x{4FFFE}\x{4FFFF}\x{5FFFE}\x{5FFFF}\x{6FFFE}\x{6FFFF}'
        .'\x{7FFFE}\x{7FFFF}\x{8FFFE}\x{8FFFF}\x{9FFFE}\x{9FFFF}\x{AFFFE}\x{AFFFF}\x{BFFFE}\x{BFFFF}\x{CFFFE}\x{CFFFF}'
        .'\x{DFFFE}\x{DFFFF}\x{EFFFE}\x{EFFFF}\x{FFFFE}\x{FFFFF}\x{10FFFE}\x{10FFFF}]'
        .')+\z/u';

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
