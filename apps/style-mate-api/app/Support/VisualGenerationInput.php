<?php

namespace App\Support;

use InvalidArgumentException;

class VisualGenerationInput
{
    public const LEGACY_PROMPT_TEMPLATE_VERSION = 'visual-generation-v1';

    public const PREVIOUS_PROMPT_TEMPLATE_VERSION = 'visual-generation-v2';

    public const PROMPT_TEMPLATE_VERSION = 'visual-generation-v3';

    public const MANNEQUIN_PROMPT_TEMPLATE_VERSION = 'visual-generation-v4';

    public const SUPPORTED_PROMPT_TEMPLATE_VERSIONS = [
        self::LEGACY_PROMPT_TEMPLATE_VERSION,
        self::PREVIOUS_PROMPT_TEMPLATE_VERSION,
        self::PROMPT_TEMPLATE_VERSION,
        self::MANNEQUIN_PROMPT_TEMPLATE_VERSION,
    ];

    public const INFERENCE_PARAMETERS = [
        'size' => '1024x1024',
        'num_inference_steps' => 4,
        'guidance_scale' => 1,
    ];

    public const SUPPORTED_INFERENCE_PARAMETERS = [
        'size',
        'num_inference_steps',
        'guidance_scale',
        'seed',
        'user',
    ];

    public const MAX_SEED = 4294967295;

    public const MAX_SUBJECT_DESCRIPTION_LENGTH = 2000;

    public readonly array $garmentRefs;

    public readonly array $garmentAttributes;

    public readonly array $inferenceParameters;

    /**
     * @param  list<string>  $garmentRefs
     * @param  list<array<string, mixed>>  $garmentAttributes
     */
    public function __construct(
        public readonly string $scene,
        public readonly string $subjectImageRef,
        public readonly string $subjectDescription,
        array $garmentRefs,
        array $garmentAttributes,
        public readonly string $mode,
        public readonly string $templateVersion = self::PROMPT_TEMPLATE_VERSION,
        array $inferenceParameters = [],
    ) {
        if (! in_array($scene, ['mannequin', 'person'], true)) {
            throw new InvalidArgumentException('Scene must be mannequin or person.');
        }

        if (! in_array($mode, ['composite', 'separate'], true)) {
            throw new InvalidArgumentException('Mode must be composite or separate.');
        }

        if (! in_array($templateVersion, self::SUPPORTED_PROMPT_TEMPLATE_VERSIONS, true)) {
            throw new InvalidArgumentException('The prompt template version is not supported.');
        }

        if ($garmentRefs === []) {
            throw new InvalidArgumentException('At least one garment is required to generate an image.');
        }

        if ($garmentAttributes !== [] && count($garmentAttributes) !== count($garmentRefs)) {
            throw new InvalidArgumentException('Garment attributes must match the reference image order.');
        }

        if (trim($subjectDescription) === '' || mb_strlen($subjectDescription) > self::MAX_SUBJECT_DESCRIPTION_LENGTH) {
            throw new InvalidArgumentException('A concrete subject description of at most '.self::MAX_SUBJECT_DESCRIPTION_LENGTH.' characters is required.');
        }

        $refs = [$subjectImageRef, ...$garmentRefs];

        foreach ($refs as $ref) {
            if (! is_string($ref) || trim($ref) === '') {
                throw new InvalidArgumentException('Image references must be public disk relative paths.');
            }

            if (str_starts_with($ref, '/')
                || str_contains($ref, '\\')
                || str_contains($ref, '..')
                || preg_match('/^[a-z][a-z0-9+.-]*:/i', $ref) === 1) {
                throw new InvalidArgumentException('Image references must be public disk relative paths.');
            }
        }

        $this->garmentRefs = array_values($garmentRefs);
        $this->garmentAttributes = array_values($garmentAttributes);
        $unknownParameters = array_diff(array_keys($inferenceParameters), self::SUPPORTED_INFERENCE_PARAMETERS);

        if ($unknownParameters !== []) {
            throw new InvalidArgumentException('Inference parameters contain unsupported options.');
        }

        if (
            isset($inferenceParameters['size']) && (! is_string($inferenceParameters['size']) || trim($inferenceParameters['size']) === '')
            || isset($inferenceParameters['num_inference_steps']) && (! is_int($inferenceParameters['num_inference_steps']) || $inferenceParameters['num_inference_steps'] < 1)
            || isset($inferenceParameters['guidance_scale']) && (! is_int($inferenceParameters['guidance_scale']) && ! is_float($inferenceParameters['guidance_scale']))
            || array_key_exists('seed', $inferenceParameters) && (! is_int($inferenceParameters['seed']) || $inferenceParameters['seed'] < 0 || $inferenceParameters['seed'] > self::MAX_SEED)
            || array_key_exists('user', $inferenceParameters) && (! is_string($inferenceParameters['user']) || trim($inferenceParameters['user']) === '' || mb_strlen($inferenceParameters['user']) > 256 || str_contains($inferenceParameters['user'], "\0"))
        ) {
            throw new InvalidArgumentException('Inference parameters are invalid.');
        }

        $this->inferenceParameters = [...self::INFERENCE_PARAMETERS, ...$inferenceParameters];
    }
}
