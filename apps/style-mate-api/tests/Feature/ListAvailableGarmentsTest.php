<?php

use App\Ai\Agents\OutfitPlanAgent;

test('the outfit agent receives call-local candidates and exposes no database tool', function () {
    $agent = new OutfitPlanAgent(
        ['candidate-a' => ['颜色' => 'blue']],
        ['排除颜色' => ['red']],
        ['场合' => 'work'],
    );

    expect($agent->candidates)->toHaveKey('candidate-a')
        ->and($agent->preferences)->toBe(['排除颜色' => ['red']])
        ->and($agent->conditions)->toBe(['场合' => 'work'])
        ->and(method_exists($agent, 'tools'))->toBeFalse();
});
