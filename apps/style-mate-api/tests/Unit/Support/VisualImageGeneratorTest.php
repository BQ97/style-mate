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
        '参考图中的假人。',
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
        ->and($capturedPrompt->contains('且仅生成一张完整穿搭图'))->toBeTrue()
        ->and($capturedPrompt->contains('主体为假人时保持无面部'))->toBeTrue()
        ->and($capturedPrompt->contains('主体描述：参考图中的假人。'))->toBeTrue()
        ->and($capturedPrompt->contains('类别: 上衣'))->toBeTrue()
        ->and($capturedPrompt->contains('不得复现网格'))->toBeTrue();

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
    $scarf = InterventionImage::createImage(64, 96)->fill('ff00ff');
    Storage::disk('public')->put('person.png', (string) $person->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/shirt.png', (string) $shirt->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/pants.png', (string) $pants->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/coat.png', (string) $coat->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/scarf.png', (string) $scarf->encodeUsingFormat(Format::PNG));
    $garmentColors = [
        'garments/shirt.png' => ['green', '绿色'],
        'garments/pants.png' => ['blue', '蓝色'],
        'garments/coat.png' => ['yellow', '黄色'],
        'garments/scarf.png' => ['magenta', '以参考图为准'],
    ];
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
        array_map(fn (string $ref): array => ['color' => $garmentColors[$ref][0]], $garmentRefs),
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
        ->and($capturedPrompt->contains('衣物参考 1'))->toBeTrue()
        ->and($capturedPrompt->contains('从腰部连续延伸至参考图所示的下摆长度'))->toBeTrue()
        ->and($capturedPrompt->contains('穿搭主体图'))->toBeTrue();

    foreach ($garmentRefs as $index => $ref) {
        $number = $index + 1;
        expect($capturedPrompt->prompt)->toContain("衣物参考 {$number}：已确认属性 [主色: {$garmentColors[$ref][1]}");
    }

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
        '衣物参考 1 位于右侧居中区域。',
        [[1280, 512, '0000ff']],
    ],
    'two stacked garments' => [
        ['garments/pants.png', 'garments/shirt.png'],
        '衣物参考 1 位于右上区域，衣物参考 2 位于右下区域。',
        [[1280, 256, '0000ff'], [1280, 768, '00ff00']],
    ],
    'three garments in two columns' => [
        ['garments/shirt.png', 'garments/pants.png', 'garments/coat.png'],
        '衣物参考 1 位于右侧网格左上，衣物参考 2 位于右侧网格右上，衣物参考 3 位于右侧网格左下。',
        [[940, 220, '00ff00'], [1320, 220, '0000ff'], [940, 730, 'ffff00']],
    ],
    'four garments in two columns' => [
        ['garments/shirt.png', 'garments/pants.png', 'garments/coat.png', 'garments/scarf.png'],
        '衣物参考 1 位于右侧网格左上，衣物参考 2 位于右侧网格右上，衣物参考 3 位于右侧网格左下，衣物参考 4 位于右侧网格右下。',
        [[940, 220, '00ff00'], [1320, 220, '0000ff'], [940, 730, 'ffff00'], [1320, 730, 'ff00ff']],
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
        ->and($capturedPrompt->contains('后续 2 张附件按顺序分别是衣物参考'))->toBeTrue()
        ->and($capturedPrompt->contains('衣物参考 1'))->toBeTrue()
        ->and($capturedPrompt->contains('衣物参考 2'))->toBeTrue()
        ->and($capturedPrompt->contains('主体为假人时保持无面部'))->toBeTrue();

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
        'visual-generation-v5',
    ))->toThrow(InvalidArgumentException::class, 'The prompt template version is not supported.');
});

