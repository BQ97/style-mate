<?php

namespace App\Support;

class RecognitionResultMapper
{
    public function __construct(public GarmentTaxonomy $taxonomy) {}

    /**
     * @param  array<string, mixed>  $response
     * @return array{suggested_title: string|null, attributes: array<string, mixed>, confidence: array<string, float>, needs_review: bool}|null
     */
    public function map(array $response, ?int $versionId = null): ?array
    {
        $rawAttributes = $response['attributes'] ?? null;
        $rawConfidence = $response['confidence'] ?? null;

        if (! is_array($rawAttributes) || ! is_array($rawConfidence)) {
            return null;
        }

        $details = $this->taxonomy->optionDetails($versionId);

        if ($details['category'] === []) {
            return null;
        }

        $limits = [
            'category' => 50, 'subcategory' => 100, 'color' => 50, 'secondary_color' => 50, 'pattern' => 100,
            'gender' => 20, 'top_role' => 20,
        ];
        $attributes = [];
        $confidence = [];
        $needsReview = false;

        foreach ($limits as $field => $limit) {
            $value = $rawAttributes[$field] ?? null;

            if ($value !== null && (! is_string($value) || mb_strlen($value) > $limit)) {
                return null;
            }

            $attributes[$field] = $value === null ? null : (trim($value) ?: null);
        }

        $resolve = function (string $type, ?string $value) use ($details, &$needsReview): ?object {
            if ($value === null) {
                return null;
            }

            $normalized = mb_strtolower(trim($value));

            foreach ($details[$type] as $option) {
                if (mb_strtolower($option['code']) === $normalized || mb_strtolower($option['label']) === $normalized) {
                    return (object) $option;
                }
            }

            $needsReview = true;

            return null;
        };

        $category = $resolve('category', $attributes['category']);

        if ($category === null) {
            $needsReview = true;
        }

        $attributes['category'] = $category?->code;
        $attributes['category_id'] = $category?->id;
        $attributes['category_label'] = $category?->label;

        $subcategory = $resolve('subcategory', $attributes['subcategory']);

        if ($subcategory !== null && ($category === null || $subcategory->parent_id !== $category->id)) {
            $subcategory = null;
            $needsReview = true;
        }

        $attributes['subcategory'] = $subcategory?->code;
        $attributes['subcategory_id'] = $subcategory?->id;
        $attributes['subcategory_label'] = $subcategory?->label;

        $genderMap = [
            'male' => 'male', '男' => 'male', '男装' => 'male', '男士' => 'male',
            'female' => 'female', '女' => 'female', '女装' => 'female', '女士' => 'female',
            'unisex' => 'unisex', '男女皆可' => 'unisex', '男女通用' => 'unisex', '中性' => 'unisex',
        ];
        $gender = $attributes['gender'];

        if ($gender === null) {
            $needsReview = true;
        } else {
            $mappedGender = $genderMap[mb_strtolower(trim($gender))] ?? null;

            if ($mappedGender === null || ! in_array($mappedGender, OutfitComposition::GARMENT_GENDERS, true)) {
                $needsReview = true;
            }

            $attributes['gender'] = $mappedGender;
        }

        $roleMap = [
            'base' => 'base', '基础' => 'base', '基础上衣' => 'base', '仅基础' => 'base',
            '仅单穿' => 'base', '单穿' => 'base',
            'inner' => 'inner', '内搭' => 'inner', '仅内搭' => 'inner', '只能作内搭' => 'inner', '可作内搭' => 'inner',
            'outer' => 'outer', '外套' => 'outer', '仅外套' => 'outer', '只能作外套' => 'outer', '可作外套' => 'outer',
            'both' => 'both', '两者皆可' => 'both', '均可' => 'both', '内搭外套皆可' => 'both',
        ];
        $roleRelevant = in_array($attributes['category'], ['tops', 'outerwear'], true);
        $topRole = $attributes['top_role'];

        if ($topRole !== null) {
            $mappedRole = $roleMap[mb_strtolower(trim($topRole))] ?? null;

            if ($mappedRole === null || ! in_array($mappedRole, OutfitComposition::TOP_ROLES, true)) {
                $needsReview = $needsReview || $roleRelevant;
            }

            $attributes['top_role'] = $mappedRole;
        }

        if (! $roleRelevant) {
            $attributes['top_role'] = null;
        } elseif ($attributes['top_role'] === null) {
            $needsReview = true;
        }

        foreach (['color', 'secondary_color', 'pattern'] as $field) {
            $type = $field === 'pattern' ? 'pattern' : 'color';
            $option = $resolve($type, $attributes[$field]);
            $attributes[$field] = $option?->code;
            $attributes[$field.'_id'] = $option?->id;
            $attributes[$field.'_label'] = $option?->label;
        }

        foreach (['seasons' => [4, 'season'], 'occasions' => [20, 'occasion']] as $field => [$limit, $type]) {
            $values = $rawAttributes[$field] ?? null;

            if (! is_array($values) || count($values) > $limit) {
                return null;
            }

            foreach ($values as $value) {
                if (! is_string($value) || mb_strlen($value) > 100) {
                    return null;
                }
            }

            $codes = [];
            $ids = [];
            $labels = [];

            foreach ($values as $value) {
                $option = $resolve($type, trim($value));

                if ($option === null) {
                    $needsReview = true;

                    continue;
                }

                if (in_array($option->code, $codes, true)) {
                    continue;
                }

                $codes[] = $option->code;
                $ids[] = $option->id;
                $labels[] = $option->label;
            }

            $needsReview = $needsReview || count($codes) !== count(array_unique(array_map('trim', $values)));
            $attributes[$field] = $codes;
            $attributes[$type.'_ids'] = $ids;
            $attributes[$type.'_labels'] = $labels;
        }

        foreach (array_keys(array_diff_key($limits, ['gender' => true, 'top_role' => true]) + ['seasons' => 0, 'occasions' => 0]) as $field) {
            $score = $rawConfidence[$field] ?? null;

            if (! is_int($score) && ! is_float($score)) {
                return null;
            }

            if ($score < 0 || $score > 1) {
                return null;
            }

            $confidence[$field] = (float) $score;
            $needsReview = $needsReview || $score < 0.7;
        }

        foreach (['gender', 'top_role'] as $field) {
            $score = $rawConfidence[$field] ?? null;

            if ($score === null) {
                $confidence[$field] = 0.0;
                $needsReview = $needsReview || $field === 'gender' || ($field === 'top_role' && $roleRelevant);

                continue;
            }

            if ((! is_int($score) && ! is_float($score)) || $score < 0 || $score > 1) {
                return null;
            }

            $confidence[$field] = (float) $score;

            if ($field === 'gender' || $roleRelevant) {
                $needsReview = $needsReview || $score < 0.7;
            }
        }

        $rawTitle = array_key_exists('suggested_title', $response)
            ? $response['suggested_title']
            : ($rawAttributes['suggested_title'] ?? null);

        if ($rawTitle !== null && ! is_string($rawTitle)) {
            return null;
        }

        $suggestedTitle = null;

        if ($rawTitle !== null) {
            $normalizedTitle = preg_replace('/\s+/u', ' ', trim($rawTitle));

            if (! is_string($normalizedTitle) || $normalizedTitle === '' || mb_strlen($normalizedTitle) > 50) {
                $needsReview = true;
            } else {
                $suggestedTitle = $normalizedTitle;
            }
        } else {
            $needsReview = true;
        }

        $titleScore = $rawConfidence['suggested_title'] ?? null;

        if ($titleScore === null) {
            $confidence['suggested_title'] = 0.0;
            $suggestedTitle = null;
            $needsReview = true;
        } else {
            if ((! is_int($titleScore) && ! is_float($titleScore)) || $titleScore < 0 || $titleScore > 1) {
                return null;
            }

            $confidence['suggested_title'] = (float) $titleScore;

            if ($titleScore < 0.7) {
                $suggestedTitle = null;
                $needsReview = true;
            } elseif ($suggestedTitle === null) {
                $needsReview = true;
            }
        }

        $attributes += ['brand' => null, 'size' => null, 'price' => null];

        return ['suggested_title' => $suggestedTitle, 'attributes' => $attributes, 'confidence' => $confidence, 'needs_review' => $needsReview];
    }
}
