<?php

namespace App\Support;

use InvalidArgumentException;

class VisualGenerationInput
{
    public readonly array $garmentRefs;

    public readonly array $garmentAttributes;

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
    ) {
        if (! in_array($scene, ['mannequin', 'person'], true)) {
            throw new InvalidArgumentException('Scene must be mannequin or person.');
        }

        if (! in_array($mode, ['composite', 'separate'], true)) {
            throw new InvalidArgumentException('Mode must be composite or separate.');
        }

        if ($garmentRefs === []) {
            throw new InvalidArgumentException('At least one garment is required to generate an image.');
        }

        if ($garmentAttributes !== [] && count($garmentAttributes) !== count($garmentRefs)) {
            throw new InvalidArgumentException('Garment attributes must match the reference image order.');
        }

        if (trim($subjectDescription) === '' || mb_strlen($subjectDescription) > 240) {
            throw new InvalidArgumentException('A concrete subject description of at most 240 characters is required.');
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
    }
}
