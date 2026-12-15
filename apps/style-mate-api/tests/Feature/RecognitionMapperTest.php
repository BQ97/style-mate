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
        'attributes' => [
            'category' => 'tops', 'subcategory' => null, 'color' => 'blue',
            'secondary_color' => null, 'pattern' => null,
            'gender' => '女装', 'top_role' => '仅内搭',
            'seasons' => ['spring'], 'occasions' => ['work'],
        ],
        'confidence' => [
            'category' => 0.9, 'subcategory' => 0.9, 'color' => 0.9,
            'secondary_color' => 0.9, 'pattern' => 0.9,
            'gender' => 0.9, 'top_role' => 0.9,
            'seasons' => 0.9, 'occasions' => 0.9,
        ],
    ]);

    expect($result['attributes']['gender'])->toBe('female')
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