test('generation input accepts seed and user inference parameters', function () {
    $input = new VisualGenerationInput(
        'person',
        'person.png',
        '真人，正面站立。',
        ['garments/top.png'],
        [],
        'composite',
        VisualGenerationInput::PROMPT_TEMPLATE_VERSION,
        ['seed' => 42, 'user' => 'sm_user'],
    );

    expect($input->inferenceParameters)->toBe([
        'size' => '1024x1024',
        'num_inference_steps' => 4,
        'guidance_scale' => 1,
        'seed' => 42,
        'user' => 'sm_user',
    ]);
});

test('generation input rejects invalid seed and user inference parameters', function (array $parameters, string $message) {
    expect(fn () => new VisualGenerationInput(
        'person',
        'person.png',
        '真人，正面站立。',
        ['garments/top.png'],
        [],
        'composite',
        VisualGenerationInput::PROMPT_TEMPLATE_VERSION,
        $parameters,
    ))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'negative seed' => [['seed' => -1], 'Inference parameters are invalid.'],
    'non-integer seed' => [['seed' => '42'], 'Inference parameters are invalid.'],
    'seed out of range' => [['seed' => 4294967296], 'Inference parameters are invalid.'],
    'empty user' => [['user' => '  '], 'Inference parameters are invalid.'],
    'user with null byte' => [['user' => "user\0"], 'Inference parameters are invalid.'],
    'user over 256 characters' => [['user' => str_repeat('a', 257)], 'Inference parameters are invalid.'],
    'unknown parameter' => [['prompt' => 'override'], 'Inference parameters contain unsupported options.'],
]);

test('try-on replacement prompt uses Chinese garment descriptions and does not rely on missing main color', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/coat.png', $image);
    Storage::disk('public')->put('garments/hoodie.png', $image);
    Storage::disk('public')->put('garments/jeans.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '真人；姿态：standing；构图：full body；背景：studio；原有服装全部替换为衣物参考，不得保留原服装。',
        ['garments/coat.png', 'garments/hoodie.png', 'garments/jeans.png'],
        [
            ['category' => 'outerwear', 'subcategory' => 'track jacket', 'color' => null, 'secondary_color' => 'brown', 'pattern' => 'striped'],
            ['category' => 'tops', 'subcategory' => 'hoodie', 'color' => 'white', 'secondary_color' => 'blue'],
            ['category' => 'bottoms', 'subcategory' => 'jeans', 'color' => 'black', 'pattern' => 'solid'],
        ],
        'composite',
    ));

    expect($capturedPrompt->prompt)
        ->toContain('衣物参考 1：已确认属性 [类别: 外套；子类别: 运动外套；辅色（点缀色）: 棕色；图案: 条纹]')
        ->toContain('主色未提供，以对应参考图为准；辅色不能替代主色')
        ->toContain('衣物参考 2：已确认属性 [类别: 上衣；子类别: 连帽衫；主色: 白色；辅色（点缀色）: 蓝色]')
        ->toContain('衣物参考 3：已确认属性 [类别: 下装；子类别: 牛仔裤；主色: 黑色；图案: 纯色]')
        ->toContain('穿着层次：第 1 件是外套，穿在最外层上身，替换原有上身服装；覆盖在第 2 件上衣外面，并保持参考图的开合状态：参考图敞开时不得拉合，要露出内搭的帽子、领口和胸前细节；第 2 件是上衣，穿在上身，替换原有上身服装；穿在第 1 件外套里面，露出帽子、领口、胸前图案或下摆；第 3 件是裤子，穿在下身，替换原有下装；保持参考图的腰部、裤腿、裤脚、版型、长度和材质，不得改短或画成其他下装。')
        ->toContain('全部 3 件衣物同时穿上，不得遗漏')
        ->toContain('右侧每个单元格中的衣物都要实际穿到主体身上')
        ->toContain('参考图敞开时不得拉合')
        ->toContain('内搭的袖口被外套遮住时，不要为了展示图案把内搭图案移到外套上')
        ->toContain('衣物本身的印花和文字标识必须保留')
        ->not->toContain('当前服装', 'track jacket', 'hoodie', 'brown', 'striped', 'standing', 'studio');
});

