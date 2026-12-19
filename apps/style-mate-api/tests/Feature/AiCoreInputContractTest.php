<?php

use App\Ai\Agents\OutfitPlanAgent;
use App\Ai\Agents\RecognitionAgent;
use App\Ai\Agents\SubjectAnalysisAgent;
use App\Ai\PromptContract;
use App\Support\VisualGenerationInput;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Laravel\Ai\Files\Image as ImageAttachment;
use Laravel\Ai\Prompts\AgentPrompt;

test('visual generation input accepts only public relative image refs and paired attributes', function () {
    $input = new VisualGenerationInput(
        scene: 'person',
        subjectImageRef: 'people/customer.png',
        subjectDescription: 'A person standing indoors',
        garmentRefs: ['garments/top.png', 'garments/pants.png'],
        garmentAttributes: [['category' => 'tops'], ['category' => 'bottoms']],
        mode: 'separate',
    );

    expect($input->scene)->toBe('person')
        ->and($input->subjectImageRef)->toBe('people/customer.png')
        ->and($input->garmentRefs)->toBe(['garments/top.png', 'garments/pants.png'])
        ->and($input->mode)->toBe('separate');

    expect(fn () => new VisualGenerationInput(
        scene: 'person',
        subjectImageRef: '/tmp/person.png',
        subjectDescription: 'Person',
        garmentRefs: ['garments/top.png'],
        garmentAttributes: [],
        mode: 'composite',
    ))->toThrow(InvalidArgumentException::class);

    expect(fn () => new VisualGenerationInput(
        scene: 'person',
        subjectImageRef: 'person.png',
        subjectDescription: 'Person',
        garmentRefs: ['garments/top.png', 'garments/pants.png'],
        garmentAttributes: [['category' => 'tops']],
        mode: 'composite',
    ))->toThrow(InvalidArgumentException::class);

    expect(fn () => new VisualGenerationInput(
        scene: 'mannequin',
        subjectImageRef: 'person.png',
        subjectDescription: ' ',
        garmentRefs: ['garments/top.png'],
        garmentAttributes: [],
        mode: 'composite',
    ))->toThrow(InvalidArgumentException::class);

    $longDescription = str_repeat('a', VisualGenerationInput::MAX_SUBJECT_DESCRIPTION_LENGTH);
    $longInput = new VisualGenerationInput(
        scene: 'person',
        subjectImageRef: 'person.png',
        subjectDescription: $longDescription,
        garmentRefs: ['garments/top.png'],
        garmentAttributes: [['category' => 'tops']],
        mode: 'composite',
    );

    expect($longInput->subjectDescription)->toBe($longDescription)
        ->and(VisualGenerationInput::MAX_SUBJECT_DESCRIPTION_LENGTH)->toBe(2000);

    expect(fn () => new VisualGenerationInput(
        scene: 'person',
        subjectImageRef: 'person.png',
        subjectDescription: str_repeat('a', VisualGenerationInput::MAX_SUBJECT_DESCRIPTION_LENGTH + 1),
        garmentRefs: ['garments/top.png'],
        garmentAttributes: [['category' => 'tops']],
        mode: 'composite',
    ))->toThrow(InvalidArgumentException::class, 'at most 2000 characters');
});

test('subject analysis agent is independent and prompt contract has a version', function () {
    expect((new SubjectAnalysisAgent)->instructions())
        ->toContain('只分析附件中的一张人物照片')
        ->toContain('用中文描述可观察的姿态、构图、背景和当前服装')
        ->and(PromptContract::VERSION)->toBe('ai-core-v1');

    expect(PromptContract::outfitPlan(
        ['candidate-a' => ['颜色' => 'blue']],
        ['预算上限' => 100],
        ['场合' => 'work'],
    ))->toContain('不得编造候选键')
        ->and(PromptContract::subjectAnalysis())->toContain('只分析附件');
});

