<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function storeTestImage(UploadedFile $file): string
{
    $path = $file->storeAs(date('Ymd'), md5((string) Str::uuid()).'.'.$file->extension());

    if ($path === false) {
        throw new RuntimeException('Failed to store test image.');
    }

    return $path;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function outfitTopSnapshot(string $imageRef, array $overrides = []): array
{
    return [
        'image_ref' => $imageRef,
        'category' => 'tops',
        'gender' => 'unisex',
        'top_role' => 'base',
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function outfitBottomSnapshot(string $imageRef, array $overrides = []): array
{
    return [
        'image_ref' => $imageRef,
        'category' => 'bottoms',
        'subcategory' => 'pants',
        'gender' => 'unisex',
        ...$overrides,
    ];
}

/**
 * Resolve a seeded garment taxonomy option ID by type and stable code.
 */
function taxonomyOptionId(string $type, string $code): int
{
    $id = DB::table('garment_taxonomy_items')
        ->where('type', $type)
        ->where('code', $code)
        ->value('id');

    if ($id === null) {
        throw new RuntimeException("Missing taxonomy option {$type}:{$code}");
    }

    return (int) $id;
}

/**
 * Resolve several seeded garment taxonomy option IDs.
 *
 * @param  list<string>  $codes
 * @return list<int>
 */
function taxonomyOptionIds(string $type, array $codes): array
{
    return array_map(fn (string $code): int => taxonomyOptionId($type, $code), $codes);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function garmentPayload(array $overrides = []): array
{
    return [
        'source' => 'personal',
        'image_ref' => '20260101/example.jpg',
        'category_id' => taxonomyOptionId('category', 'tops'),
        'subcategory_id' => null,
        'color_id' => taxonomyOptionId('color', 'black'),
        'secondary_color_id' => null,
        'pattern_id' => taxonomyOptionId('pattern', 'solid'),
        'gender' => 'unisex',
        'top_role' => 'base',
        'season_ids' => [],
        'occasion_ids' => [],
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function preferencePayload(array $overrides = []): array
{
    return [
        'occasion_ids' => [],
        'styles' => [],
        'preferred_color_ids' => [],
        'avoided_color_ids' => [],
        'season_ids' => [],
        'size_preferences' => [],
        ...$overrides,
    ];
}
