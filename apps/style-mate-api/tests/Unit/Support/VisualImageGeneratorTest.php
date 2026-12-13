<?php

use App\Ai\Agents\RecognitionAgent;
use App\Support\VisualImageGenerator;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Format;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;
use InvalidArgumentException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Image as ImageAttachment;
use Laravel\Ai\Image;
use Laravel\Ai\Prompts\AgentPrompt;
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

    $previewPaths = VisualImageGenerator::generateAndSaveMannequinPreview(['garments/top.png', 'garments/pants.png']);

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
        ->and($capturedPrompt->contains('Do not reproduce the grid'))->toBeTrue();

    $composite = InterventionImage::decodeBinary($capturedPrompt->attachments->first()->content());

    expect($composite->width())->toBe(1536)
        ->and($composite->height())->toBe(1024)
        ->and($composite->colorAt(512, 512)->toHex())->toBe('0000ff')
        ->and($composite->colorAt(1280, 256)->toHex())->toBe('ff0000')
        ->and($composite->colorAt(1280, 768)->toHex())->toBe('00ff00');
});

test('try-on generation describes the garment cells in its composite', function (array $garmentRefs, array $attributes, string $layout, array $garmentPixels, ?array $recognized = null) {
    Storage::fake('public');
    $person = InterventionImage::createImage(64, 96)->fill('ff0000');
    $shirt = InterventionImage::createImage(64, 96)->fill('00ff00');
    $pants = InterventionImage::createImage(64, 96)->fill('0000ff');
    $coat = InterventionImage::createImage(64, 96)->fill('ffff00');
    Storage::disk('public')->put('person.png', (string) $person->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/shirt.png', (string) $shirt->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/pants.png', (string) $pants->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/coat.png', (string) $coat->encodeUsingFormat(Format::PNG));
    Exceptions::fake();

    if ($recognized !== null) {
        RecognitionAgent::fake(array_map(fn (array $item): array => ['attributes' => $item], $recognized))->preventStrayPrompts();
    } elseif ($attributes === []) {
        RecognitionAgent::fake(fn () => throw ProviderConnectionException::forProvider('test'));
    } else {
        RecognitionAgent::fake()->preventStrayPrompts();
    }

    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    $previewPaths = VisualImageGenerator::generateAndSaveTryOnPreview('person.png', $garmentRefs, $attributes);

    expect(File::exists($previewPaths['composite_path']))->toBeTrue()
        ->and($previewPaths['composite_path'])->toStartWith(storage_path('app/visual-image-previews').DIRECTORY_SEPARATOR)
        ->and(File::exists($previewPaths['generated_path']))->toBeTrue()
        ->and(File::get($previewPaths['generated_path']))->toBe('generated-image');
    $savedComposite = InterventionImage::decodeBinary(File::get($previewPaths['composite_path']));
    expect($savedComposite->width())->toBe(1536)->and($savedComposite->height())->toBe(1024);
    File::delete([$previewPaths['composite_path'], $previewPaths['generated_path']]);

    if ($attributes === []) {
        RecognitionAgent::assertPromptedTimes(count($garmentRefs));

        foreach ($garmentRefs as $ref) {
            RecognitionAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->count() === 1
                && $prompt->attachments->first()->path === $ref);
        }
    } else {
        RecognitionAgent::assertNeverPrompted();
    }

    if ($attributes === [] && $recognized === null) {
        Exceptions::assertReported(ProviderConnectionException::class);
    }

    expect($capturedPrompt->attachments)->toHaveCount(1)
        ->and($capturedPrompt->contains($layout))->toBeTrue()
        ->and($capturedPrompt->contains('carry its fabric continuously from the waist to its original hem'))->toBeTrue()
        ->and($capturedPrompt->contains('old underlayers, neckwear, and collars'))->toBeTrue()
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
    'one centered reference when the recognition provider is unavailable' => [
        ['garments/pants.png'],
        [],
        'The garment is in the centered right-hand reference.',
        [[1280, 512, '0000ff']],
    ],
    'two stacked references with the lower garment supplied first' => [
        ['garments/pants.png', 'garments/shirt.png'],
        [['category' => 'bottoms', 'subcategory' => 'flared_jeans', 'color' => 'black'], ['category' => 'tops', 'pattern' => 'striped']],
        'The black flared jeans is in the upper-right reference and the striped top is in the lower-right reference.',
        [[1280, 256, '0000ff'], [1280, 768, '00ff00']],
    ],
    'two references with attributes inferred from the garment photos' => [
        ['garments/shirt.png', 'garments/pants.png'],
        [],
        'The white hoodie is in the upper-right reference and the black full-length trousers is in the lower-right reference.',
        [[1280, 256, '00ff00'], [1280, 768, '0000ff']],
        [['subcategory' => 'hoodie', 'color' => 'white'], ['subcategory' => 'full-length trousers', 'color' => 'black']],
    ],
    'three references in two columns' => [
        ['garments/shirt.png', 'garments/pants.png', 'garments/coat.png'],
        [['category' => 'tops'], [], ['category' => 'outerwear', 'color' => 'yellow']],
        'Read the right-hand garment grid from left to right, row by row, starting at the top: top; garment; yellow outerwear.',
        [[940, 220, '00ff00'], [1320, 220, '0000ff'], [940, 730, 'ffff00']],
    ],
]);

test('retry mode sends the person and each garment as separate ordered images', function () {
    Storage::fake('public');
    foreach (['person.png', 'garments/pants.png', 'garments/shirt.png'] as $ref) {
        Storage::disk('public')->put($ref, (string) InterventionImage::createImage(64, 96)->fill('ff0000')->encodeUsingFormat(Format::PNG));
    }
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    $previewPaths = VisualImageGenerator::generateAndSaveTryOnPreview('person.png', [
        'garments/pants.png',
        'garments/shirt.png',
    ], [
        ['subcategory' => 'flared jeans', 'color' => 'black'],
        ['category' => 'tops', 'color' => 'white'],
    ], retry: true);

    expect($capturedPrompt->attachments)->toHaveCount(3)
        ->and($capturedPrompt->attachments->pluck('path')->all())->toBe(['person.png', 'garments/pants.png', 'garments/shirt.png'])
        ->and($capturedPrompt->attachments->every(fn ($attachment): bool => $attachment instanceof ImageAttachment && $attachment->disk === 'public'))->toBeTrue()
        ->and($capturedPrompt->contains('image 2: black flared jeans; image 3: white top'))->toBeTrue()
        ->and($capturedPrompt->contains('Keep a mannequin faceless'))->toBeTrue();
    expect(File::exists($previewPaths['composite_path']))->toBeTrue()
        ->and(File::get($previewPaths['generated_path']))->toBe('generated-image');
    File::delete([$previewPaths['composite_path'], $previewPaths['generated_path']]);
});

test('generation requires at least one garment', function () {
    expect(fn () => VisualImageGenerator::generate([]))->toThrow(InvalidArgumentException::class);
});
