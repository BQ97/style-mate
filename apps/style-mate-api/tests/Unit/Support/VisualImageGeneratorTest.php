<?php

use App\Support\VisualGenerationInput;
use App\Support\VisualImageGenerator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;
use InvalidArgumentException;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Image as ImageAttachment;
use Laravel\Ai\Image;
use Laravel\Ai\Prompts\ImagePrompt;
use Tests\TestCase;

uses(TestCase::class);

test('mannequin generation sends a single composite of the garment references', function () {
    Storage::fake('public');
    $mannequin = InterventionImage::createImage(64, 96)->fill('0000ff');
    $firstGarment = InterventionImage::createImage(64, 96)->fill('ff0000');
    $secondGarment = InterventionImage::createImage(64, 96)->fill('00ff00');
    Storage::disk('public')->put('man/dummy.png', (string) $mannequin->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/top.png', (string) $firstGarment->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/pants.png', (string) $secondGarment->encodeUsingFormat(Format::PNG));
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    $previewPaths = VisualImageGenerator::generateAndSaveMannequinPreview(new VisualGenerationInput(
        'mannequin',
        'man/dummy.png',
        'A mannequin in the supplied reference image.',
        ['garments/top.png', 'garments/pants.png'],
        [['category' => 'tops', 'color' => 'red'], ['category' => 'bottoms', 'color' => 'green']],
        'composite',
    ));

    expect(File::exists($previewPaths['composite_path']))->toBeTrue()
        ->and($previewPaths['composite_path'])->toStartWith(storage_path('app/visual-image-previews').DIRECTORY_SEPARATOR)
        ->and(File::exists($previewPaths['generated_path']))->toBeTrue()
        ->and(File::get($previewPaths['generated_path']))->toBe('generated-image');
    $savedComposite = InterventionImage::decodeBinary(File::get($previewPaths['composite_path']));
    expect($savedComposite->width())->toBe(1536)->and($savedComposite->height())->toBe(1024);
    File::delete([$previewPaths['composite_path'], $previewPaths['generated_path']]);

    expect($capturedPrompt->attachments)->toHaveCount(1)
        ->and($capturedPrompt->contains('exactly one complete outfit image'))->toBeTrue()
        ->and($capturedPrompt->contains('Keep a mannequin faceless'))->toBeTrue()
        ->and($capturedPrompt->contains('Subject description: A mannequin in the supplied reference image.'))->toBeTrue()
        ->and($capturedPrompt->contains('category: tops'))->toBeTrue()
        ->and($capturedPrompt->contains('Do not reproduce the grid'))->toBeTrue();

    $composite = InterventionImage::decodeBinary($capturedPrompt->attachments->first()->content());

    expect($composite->width())->toBe(1536)
        ->and($composite->height())->toBe(1024)
        ->and($composite->colorAt(512, 512)->toHex())->toBe('0000ff')
        ->and($composite->colorAt(1280, 256)->toHex())->toBe('ff0000')
        ->and($composite->colorAt(1280, 768)->toHex())->toBe('00ff00');
});

