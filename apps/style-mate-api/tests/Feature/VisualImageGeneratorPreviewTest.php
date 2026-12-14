<?php

use App\Support\VisualImageGenerator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;

test('real image preview saves input and generated images for visual comparison', function (string $case, string $personRef, bool $retry): void {
    if (getenv('RUN_VISUAL_IMAGE_PREVIEW') !== '1') {
        $this->markTestSkipped('Set RUN_VISUAL_IMAGE_PREVIEW=1 to call the real image provider.');
    }

    $garmentRefs = ['yf/2.jpg', 'kz/4.jpg'];
    $missingRefs = array_values(array_filter(
        [$personRef, ...$garmentRefs],
        fn (string $ref): bool => ! Storage::disk('public')->exists($ref),
    ));
    expect($missingRefs)->toBe([]);

    $previewPaths = VisualImageGenerator::generateAndSaveTryOnPreview(
        $personRef,
        $garmentRefs,
        retry: $retry,
    );

    expect(File::exists($previewPaths['composite_path']))->toBeTrue()
        ->and(File::exists($previewPaths['generated_path']))->toBeTrue();
    $composite = InterventionImage::decodeBinary(File::get($previewPaths['composite_path']));
    $generated = InterventionImage::decodeBinary(File::get($previewPaths['generated_path']));
    expect($composite->width())->toBe(1536)
        ->and($composite->height())->toBe(1024);
    expect($generated->width())->toBeGreaterThan(0)
        ->and($generated->height())->toBeGreaterThan(0);

    $manifestPath = storage_path("app/visual-image-previews/manual-{$case}.json");
    $manifest = [
        'person_ref' => $personRef,
        'garment_refs' => $garmentRefs,
        'mode' => $retry ? 'multiple_images' : 'single_composite',
        'composite_preview_path' => $previewPaths['composite_path'],
        'generated_path' => $previewPaths['generated_path'],
    ];
    expect(File::put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)))->not->toBeFalse();
    fwrite(STDOUT, "\n{$case}: {$manifestPath}\n");
})->with([
    'mannequin single image' => ['mannequin-single', 'man/dummy.png', false],
    'mannequin multiple images' => ['mannequin-multiple', 'man/dummy.png', true],
    'person single image' => ['person-single', 'man/1.jpg', false],
    'person multiple images' => ['person-multiple', 'man/1.jpg', true],
]);