test('outfit agent sends its constructor inputs in its own instructions', function () {
    OutfitPlanAgent::fake([[
        'items' => [['candidate_key' => 'candidate_ephemeral', 'position' => 1, 'reason' => 'Suitable']],
        'description' => 'A complete outfit',
        'summary' => 'Complete outfit',
    ]]);
    $agent = new OutfitPlanAgent(
        ['candidate_ephemeral' => ['color' => 'blue']],
        ['styles' => ['minimal'], 'budget_max' => 100],
        ['occasion' => 'work'],
    );

    $agent->prompt('请生成穿搭方案。');

    OutfitPlanAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'candidate_ephemeral')
        && str_contains($prompt->agent->instructions(), '"styles":["minimal"]')
        && str_contains($prompt->agent->instructions(), '"budget_max":100')
        && str_contains($prompt->agent->instructions(), '"occasion":"work"'));
});

test('outfit prompt rejects oversized input rather than omitting candidates', function () {
    $candidates = [];

    foreach (range(1, 300) as $index) {
        $candidates['candidate-'.$index] = ['description' => str_repeat('x', 100)];
    }

    expect(fn () => PromptContract::outfitPlan($candidates))->toThrow(LengthException::class);
});

test('recognition agent can run independently from a public image path with a model fake', function () {
    Storage::fake('public');
    Storage::disk('public')->put('standalone/coat.png', 'image-bytes');
    RecognitionAgent::fake([[
        'suggested_title' => '藏青色毛呢大衣',
        'attributes' => [
            'category' => 'outerwear',
            'subcategory' => 'coat',
            'color' => 'navy',
            'secondary_color' => null,
            'pattern' => null,
            'seasons' => ['winter'],
            'occasions' => [],
        ],
        'confidence' => [
            'suggested_title' => 0.9,
            'category' => 0.9,
            'subcategory' => 0.8,
            'color' => 0.95,
            'secondary_color' => 0.5,
            'pattern' => 0.5,
            'seasons' => 0.8,
            'occasions' => 0.5,
        ],
    ]]);

    $agent = new RecognitionAgent;
    $schema = $agent->schema(new JsonSchemaTypeFactory);

    expect($schema)->toHaveKey('suggested_title')
        ->and($schema['confidence']->toArray()['properties'] ?? [])->toHaveKey('suggested_title')
        ->and($agent->instructions())
        ->toContain('suggested_title')
        ->toContain('材质')
        ->toContain('品牌')
        ->toContain('尺码')
        ->toContain('价格')
        ->and(PromptContract::recognition())
        ->toContain('建议标题')
        ->toContain('材质');

    $response = $agent->prompt(
        PromptContract::recognition(),
        attachments: [ImageAttachment::fromStorage('standalone/coat.png', 'public')],
    );

    expect($response->toArray()['suggested_title'])->toBe('藏青色毛呢大衣')
        ->and($response->toArray()['attributes']['category'])->toBe('outerwear');
    RecognitionAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->count() === 1
        && $prompt->attachments->first()->path === 'standalone/coat.png'
        && str_contains($prompt->agent->instructions(), '单件衣物'));
});

test('subject analysis agent can run independently from a public image path with a model fake', function () {
    Storage::fake('public');
    Storage::disk('public')->put('standalone/person.png', 'image-bytes');
    SubjectAnalysisAgent::fake([[
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'plain wall',
        'current_clothing' => ['shirt', 'trousers'],
        'appearance_gender' => 'unknown',
    ]]);

    $response = (new SubjectAnalysisAgent)->prompt(
        PromptContract::subjectAnalysis(),
        attachments: [ImageAttachment::fromStorage('standalone/person.png', 'public')],
    );

    expect($response->toArray())->toBe([
        'pose' => 'standing',
        'framing' => 'full body',
        'background' => 'plain wall',
        'current_clothing' => ['shirt', 'trousers'],
        'appearance_gender' => 'unknown',
    ]);
    SubjectAnalysisAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->attachments->count() === 1
        && $prompt->attachments->first()->path === 'standalone/person.png'
        && str_contains($prompt->agent->instructions(), '人物照片'));
});
