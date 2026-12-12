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
