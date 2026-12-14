<?php

namespace App\Support;

use App\Models\AiTask;
use App\Models\Garment;
use App\Models\Outfit;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;

class ImageReferenceCleaner
{
    public function __construct(public PublicImageStore $images) {}

    public function deleteIfUnreferenced(?string $imageRef): void
    {
        if ($imageRef === null || ! $this->images->exists($imageRef) || $this->isReferenced($imageRef)) {
            return;
        }

        $this->images->delete($imageRef);
    }

    private function isReferenced(string $imageRef): bool
    {
        if (Garment::query()->where('image_ref', $imageRef)->exists()
            || Outfit::query()->where('mannequin_image_ref', $imageRef)->exists()
            || AiTask::query()->where(function ($query) use ($imageRef): void {
                $query->where('result->image_ref', $imageRef)
                    ->orWhere('input->image_ref', $imageRef)
                    ->orWhere('input->person_image_ref', $imageRef)
                    ->orWhere('input->subject_image_ref', $imageRef)
                    ->orWhereJsonContains('input->image_refs', $imageRef);
            })->exists()
            || Subject::query()->where('image_ref', $imageRef)->exists()) {
            return true;
        }

        return DB::table('outfit_items')
            ->join('outfits', 'outfits.id', '=', 'outfit_items.outfit_id')
            ->whereNull('outfits.deleted_at')
            ->where('outfit_items.item_snapshot->image_ref', $imageRef)
            ->exists();
    }
}
