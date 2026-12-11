<?php

namespace App\Support;

use Laravel\Ai\Files\Image as ImageAttachment;
use Laravel\Ai\Image;
use Laravel\Ai\Responses\ImageResponse;

class VisualImageGenerator
{
    /**
     * @param  list<string>  $garmentRefs
     */
    public function generateMannequin(array $garmentRefs): ImageResponse
    {
        return Image::of('Create a full outfit preview on a faceless retail mannequin using every attached garment reference. Preserve colors, silhouette, and the garment combination. Do not depict a real person.')
            ->attachments(array_map(fn (string $ref): ImageAttachment => ImageAttachment::fromStorage($ref, disk: 'local'), $garmentRefs))
            ->timeout(45)
            ->generate();
    }

    /**
     * @param  list<string>  $garmentRefs
     */
    public function generateTryOn(string $personRef, array $garmentRefs): ImageResponse
    {
        $garmentImages = array_map(fn (string $ref): ImageAttachment => ImageAttachment::fromStorage($ref, disk: 'local'), $garmentRefs);

        return Image::of('Create a virtual try-on preview of the person in the first reference photo wearing the garments in the remaining reference photos. Preserve the person identity and the garments as closely as possible.')
            ->attachments([
                ImageAttachment::fromStorage($personRef, disk: 'local'),
                ...$garmentImages,
            ])
            ->timeout(45)
            ->generate();
    }
}
