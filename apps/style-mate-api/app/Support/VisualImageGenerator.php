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
    public static function generateMannequin(array $garmentRefs): ImageResponse
    {
        return Image::of('Create a full outfit preview on a faceless retail mannequin using every attached garment reference. Preserve colors, silhouette, and the garment combination. Do not depict a real person.')
            ->attachments(array_map(fn (string $ref): ImageAttachment => ImageAttachment::fromStorage($ref, 'public'), $garmentRefs))
            ->withHeaders([
                'X-Failover-Enabled' => 'true',
            ])
            ->withProviderOptions([
                'size' => '512x512',
                'num_inference_steps' => 4,
                'guidance_scale' => 1,
                'seed' => 0,
            ])
            ->timeout(45)
            ->generate();
    }

    /**
     * @param  list<string>  $garmentRefs
     */
    public static function generateTryOn(string $personRef, array $garmentRefs): ImageResponse
    {
        $garmentImages = array_map(fn (string $ref): ImageAttachment => ImageAttachment::fromStorage($ref, 'public'), $garmentRefs);

        return Image::of('Create a virtual try-on preview of the person in the first reference photo wearing the garments in the remaining reference photos. Preserve the person identity and the garments as closely as possible.')
            ->attachments([
                ImageAttachment::fromStorage($personRef, 'public'),
                ...$garmentImages,
            ])
            ->withProviderOptions([
                'size' => '512x512',
                'num_inference_steps' => 4,
                'guidance_scale' => 1,
                'seed' => 0,
            ])
            ->withHeaders([
                'X-Failover-Enabled' => 'true',
            ])
            ->timeout(45)
            ->generate();
    }
}