test('mannequin replacement prompt distinguishes a skirt and stockings from pants', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('man/dummy.png', $image);
    Storage::disk('public')->put('garments/skirt.png', $image);
    Storage::disk('public')->put('garments/stockings.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'mannequin',
        'man/dummy.png',
        '参考图中的假人。',
        ['garments/skirt.png', 'garments/stockings.png'],
        [
            ['category' => 'bottoms', 'subcategory' => 'midi skirt', 'color' => 'navy'],
            ['category' => 'accessories', 'subcategory' => 'stockings', 'color' => 'black'],
        ],
        'composite',
    ));

    expect($capturedPrompt->prompt)
        ->toContain('衣物参考 1：已确认属性 [类别: 下装；子类别: 中长半身裙；主色: 藏蓝色]')
        ->toContain('衣物参考 2：已确认属性 [类别: 配饰；子类别: 丝袜；主色: 黑色]')
        ->toContain('第 1 件是半身裙，穿在下身，替换原有下装；保持参考图的腰线、裙长、裙摆位置和轮廓，不得改短为短裙、超短裙或短裤，也不得画成裤子')
        ->toContain('第 2 件是丝袜，穿在腿部，按参考图保持袜口高度和覆盖范围；若参考图是连裤袜，必须从腰部连续覆盖大腿、膝盖、小腿至脚部，不得截短为膝下袜、中筒袜或短袜；替换原有袜子或打底，不得遗漏，也不得画成下装裤子或鞋子')
        ->toContain('半身裙必须保持参考图的腰线、裙长、裙摆位置和轮廓，不得改短为短裙、超短裙或短裤，也不得画成裤子')
        ->toContain('丝袜应按参考图穿在腿部，保持参考图的袜口高度和覆盖范围；若参考图是连裤袜，必须从腰部连续覆盖大腿、膝盖、小腿至脚部，不得截短为膝下袜、中筒袜或短袜')
        ->toContain('第 1 件裙装穿在第 2 件丝袜外面，丝袜在裙摆以上被裙装覆盖、在裙摆以下可见，两件是独立衣物，不得把裙装与丝袜合并成连裤袜、打底裤或裤子；保持参考图的裙长和丝袜袜口高度，不得为了展示丝袜而缩短裙长、抬高或降低袜口')
        ->toContain('全部 2 件衣物同时穿上，不得遗漏');
});

test('try-on pants prompt forbids unselected stockings without applying irrelevant skirt or outerwear rules', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/sweater.png', $image);
    Storage::disk('public')->put('garments/coat.png', $image);
    Storage::disk('public')->put('garments/jeans.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '真人；姿态：正面站立；构图：全身；背景：夜间街道；原有服装全部替换为衣物参考，不得保留原服装。',
        ['garments/sweater.png', 'garments/coat.png', 'garments/jeans.png'],
        [
            ['category' => 'tops', 'subcategory' => 'V领套头针织毛衣', 'color' => '粉色'],
            ['category' => 'outerwear', 'subcategory' => '连帽外套', 'color' => '粉色'],
            ['category' => 'bottoms', 'subcategory' => 'baggy barrel-leg jeans', 'color' => '黑色'],
        ],
        'composite',
    ));

    expect($capturedPrompt->prompt)
        ->toContain('本次未选择丝袜')
        ->toContain('主体原图已有的丝袜、连裤袜或打底裤也必须移除')
        ->toContain('裤装应从腰部连续延伸至参考图所示的下摆长度')
        ->toContain('第 3 件是裤子')
        ->toContain('Pants in item 3 must stay full-length')
        ->toContain('No stockings, tights, leggings or socks are selected')
        ->not->toContain('Selected hosiery')
        ->not->toContain('The selected skirt or dress')
        ->not->toContain('丝袜应按参考图')
        ->not->toContain('丝袜应穿')
        ->not->toContain('半身裙必须')
        ->not->toContain('若有外套')
        ->not->toContain('若有上衣');
});

