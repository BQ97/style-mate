<?php

use App\Support\RecognitionResultMapper;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('recognition mapping marks unknown labels and low confidence for human review', function () {
    $result = app(RecognitionResultMapper::class)->map([
        'attributes' => [
            'category' => 'unknown category', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null, 'seasons' => ['winter', 'unknown season'],
            'occasions' => ['work'], 'brand' => 'invented',
        ],
        'confidence' => [
            'category' => 0.4, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9, 'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($result['attributes']['category'])->toBeNull()
        ->and($result['attributes']['seasons'])->toBe(['winter'])
        ->and($result['attributes']['brand'])->toBeNull()
        ->and($result['needs_review'])->toBeTrue();
});

test('recognition mapping drops labels outside the pinned taxonomy and requests review', function () {
    $result = app(RecognitionResultMapper::class)->map([
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'chartreuse',
            'secondary_color' => null, 'pattern' => 'checked',
            'seasons' => ['spring', 'monsoon'], 'occasions' => ['work', 'wedding'],
        ],
        'confidence' => [
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9, 'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($result['attributes']['category'])->toBe('tops')
        ->and($result['attributes']['color'])->toBeNull()
        ->and($result['attributes']['pattern'])->toBeNull()
        ->and($result['attributes']['seasons'])->toBe(['spring'])
        ->and($result['attributes']['occasions'])->toBe(['work'])
        ->and($result['needs_review'])->toBeTrue();
});

test('recognition mapping keeps garment gender and top role candidates', function () {
    $result = app(RecognitionResultMapper::class)->map([
        'suggested_title' => '蓝色纯色上衣',
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => '女装', 'top_role' => '仅内搭',
            'seasons' => ['spring'], 'occasions' => ['work'],
        ],
        'confidence' => [
            'suggested_title' => 0.9,
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($result['suggested_title'])->toBe('蓝色纯色上衣')
        ->and($result['confidence']['suggested_title'])->toBe(0.9)
        ->and($result['attributes']['gender'])->toBe('female')
        ->and($result['attributes']['top_role'])->toBe('inner')
        ->and($result['confidence']['gender'])->toBe(0.9)
        ->and($result['confidence']['top_role'])->toBe(0.9)
        ->and($result['needs_review'])->toBeFalse();
});

test('recognition mapping flags missing or uncertain garment gender and top role for review', function () {
    $result = app(RecognitionResultMapper::class)->map([
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => null, 'top_role' => 'base',
            'seasons' => [], 'occasions' => [],
        ],
        'confidence' => [
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9,
            'gender' => 0.4, 'top_role' => 0.5,
            'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($result['attributes']['gender'])->toBeNull()
        ->and($result['attributes']['top_role'])->toBe('base')
        ->and($result['confidence']['gender'])->toBe(0.4)
        ->and($result['confidence']['top_role'])->toBe(0.5)
        ->and($result['needs_review'])->toBeTrue();
});

test('recognition mapping clears garment gender and top role values outside the allowed candidates', function () {
    $result = app(RecognitionResultMapper::class)->map([
        'attributes' => [
            'category' => 'bottoms', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => 'unknown-gender', 'top_role' => 'base',
            'seasons' => [], 'occasions' => [],
        ],
        'confidence' => [
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($result['attributes']['gender'])->toBeNull()
        ->and($result['attributes']['top_role'])->toBeNull()
        ->and($result['needs_review'])->toBeTrue();
});

test('recognition mapping normalizes valid suggested title up to 50 characters', function () {
    $maxTitle = str_repeat('衣', 50);
    $normalized = app(RecognitionResultMapper::class)->map([
        'suggested_title' => "  蓝色\n  圆领\t上衣  ",
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => ['spring'], 'occasions' => ['work'],
        ],
        'confidence' => [
            'suggested_title' => 0.85,
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);
    $boundary = app(RecognitionResultMapper::class)->map([
        'suggested_title' => $maxTitle,
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => ['spring'], 'occasions' => ['work'],
        ],
        'confidence' => [
            'suggested_title' => 0.7,
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($normalized['suggested_title'])->toBe('蓝色 圆领 上衣')
        ->and($normalized['attributes'])->not->toHaveKey('suggested_title')
        ->and($normalized['needs_review'])->toBeFalse()
        ->and($boundary['suggested_title'])->toBe($maxTitle)
        ->and($boundary['needs_review'])->toBeFalse();
});

test('recognition mapping drops blank, oversized, missing, or low-confidence suggested titles for review', function (
    ?string $title,
    ?float $confidence,
) {
    $scores = [
        'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
        'secondary_color' => 0.9, 'pattern' => 0.9,
        'gender' => 0.9, 'top_role' => 0.9,
        'seasons' => 0.9, 'occasions' => 0.9,
    ];
    if ($confidence !== null) {
        $scores['suggested_title'] = $confidence;
    }

    $result = app(RecognitionResultMapper::class)->map([
        'suggested_title' => $title,
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => ['spring'], 'occasions' => ['work'],
        ],
        'confidence' => $scores,
    ]);

    expect($result)->not->toBeNull()
        ->and($result['suggested_title'])->toBeNull()
        ->and($result['needs_review'])->toBeTrue();
})->with([
    'null title' => [null, 0.9],
    'whitespace title' => ['   ', 0.9],
    'over 50 chars' => [str_repeat('衣', 51), 0.9],
    'low confidence' => ['蓝色上衣', 0.69],
    'missing confidence' => ['蓝色上衣', null],
]);

test('recognition mapping rejects malformed suggested title or out-of-range title confidence', function (mixed $title, mixed $confidence) {
    $result = app(RecognitionResultMapper::class)->map([
        'suggested_title' => $title,
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => 'unisex', 'top_role' => 'base',
            'seasons' => [], 'occasions' => [],
        ],
        'confidence' => [
            'suggested_title' => $confidence,
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($result)->toBeNull();
})->with([
    'array title' => [['蓝色上衣'], 0.9],
    'confidence above 1' => ['蓝色上衣', 1.1],
    'negative confidence' => ['蓝色上衣', -0.1],
    'string confidence' => ['蓝色上衣', '0.9'],
]);
