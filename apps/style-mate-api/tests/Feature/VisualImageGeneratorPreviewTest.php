<?php

use App\Support\VisualGenerationInput;
use App\Support\VisualImageGenerator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;

test('real image preview saves input and generated images for visual comparison', function (string $case, string $scene, string $subjectRef, string $mode): void {
    if (getenv('RUN_VISUAL_IMAGE_PREVIEW') !== '1') {
        $this->markTestSkipped('Set RUN_VISUAL_IMAGE_PREVIEW=1 to call the real image provider.');
    }

    $garmentRefs = ['yf/2.jpg', 'kz/4.jpg'];
    $missingRefs = array_values(array_filter(
        [$subjectRef, ...$garmentRefs],
        fn (string $ref): bool => ! Storage::disk('public')->exists($ref),
    ));
    expect($missingRefs)->toBe([]);

    $description = $scene === 'mannequin'
        ? 'A mannequin in the supplied reference image.'
        : 'A person in the supplied reference image.';
    $input = new VisualGenerationInput($scene, $subjectRef, $description, $garmentRefs, [], $mode);
    $previewPaths = $scene === 'mannequin'
        ? VisualImageGenerator::generateAndSaveMannequinPreview($input)
        : VisualImageGenerator::generateAndSaveTryOnPreview($input);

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
        'subject_ref' => $subjectRef,
        'garment_refs' => $garmentRefs,
        'mode' => $mode,
        'composite_preview_path' => $previewPaths['composite_path'],
        'generated_path' => $previewPaths['generated_path'],
    ];
    expect(File::put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)))->not->toBeFalse();
    fwrite(STDOUT, "\n{$case}: {$manifestPath}\n");
})->with([
    'mannequin single image' => ['mannequin-single', 'mannequin', 'man/dummy.png', 'composite'],
    'mannequin multiple images' => ['mannequin-multiple', 'mannequin', 'man/dummy.png', 'separate'],
    'person single image' => ['person-single', 'person', 'man/1.jpg', 'composite'],
    'person multiple images' => ['person-multiple', 'person', 'man/1.jpg', 'separate'],
]);
