<?php

namespace App\Support;

class RecognitionResultMapper
{
    /**
     * @param  array<string, mixed>  $response
     * @return array{attributes: array<string, mixed>, confidence: array<string, float>, needs_review: bool}|null
     */
    public function map(array $response): ?array
    {
        $rawAttributes = $response['attributes'] ?? null;
        $rawConfidence = $response['confidence'] ?? null;

        if (! is_array($rawAttributes) || ! is_array($rawConfidence)) {
            return null;
        }

        $limits = ['category' => 50, 'subcategory' => 100, 'color' => 50, 'secondary_color' => 50, 'pattern' => 100];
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
        $needsReview = $attributes['category'] === null;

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

            if ($mapped !== null) {
                $mappedSeasons[] = $mapped;
            } else {
                $needsReview = true;
            }
        }

        $mappedSeasons = array_values(array_unique($mappedSeasons));
        $needsReview = $needsReview || count($mappedSeasons) !== count($attributes['seasons']);
        $attributes['seasons'] = $mappedSeasons;

        foreach (array_keys($limits + ['seasons' => 0, 'occasions' => 0]) as $field) {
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

        $attributes += ['brand' => null, 'size' => null, 'price' => null];

        return ['attributes' => $attributes, 'confidence' => $confidence, 'needs_review' => $needsReview];
    }
}