test('try-on generation analyzes the current image and lays out garment references', function (array $garmentRefs, string $layout, array $garmentPixels) {
    Storage::fake('public');
    $person = InterventionImage::createImage(64, 96)->fill('ff0000');
    $shirt = InterventionImage::createImage(64, 96)->fill('00ff00');
    $pants = InterventionImage::createImage(64, 96)->fill('0000ff');
    $coat = InterventionImage::createImage(64, 96)->fill('ffff00');
    Storage::disk('public')->put('person.png', (string) $person->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/shirt.png', (string) $shirt->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/pants.png', (string) $pants->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/coat.png', (string) $coat->encodeUsingFormat(Format::PNG));
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    $previewPaths = VisualImageGenerator::generateAndSaveTryOnPreview(new VisualGenerationInput(
        'person',
        'person.png',
        'A person in the supplied reference image.',
        $garmentRefs,
        [],
        'composite',
    ));

    expect(File::exists($previewPaths['composite_path']))->toBeTrue()
        ->and($previewPaths['composite_path'])->toStartWith(storage_path('app/visual-image-previews').DIRECTORY_SEPARATOR)
        ->and(File::exists($previewPaths['generated_path']))->toBeTrue()
        ->and(File::get($previewPaths['generated_path']))->toBe('generated-image');
    $savedComposite = InterventionImage::decodeBinary(File::get($previewPaths['composite_path']));
    expect($savedComposite->width())->toBe(1536)->and($savedComposite->height())->toBe(1024);
    File::delete([$previewPaths['composite_path'], $previewPaths['generated_path']]);
    expect($capturedPrompt->attachments)->toHaveCount(1)
        ->and($capturedPrompt->contains($layout))->toBeTrue()
        ->and($capturedPrompt->contains('Garment reference 1:'))->toBeTrue()
        ->and($capturedPrompt->contains('carry its fabric continuously from the waist to its original hem'))->toBeTrue()
        ->and($capturedPrompt->contains('one continuous image of the dressed subject'))->toBeTrue();

    $attachment = $capturedPrompt->attachments->first();
    expect($attachment)->toBeInstanceOf(Base64Image::class);
    $composite = InterventionImage::decodeBinary($attachment->content());
    $personPixelX = count($garmentRefs) > 2 ? 384 : 512;

    expect($composite->width())->toBe(1536)
        ->and($composite->height())->toBe(1024)
        ->and($composite->colorAt($personPixelX, 512)->toHex())->toBe('ff0000');

    foreach ($garmentPixels as [$x, $y, $color]) {
        expect($composite->colorAt($x, $y)->toHex())->toBe($color);
    }
})->with([
    'one centered garment' => [
        ['garments/pants.png'],
        'Use the garment in the centered right-hand reference.',
        [[1280, 512, '0000ff']],
    ],
    'two stacked garments' => [
        ['garments/pants.png', 'garments/shirt.png'],
        'Use the garment in the upper-right reference and the garment in the lower-right reference.',
        [[1280, 256, '0000ff'], [1280, 768, '00ff00']],
    ],
    'three garments in two columns' => [
        ['garments/shirt.png', 'garments/pants.png', 'garments/coat.png'],
        'Read the right-hand garment grid from left to right, row by row, starting at the top.',
        [[940, 220, '00ff00'], [1320, 220, '0000ff'], [940, 730, 'ffff00']],
    ],
]);

test('separate mode scales oversized images and preserves attachment order and source files', function () {
    Storage::fake('public');
    $sourceImages = [
        'person.png' => [64, 96, 'ff0000'],
        'garments/pants.png' => [1200, 1235, '00ff00'],
        'garments/shirt.png' => [1800, 800, '0000ff'],
    ];
    $originalContents = [];

    foreach ($sourceImages as $ref => [$width, $height, $color]) {
        $originalContents[$ref] = (string) InterventionImage::createImage($width, $height)->fill($color)->encodeUsingFormat(Format::PNG);
        Storage::disk('public')->put($ref, $originalContents[$ref]);
    }
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    $previewPaths = VisualImageGenerator::generateAndSaveTryOnPreview(new VisualGenerationInput(
        'person',
        'person.png',
        'A person in the supplied reference image.',
        ['garments/pants.png', 'garments/shirt.png'],
        [],
        'separate',
    ));

    expect($capturedPrompt->attachments)->toHaveCount(3)
        ->and($capturedPrompt->attachments[0])->toBeInstanceOf(ImageAttachment::class)
        ->and($capturedPrompt->attachments[0]->path)->toBe('person.png')
        ->and($capturedPrompt->attachments[1])->toBeInstanceOf(Base64Image::class)
        ->and($capturedPrompt->attachments[2])->toBeInstanceOf(Base64Image::class)
        ->and($capturedPrompt->contains('The following 2 images are individual garment references'))->toBeTrue()
        ->and($capturedPrompt->contains('Garment reference 1:'))->toBeTrue()
        ->and($capturedPrompt->contains('Garment reference 2:'))->toBeTrue()
        ->and($capturedPrompt->contains('Keep a mannequin faceless'))->toBeTrue();

    foreach ([1 => ['00ff00', 1200 / 1235], 2 => ['0000ff', 1800 / 800]] as $index => [$color, $ratio]) {
        $attachment = InterventionImage::decodeBinary($capturedPrompt->attachments[$index]->content());
        expect($attachment->width())->toBeLessThanOrEqual(1536)
            ->and($attachment->height())->toBeLessThanOrEqual(1024)
            ->and($attachment->colorAt(intdiv($attachment->width(), 2), intdiv($attachment->height(), 2))->toHex())->toBe($color)
            ->and(abs($attachment->width() / $attachment->height() - $ratio))->toBeLessThan(0.002);
    }

    foreach ($originalContents as $ref => $contents) {
        expect(Storage::disk('public')->get($ref))->toBe($contents);
    }

    expect(File::exists($previewPaths['composite_path']))->toBeTrue()
        ->and(File::get($previewPaths['generated_path']))->toBe('generated-image');
    File::delete([$previewPaths['composite_path'], $previewPaths['generated_path']]);
});

test('generation requires at least one garment', function () {
    expect(fn () => new VisualGenerationInput(
        'mannequin',
        'man/dummy.png',
        'A mannequin in the supplied reference image.',
        [],
        [],
        'composite',
    ))->toThrow(InvalidArgumentException::class);
});

test('generation rejects attributes that do not match the reference order', function () {
    expect(fn () => new VisualGenerationInput(
        'person',
        'person.png',
        'A person in the supplied reference image.',
        ['one.png', 'two.png'],
        [['color' => 'red']],
        'composite',
    ))
        ->toThrow(InvalidArgumentException::class);
});

test('generation input rejects an unsupported prompt template version', function () {
    expect(fn () => new VisualGenerationInput(
        'person',
        'person.png',
        'A person standing indoors',
        ['garments/top.png'],
        [],
        'composite',
        'visual-generation-v2',
    ))->toThrow(InvalidArgumentException::class, 'The prompt template version is not supported.');
});

test('generation changes the image prompt when subject and garment attributes change', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garment.png', $image);
    $prompts = [];
    Image::fake(function (ImagePrompt $prompt) use (&$prompts): string {
        $prompts[] = $prompt->prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        'standing by a window',
        ['garment.png'],
        [['color' => 'red', 'subcategory' => 'coat']],
        'composite',
    ));
    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        'sitting in a garden',
        ['garment.png'],
        [['color' => 'blue', 'subcategory' => 'coat']],
        'composite',
    ));

    expect($prompts)->toHaveCount(2)
        ->and($prompts[0])->toContain('standing by a window', 'color: red', 'coat')
        ->and($prompts[1])->toContain('sitting in a garden', 'color: blue', 'coat')
        ->and($prompts[0])->not->toBe($prompts[1]);
});

test('generation keeps garment attributes attached to their reference order and sanitizes empty values', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/coat.png', $image);
    Storage::disk('public')->put('garments/trousers.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        'standing person',
        ['garments/coat.png', 'garments/trousers.png'],
        [
            ['category' => 'outerwear', 'color' => 'navy', 'secondary_color' => ''],
            ['category' => 'bottoms', 'color' => '  ', 'pattern' => str_repeat('x', 300)],
        ],
        'separate',
    ));

    expect($capturedPrompt->prompt)
        ->toContain('Garment reference 1: confirmed attributes [category: outerwear; color: navy]')
        ->toContain('Garment reference 2: confirmed attributes [category: bottoms; pattern:')
        ->not->toContain('Garment reference 1: confirmed attributes [category: outerwear; color: navy]. Apply these details only to garment 2.');
});

test('generation rejects a missing public image reference', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Image::fake();

    expect(fn () => VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        'standing person',
        ['missing.png'],
        [],
        'composite',
    )))->toThrow(InvalidArgumentException::class);
    Image::assertNothingGenerated();
});
