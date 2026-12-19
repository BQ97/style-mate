<?php

namespace App\Support;

class OutfitComposition
{
    public const GARMENT_GENDERS = ['male', 'female', 'unisex'];

    public const PLAN_GENDERS = ['male', 'female'];

    public const TOP_ROLES = ['base', 'inner', 'outer', 'both'];

    /**
     * @var list<string>
     */
    private const PANTS_TOKENS = [
        'pant', 'pants', 'trouser', 'trousers', 'jeans', 'shorts', 'leggings',
        'legging', 'slacks', 'chinos', 'joggers', 'sweatpants', 'culottes',
    ];

    /**
     * @var list<string>
     */
    private const SKIRT_TOKENS = ['skirt', 'skirts', 'miniskirt', 'midiskirt', 'maxiskirt'];

    /**
     * @var list<string>
     */
    private const SKIRT_ALIASES = [
        '半身裙', '半裙', '短裙', '中裙', '长裙', '中长裙', '中长半身裙', '长半身裙',
        '短半身裙', '迷你裙', '百褶裙', 'a字裙', '包臀裙', '伞裙', '直筒裙', '铅笔裙',
        '牛仔裙', '纱裙', '高腰裙', '开叉裙', '蛋糕裙', '鱼尾裙', '蓬蓬裙',
    ];

    /**
     * @var list<string>
     */
    private const PANTS_ALIASES = [
        '裤子', '长裤', '短裤', '牛仔裤', '阔腿裤', '运动裤', '休闲裤', '西裤', '打底裤',
        '紧身裤', '喇叭裤', '铅笔裤', '工装裤', '背带裤', '五分裤', '七分裤', '九分裤',
        '安全裤', '卫裤', '沙滩裤', '灯笼裤', '哈伦裤', '裤装',
    ];

    /**
     * @var list<string>
     */
    private const STOCKINGS_TOKENS = ['stocking', 'stockings', 'tights', 'pantyhose', 'hosiery'];

    /**
     * @var list<string>
     */
    private const STOCKINGS_ALIASES = ['丝袜', '裤袜', '长筒袜', '连裤袜', '打底袜', '长筒丝袜'];

    /**
     * @var list<string>
     */
    private const DRESS_TOKENS = ['dress', 'dresses', 'gown', 'gowns'];

    /**
     * @var list<string>
     */
    private const DRESS_ALIASES = ['连衣裙', '连身裙', '连衣长裙', '吊带裙', '背心裙', '吊带连衣裙'];

    /**
     * @var array<string, string>
     */
    public const GENDER_LABELS = [
        'male' => '男装',
        'female' => '女装',
        'unisex' => '男女皆可',
    ];

    /**
     * @var array<string, string>
     */
    public const ROLE_LABELS = [
        'base' => '仅单穿',
        'inner' => '可作内搭',
        'outer' => '可作外套',
        'both' => '内搭或外套皆可',
    ];

    /**
     * Fill unset attributes with safe defaults so legacy or incomplete garments remain usable.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function normalizeAttributes(array $item): array
    {
        $category = $item['category'] ?? null;
        $gender = $item['gender'] ?? null;
        $subcategory = $item['subcategory'] ?? null;
        $topRole = $item['top_role'] ?? null;

        if ($gender === null || $gender === '') {
            $item['gender'] = 'unisex';
        }

        if (($subcategory === null || $subcategory === '') && $category === 'bottoms') {
            $item['subcategory'] = 'pants';
        }

        if (($topRole === null || $topRole === '') && in_array($category, ['tops', 'outerwear'], true)) {
            $item['top_role'] = 'both';
        }

        return $item;
    }

    public static function matchesGender(?string $garmentGender, ?string $planGender): bool
    {
        if (! in_array($planGender, self::PLAN_GENDERS, true) || $garmentGender === null) {
            return false;
        }

        return $garmentGender === 'unisex' || $garmentGender === $planGender;
    }

    /**
     * Validate a complete outfit against gender and combination rules.
     *
     * @param  list<array<string, mixed>>  $items  Garment attributes (category, subcategory, gender, top_role).
     */
    public static function isValid(array $items, ?string $planGender, bool $allowUnsetAttributes = false): bool
    {
        if (! in_array($planGender, self::PLAN_GENDERS, true) || $items === [] || count($items) > 4) {
            return false;
        }

        if ($allowUnsetAttributes) {
            $items = array_map(fn (array $item): array => self::normalizeAttributes($item), array_values($items));
        }

        $ids = [];

        foreach ($items as $item) {
            if (! self::matchesGender($item['gender'] ?? null, $planGender)) {
                return false;
            }

            $id = $item['id'] ?? $item['garment_id'] ?? null;

            if ($id !== null) {
                if (in_array($id, $ids, true)) {
                    return false;
                }

                $ids[] = $id;
            }
        }

        return self::isValidTopBottomCombination($items, $planGender)
            || self::isValidDressCombination($items, $planGender);
    }