test('try-on prompt without outerwear or skirt does not mention those garment rules', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/hoodie.png', $image);
    Storage::disk('public')->put('garments/jeans.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '真人；姿态：正面站立；构图：全身；背景：夜间街道；原有服装全部替换为衣物参考，不得保留原服装。',
        ['garments/hoodie.png', 'garments/jeans.png'],
        [
            ['category' => 'tops', 'subcategory' => '连帽卫衣', 'color' => '白色'],
            ['category' => 'bottoms', 'subcategory' => 'jeans', 'color' => '蓝色'],
        ],
        'composite',
    ));

    expect($capturedPrompt->prompt)
        ->toContain('本次未选择丝袜')
        ->toContain('第 1 件是上衣，穿在上身，替换原有上身服装')
        ->toContain('No stockings, tights, leggings or socks are selected')
        ->toContain('Pants in item 2 must stay full-length')
        ->not->toContain('Selected hosiery')
        ->not->toContain('outerwear')
        ->not->toContain('skirt')
        ->not->toContain('dress')
        ->not->toContain('丝袜应按参考图')
        ->not->toContain('丝袜应穿')
        ->not->toContain('外套')
        ->not->toContain('半身裙')
        ->not->toContain('裙摆');
});

test('try-on prompt keeps a long subject description when original stockings are unselected', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/jeans.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });
    $subjectDescription = '真人；姿态：正面站立，主体原图腿部穿黑色丝袜；构图：全身；背景：夜间街道，两侧停放多辆汽车，后方有行人、店面和亮起的霓虹灯牌，地面为铺装路面；'.str_repeat('背景细节', 80);

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        $subjectDescription,
        ['garments/jeans.png'],
        [['category' => 'bottoms', 'subcategory' => 'jeans', 'color' => '黑色']],
        'composite',
    ));

    expect(VisualGenerationInput::MAX_SUBJECT_DESCRIPTION_LENGTH)->toBe(2000)
        ->and(mb_strlen($subjectDescription))->toBeLessThanOrEqual(2000)
        ->and($capturedPrompt->prompt)->toContain($subjectDescription)
        ->and($capturedPrompt->prompt)->toContain('本次未选择丝袜')
        ->and($capturedPrompt->prompt)->toContain('No stockings, tights, leggings or socks are selected')
        ->and($capturedPrompt->prompt)->toContain('remove any that appear in the original clothing, including the subject original photo')
        ->and($capturedPrompt->prompt)->not->toContain('丝袜应按参考图');
});

test('try-on prompt ties selected stockings to their own reference in a dress combination', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/dress.png', $image);
    Storage::disk('public')->put('garments/stockings.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '真人；姿态：正面站立；构图：全身；背景：摄影棚；原有服装全部替换为衣物参考，不得保留原服装。',
        ['garments/dress.png', 'garments/stockings.png'],
        [
            ['category' => 'dresses', 'subcategory' => '连衣裙', 'color' => '黑色'],
            ['category' => 'accessories', 'subcategory' => '丝袜', 'color' => '黑色'],
        ],
        'composite',
    ));

    expect($capturedPrompt->prompt)
        ->toContain('第 1 件是连衣裙')
        ->toContain('第 2 件是丝袜')
        ->toContain('Selected hosiery in item 2')
        ->toContain('The selected skirt or dress in item 1 is worn over the hosiery in item 2')
        ->toContain('第 2 件丝袜应按参考图穿在腿部，保持参考图的袜口高度和覆盖范围；若参考图是连裤袜，必须从腰部连续覆盖大腿、膝盖、小腿至脚部，不得截短为膝下袜、中筒袜或短袜')
        ->toContain('第 1 件裙装穿在第 2 件丝袜外面，丝袜在裙摆以上被裙装覆盖、在裙摆以下可见，两件是独立衣物，不得把裙装与丝袜合并成连裤袜、打底裤或裤子；保持参考图的裙长和丝袜袜口高度，不得为了展示丝袜而缩短裙长、抬高或降低袜口')
        ->not->toContain('裤装应从腰部')
        ->not->toContain('半身裙必须')
        ->toContain('全部 2 件衣物同时穿上，不得遗漏');
});

