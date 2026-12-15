<?php

namespace App\Support;

class RecognitionResultMapper
{
    public function __construct(public GarmentTaxonomy $taxonomy) {}

    /**
     * @param  array<string, mixed>  $response
     * @return array{attributes: array<string, mixed>, confidence: array<string, float>, needs_review: bool}|null
     */
    public function map(array $response, ?int $versionId = null): ?array
    {
        $rawAttributes = $response['attributes'] ?? null;
        $rawConfidence = $response['confidence'] ?? null;

        if (! is_array($rawAttributes) || ! is_array($rawConfidence)) {
            return null;
        }

        $codes = $this->taxonomy->codes($versionId);

        if ($codes['category'] === []) {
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

        $category = strtolower((string) $attributes['category']);
        $categories = [
            'top' => 'tops', 'tops' => 'tops', '上衣' => 'tops',
            'bottom' => 'bottoms', 'bottoms' => 'bottoms', '裤装' => 'bottoms',
            'outerwear' => 'outerwear', '外套' => 'outerwear',
            'dress' => 'dresses', 'dresses' => 'dresses', '连衣裙' => 'dresses',
            'shoe' => 'shoes', 'shoes' => 'shoes', '鞋' => 'shoes',
            'accessory' => 'accessories', 'accessories' => 'accessories', '配饰' => 'accessories',
            'other' => 'other', '其他' => 'other',
        ];
        $attributes['category'] = $categories[$category] ?? null;
        $needsReview = $attributes['category'] === null
            || ! in_array($attributes['category'], $codes['category'], true);

        if ($needsReview) {
            $attributes['category'] = null;
        }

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

        $subcategory = $attributes['subcategory'];
        $allowedSubcategories = $codes['subcategory'][$attributes['category']] ?? [];

        if ($subcategory !== null && $allowedSubcategories !== [] && ! in_array($subcategory, $allowedSubcategories, true)) {
            $attributes['subcategory'] = null;
            $needsReview = true;
        }

        foreach (['color', 'secondary_color', 'pattern'] as $field) {
            $value = $attributes[$field];

            if ($value === null) {
                continue;
            }

            $attributes[$field] = strtolower($value);
            $type = $field === 'pattern' ? 'pattern' : 'color';

            if (! in_array($attributes[$field], $codes[$type], true)) {
                $attributes[$field] = null;
                $needsReview = true;
            }
        }

        foreach (['seasons' => 4, 'occasions' => 20] as $field => $limit) {
            $values = $rawAttributes[$field] ?? null;

            if (! is_array($values) || count($values) > $limit) {
                return null;
            }

            foreach ($values as $value) {
                if (! is_string($value) || mb_strlen($value) > 100) {
                    return null;
                }
            }

            $attributes[$field] = array_values(array_unique(array_filter(array_map('trim', $values))));
        }

        $seasonMap = [
            'spring' => 'spring', '春' => 'spring', '春季' => 'spring',
            'summer' => 'summer', '夏' => 'summer', '夏季' => 'summer',
            'autumn' => 'autumn', 'fall' => 'autumn', '秋' => 'autumn', '秋季' => 'autumn',
            'winter' => 'winter', '冬' => 'winter', '冬季' => 'winter',
        ];
        $mappedSeasons = [];

        foreach ($attributes['seasons'] as $season) {
            $mapped = $seasonMap[strtolower($season)] ?? null;

            if ($mapped !== null && in_array($mapped, $codes['season'], true)) {
                $mappedSeasons[] = $mapped;
            } else {
                $needsReview = true;
            }
        }

        $mappedSeasons = array_values(array_unique($mappedSeasons));
        $needsReview = $needsReview || count($mappedSeasons) !== count($attributes['seasons']);
        $attributes['seasons'] = $mappedSeasons;

        $mappedOccasions = [];

        foreach ($attributes['occasions'] as $occasion) {
            $mapped = strtolower($occasion);

            if (in_array($mapped, $codes['occasion'], true)) {
                $mappedOccasions[] = $mapped;
            } else {
                $needsReview = true;
            }
        }

        $mappedOccasions = array_values(array_unique($mappedOccasions));
        $needsReview = $needsReview || count($mappedOccasions) !== count($attributes['occasions']);
        $attributes['occasions'] = $mappedOccasions;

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

        $attributes += ['brand' => null, 'size' => null, 'price' => null];

        return ['attributes' => $attributes, 'confidence' => $confidence, 'needs_review' => $needsReview];
    }
}