    /**
     * Check whether any candidates can form a valid outfit for the plan gender.
     *
     * @param  iterable<array<string, mixed>>  $items  Candidate garment attributes with an identifier.
     */
    public static function hasFormableCombination(iterable $items, ?string $planGender, bool $allowUnsetAttributes = false): bool
    {
        if (! in_array($planGender, self::PLAN_GENDERS, true)) {
            return false;
        }

        $eligible = [];

        foreach ($items as $item) {
            if ($allowUnsetAttributes) {
                $item = self::normalizeAttributes($item);
            }

            if (self::matchesGender($item['gender'] ?? null, $planGender)) {
                $eligible[] = $item;
            }
        }

        if ($eligible === []) {
            return false;
        }

        $singles = array_values(array_filter($eligible, fn (array $item): bool => self::isSingleTop($item)));
        $inners = array_values(array_filter($eligible, fn (array $item): bool => self::isInner($item)));
        $outers = array_values(array_filter($eligible, fn (array $item): bool => self::isOuter($item)));
        $pants = array_values(array_filter($eligible, fn (array $item): bool => self::isPants($item)));
        $dresses = array_values(array_filter($eligible, fn (array $item): bool => self::isDress($item)));
        $skirts = array_values(array_filter($eligible, fn (array $item): bool => self::isSkirt($item)));

        if ($planGender === 'female' && $dresses !== []) {
            return true;
        }

        $hasTopForm = $singles !== []
            || ($inners !== [] && $outers !== [] && self::hasDistinctPair($inners, $outers));

        if (! $hasTopForm) {
            return false;
        }

        if ($pants !== []) {
            return true;
        }

        return $planGender === 'female' && $skirts !== [];
    }