test('try-on splits a long skirt and stockings into a garment composite and a dedicated skirt reference', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/top.png', $image);
    Storage::disk('public')->put('garments/skirt.png', $image);
    Storage::disk('public')->put('garments/tights.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '真人；姿态：正面站立；构图：全身；背景：夜间街道；原有服装全部替换为衣物参考，不得保留原服装。',
        ['garments/top.png', 'garments/skirt.png', 'garments/tights.png'],
        [
            ['category' => 'tops', 'subcategory' => 'V领套头针织毛衣', 'color' => '粉色'],
            ['category' => 'bottoms', 'subcategory' => 'long skirt', 'color' => '藏蓝色'],
            ['category' => 'accessories', 'subcategory' => 'tights', 'color' => '黑色'],
        ],
        'composite',
    ));

    expect($capturedPrompt->attachments)->toHaveCount(3)
        ->and($capturedPrompt->attachments[0])->toBeInstanceOf(ImageAttachment::class)
        ->and($capturedPrompt->attachments[0]->path)->toBe('person.png')
        ->and($capturedPrompt->attachments[1])->toBeInstanceOf(Base64Image::class)
        ->and($capturedPrompt->attachments[2])->toBeInstanceOf(ImageAttachment::class)
        ->and($capturedPrompt->attachments[2]->path)->toBe('garments/skirt.png');

    expect($capturedPrompt->prompt)
        ->toContain('item 1 (reference image 2, top): pink V-neck knit sweater')
        ->toContain('item 2 (reference image 3): navy long skirt')
        ->toContain('item 3 (reference image 2, bottom): black tights')
        ->toContain('Output one photorealistic image of this single person wearing only these 3 items.');

    expect($capturedPrompt->prompt)
        ->toContain('第 2 件是半身裙，穿在下身')
        ->toContain('第 3 件丝袜应按参考图穿在腿部')
        ->toContain('第 2 件裙装穿在第 3 件丝袜外面')
        ->toContain('全部 3 件衣物同时穿上，不得遗漏');
});

test('try-on split layout composites the non-skirt garments and keeps the skirt as a separate attachment', function () {
    Storage::fake('public');
    $person = InterventionImage::createImage(64, 96)->fill('ff0000');
    $top = InterventionImage::createImage(64, 96)->fill('00ff00');
    $skirt = InterventionImage::createImage(64, 96)->fill('0000ff');
    $tights = InterventionImage::createImage(64, 96)->fill('ffff00');
    Storage::disk('public')->put('person.png', (string) $person->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/top.png', (string) $top->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/skirt.png', (string) $skirt->encodeUsingFormat(Format::PNG));
    Storage::disk('public')->put('garments/tights.png', (string) $tights->encodeUsingFormat(Format::PNG));
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '真人；姿态：正面站立；构图：全身；背景：夜间街道；原有服装全部替换为衣物参考，不得保留原服装。',
        ['garments/top.png', 'garments/skirt.png', 'garments/tights.png'],
        [
            ['category' => 'tops', 'subcategory' => 'V领套头针织毛衣', 'color' => '粉色'],
            ['category' => 'bottoms', 'subcategory' => 'long skirt', 'color' => '藏蓝色'],
            ['category' => 'accessories', 'subcategory' => 'tights', 'color' => '黑色'],
        ],
        'composite',
    ));

    $composite = InterventionImage::decodeBinary($capturedPrompt->attachments[1]->content());

    expect($composite->width())->toBe(768)
        ->and($composite->height())->toBe(1024)
        ->and($composite->colorAt(384, 256)->toHex())->toBe('00ff00')
        ->and($composite->colorAt(384, 768)->toHex())->toBe('ffff00');
});

test('mannequin concise prompt describes every garment and how it is worn', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('man/dummy.png', $image);
    Storage::disk('public')->put('garments/top.png', $image);
    Storage::disk('public')->put('garments/coat.png', $image);
    Storage::disk('public')->put('garments/skirt.png', $image);
    Storage::disk('public')->put('garments/stockings.png', $image);
    $capturedPrompt = null;
    Image::fake(function (ImagePrompt $prompt) use (&$capturedPrompt): string {
        $capturedPrompt = $prompt;

        return base64_encode('generated-image');
    });

    VisualImageGenerator::generate(new VisualGenerationInput(
        'mannequin',
        'man/dummy.png',
        '参考图中的假人。',
        ['garments/top.png', 'garments/coat.png', 'garments/skirt.png', 'garments/stockings.png'],
        [
            ['category' => 'tops', 'subcategory' => 'off-shoulder blouse', 'color' => 'black', 'pattern' => 'striped'],
            ['category' => 'outerwear', 'subcategory' => 'hooded windbreaker'],
            ['category' => 'bottoms', 'subcategory' => 'midi skirt'],
            ['category' => 'accessories', 'subcategory' => 'stockings', 'color' => 'black'],
        ],
        'composite',
        VisualGenerationInput::MANNEQUIN_PROMPT_TEMPLATE_VERSION,
    ));

    expect($capturedPrompt->prompt)
        ->toContain('参考图左侧是白色无面假人，右侧4个格子按行从左到右、从上到下依次是：1 黑色条纹露肩上衣（内搭）；2 连帽防风外套（外套）；3 中长半身裙（下装）；4 黑色丝袜（腿部）。')
        ->toContain('只生成一张图，画面里只有一个正面站立的假人，不要背面或侧面，不要左右拼图。')
        ->toContain('主体同时穿上4件：第1件黑色条纹露肩上衣穿在里层，作为内搭；第2件连帽防风外套敞开穿在最外层，双臂穿进外套袖子，露出第1件的领口或胸前细节；第3件中长半身裙穿在下身，保持裙摆，不是裤子；第4件黑色丝袜穿在腿部和脚部。')
        ->toContain('全部4件衣物都必须出现，不能遗漏，不能多出其他衣物')
        ->toContain('保留假人无面、姿态、全身构图和浅色背景。')
        ->not->toContain('衣物参考', '类别: 上衣', '主色:');
});

test('an existing v2 task retains its original prompt template', function () {
    Storage::fake('public');
    $image = (string) InterventionImage::createImage(64, 96)->fill('ffffff')->encodeUsingFormat(Format::PNG);
    Storage::disk('public')->put('person.png', $image);
    Storage::disk('public')->put('garments/hoodie.png', $image);
    Image::fake(fn (ImagePrompt $prompt): string => base64_encode('generated-image'));

    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '真人，正面站立。',
        ['garments/hoodie.png'],
        [['category' => 'tops', 'subcategory' => 'hoodie', 'color' => 'white']],
        'composite',
        VisualGenerationInput::PREVIOUS_PROMPT_TEMPLATE_VERSION,
    ));

    Image::assertGenerated(fn (ImagePrompt $prompt): bool => $prompt->contains('类别: tops')
        && $prompt->contains('子类别: hoodie')
        && $prompt->contains('主色: white'));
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
        '站在窗边',
        ['garment.png'],
        [['color' => 'red', 'subcategory' => 'coat']],
        'composite',
    ));
    VisualImageGenerator::generate(new VisualGenerationInput(
        'person',
        'person.png',
        '坐在花园中',
        ['garment.png'],
        [['color' => 'blue', 'subcategory' => 'coat']],
        'composite',
    ));

    expect($prompts)->toHaveCount(2)
        ->and($prompts[0])->toContain('站在窗边', '主色: 红色', '子类别: 外套')
        ->and($prompts[1])->toContain('坐在花园中', '主色: 蓝色', '子类别: 外套')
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
        ->toContain('衣物参考 1')
        ->toContain('类别: 外套')
        ->toContain('主色: 藏蓝色')
        ->toContain('衣物参考 2')
        ->toContain('图案: 以参考图为准');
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