    /**
     * @param  iterable<array<string, mixed>>  $items
     */
    public static function hasFormableCombinationWithAnchor(iterable $items, int $anchorId, ?string $planGender, bool $allowUnsetAttributes = false): bool
    {
        $candidates = array_values(is_array($items) ? $items : iterator_to_array($items));
        $anchor = null;
        $others = [];

        foreach ($candidates as $candidate) {
            if (($candidate['id'] ?? null) === $anchorId) {
                $anchor = $candidate;
            } else {
                $others[] = $candidate;
            }
        }

        if ($anchor === null) {
            return false;
        }

        $anchorAttributes = $allowUnsetAttributes ? self::normalizeAttributes($anchor) : $anchor;
        if (! in_array($anchorAttributes['category'] ?? null, ['tops', 'outerwear'], true) && ! self::isPants($anchorAttributes)) {
            return false;
        }

        foreach ($others as $firstIndex => $first) {
            if (self::isValid([$anchor, $first], $planGender, $allowUnsetAttributes)) {
                return true;
            }

            foreach ($others as $secondIndex => $second) {
                if ($secondIndex <= $firstIndex) {
                    continue;
                }

                if (self::isValid([$anchor, $first, $second], $planGender, $allowUnsetAttributes)) {
                    return true;
                }

                foreach ($others as $thirdIndex => $third) {
                    if ($thirdIndex > $secondIndex && self::isValid([$anchor, $first, $second, $third], $planGender, $allowUnsetAttributes)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function isValidTopBottomCombination(array $items, string $planGender): bool
    {
        foreach ($items as $index => $item) {
            if (self::isSingleTop($item) && self::isValidBottomPart(self::without($items, [$index]), $planGender)) {
                return true;
            }
        }

        foreach ($items as $innerIndex => $inner) {
            if (! self::isInner($inner)) {
                continue;
            }

            foreach ($items as $outerIndex => $outer) {
                if ($outerIndex === $innerIndex || ! self::isOuter($outer)
                    || self::sameGarment($inner, $outer)) {
                    continue;
                }

                if (self::isValidBottomPart(self::without($items, [$innerIndex, $outerIndex]), $planGender)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function isValidDressCombination(array $items, string $planGender): bool
    {
        if ($planGender !== 'female') {
            return false;
        }

        if (count($items) === 1) {
            return self::isDress($items[0]);
        }

        if (count($items) !== 2) {
            return false;
        }

        return (self::isDress($items[0]) && self::isStockings($items[1]))
            || (self::isDress($items[1]) && self::isStockings($items[0]));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private static function isValidBottomPart(array $items, string $planGender): bool
    {
        if (count($items) === 1) {
            return self::isPants($items[0])
                || ($planGender === 'female' && self::isSkirt($items[0]));
        }

        if (count($items) !== 2 || $planGender !== 'female') {
            return false;
        }

        return (self::isSkirt($items[0]) && self::isStockings($items[1]))
            || (self::isSkirt($items[1]) && self::isStockings($items[0]));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<int>  $indices
     * @return list<array<string, mixed>>
     */
    private static function without(array $items, array $indices): array
    {
        return array_values(array_diff_key($items, array_flip($indices)));
    }

    private static function sameGarment(array $left, array $right): bool
    {
        $leftId = $left['id'] ?? $left['garment_id'] ?? null;
        $rightId = $right['id'] ?? $right['garment_id'] ?? null;

        return $leftId !== null && $rightId !== null && $leftId === $rightId;
    }

    /**
     * A top that may be worn as the only upper-body garment.
     */
    private static function isSingleTop(array $item): bool
    {
        return in_array($item['category'] ?? null, ['tops', 'outerwear'], true)
            && in_array($item['top_role'] ?? null, ['base', 'inner', 'both'], true);
    }

    private static function isInner(array $item): bool
    {
        return in_array($item['category'] ?? null, ['tops', 'outerwear'], true)
            && in_array($item['top_role'] ?? null, ['inner', 'both'], true);
    }

    private static function isOuter(array $item): bool
    {
        return in_array($item['category'] ?? null, ['tops', 'outerwear'], true)
            && in_array($item['top_role'] ?? null, ['outer', 'both'], true);
    }

    private static function isPants(array $item): bool
    {
        if (($item['category'] ?? null) !== 'bottoms') {
            return false;
        }

        if (self::isDress($item) || self::isStockings($item)) {
            return false;
        }

        $subcategory = self::normalizedSubcategory($item);

        return self::matchesSubcategory($subcategory, self::PANTS_ALIASES, self::PANTS_TOKENS);
    }

    private static function isDress(array $item): bool
    {
        return ($item['category'] ?? null) === 'dresses';
    }

    private static function isSkirt(array $item): bool
    {
        $category = $item['category'] ?? null;

        if (self::isDress($item) || self::isPants($item) || self::isStockings($item)) {
            return false;
        }

        if ($category === 'skirts') {
            return true;
        }

        if ($category !== 'bottoms') {
            return false;
        }

        $subcategory = self::normalizedSubcategory($item);

        if (self::isDressSubcategory($subcategory)) {
            return false;
        }

        return self::matchesSubcategory($subcategory, self::SKIRT_ALIASES, self::SKIRT_TOKENS);
    }

    private static function isStockings(array $item): bool
    {
        if (! in_array($item['category'] ?? null, ['accessories', 'bottoms'], true)) {
            return false;
        }

        return self::matchesSubcategory(
            self::normalizedSubcategory($item),
            self::STOCKINGS_ALIASES,
            self::STOCKINGS_TOKENS,
        );
    }

    private static function isDressSubcategory(string $subcategory): bool
    {
        return str_contains($subcategory, '连衣裙')
            || str_contains($subcategory, '连身裙')
            || self::matchesSubcategory($subcategory, self::DRESS_ALIASES, self::DRESS_TOKENS);
    }

    /**
     * @param  list<string>  $aliases
     * @param  list<string>  $tokens
     */
    private static function matchesSubcategory(string $subcategory, array $aliases, array $tokens): bool
    {
        if ($subcategory === '') {
            return false;
        }

        if (in_array($subcategory, $aliases, true)) {
            return true;
        }

        return self::hasToken($subcategory, $tokens);
    }

    /**
     * @param  list<string>  $tokens
     */
    private static function hasToken(string $value, array $tokens): bool
    {
        if ($value === '') {
            return false;
        }

        $words = preg_split('/[^\p{L}\p{N}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_intersect($words, $tokens) !== [];
    }

    private static function normalizedSubcategory(array $item): string
    {
        $value = $item['subcategory'] ?? null;

        return is_string($value) ? mb_strtolower(trim($value)) : '';
    }

    /**
     * @param  list<array<string, mixed>>  $left
     * @param  list<array<string, mixed>>  $right
     */
    private static function hasDistinctPair(array $left, array $right): bool
    {
        $leftIds = array_values(array_unique(array_map(fn (array $item): mixed => $item['id'] ?? $item['garment_id'] ?? null, $left)));
        $rightIds = array_values(array_unique(array_map(fn (array $item): mixed => $item['id'] ?? $item['garment_id'] ?? null, $right)));

        if ($leftIds === [] || $rightIds === []) {
            return false;
        }

        return ! (count($leftIds) === 1 && count($rightIds) === 1 && $leftIds[0] === $rightIds[0]);
    }
}
