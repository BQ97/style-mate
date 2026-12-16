<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CreateGarmentTaxonomyOptionRequest;
use App\Http\Requests\Admin\ReorderGarmentTaxonomyOptionsRequest;
use App\Http\Requests\Admin\UpdateGarmentTaxonomyOptionRequest;
use App\Http\Requests\BasicRequest;
use App\Models\GarmentTaxonomyItem;
use App\Routing\Attributes\Delete;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Patch;
use App\Routing\Attributes\Post;
use App\Routing\Attributes\Put;
use App\Routing\Attributes\RouteGroup;
use App\Support\GarmentTaxonomy;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class GarmentTaxonomyController extends Controller
{
    #[Get('garment-taxonomy', name: 'admin.garment-taxonomy.show')]
    public function show(GarmentTaxonomy $taxonomy): array
    {
        $payload = $taxonomy->presentAdmin();

        return [200, ['taxonomy' => $payload, ...$payload]];
    }

    #[Get('garment-taxonomy/categories', name: 'admin.garment-taxonomy.categories.index')]
    public function categories(GarmentTaxonomy $taxonomy): array
    {
        $payload = $taxonomy->presentCategories();

        return [200, ['taxonomy' => $payload, ...$payload]];
    }

    #[Get('garment-taxonomy/tags', name: 'admin.garment-taxonomy.tags.index')]
    public function tags(GarmentTaxonomy $taxonomy): array
    {
        $payload = $taxonomy->presentTags();

        return [200, ['taxonomy' => $payload, ...$payload]];
    }

    #[Get('garment-taxonomy/categories/{taxonomyId}', name: 'admin.garment-taxonomy.categories.show')]
    public function showCategory(string $taxonomyId, GarmentTaxonomy $taxonomy): array
    {
        $item = $this->findOption($taxonomyId);
        $this->assertCategory($item);

        return [200, ['option' => $taxonomy->presentItem($item)]];
    }

    #[Get('garment-taxonomy/tags/{taxonomyId}', name: 'admin.garment-taxonomy.tags.show')]
    public function showTag(string $taxonomyId, GarmentTaxonomy $taxonomy): array
    {
        $item = $this->findOption($taxonomyId);
        $this->assertTag($item);

        return [200, ['option' => $taxonomy->presentItem($item)]];
    }

    #[Post('garment-taxonomy/categories', name: 'admin.garment-taxonomy.categories.store')]
    public function createCategory(CreateGarmentTaxonomyOptionRequest $request, GarmentTaxonomy $taxonomy): array
    {
        $data = $request->validated();
        $type = $data['type'] ?? (($data['parent_id'] ?? null) !== null ? 'subcategory' : 'category');

        if (! in_array($type, GarmentTaxonomy::CATEGORY_TYPES, true)) {
            throw ValidationException::withMessages(['type' => '分类接口只能创建一级或二级分类。']);
        }

        $item = $taxonomy->createOption($type, $data, (int) $request->user()->id, (string) $request->ip(), $data['parent_id'] ?? null);

        return [200, ['option' => $taxonomy->presentItem($item)]];
    }

    #[Post('garment-taxonomy/tags', name: 'admin.garment-taxonomy.tags.store')]
    public function createTag(CreateGarmentTaxonomyOptionRequest $request, GarmentTaxonomy $taxonomy): array
    {
        $data = $request->validated();
        $type = $data['type'] ?? null;

        if ($type === null || ! in_array($type, GarmentTaxonomy::TAG_TYPES, true)) {
            throw ValidationException::withMessages(['type' => '标签接口必须指定颜色、图案、季节或场合类型。']);
        }

        if (($data['parent_id'] ?? null) !== null) {
            throw ValidationException::withMessages(['parent_id' => '标签不能设置父级分类。']);
        }

        $item = $taxonomy->createOption($type, $data, (int) $request->user()->id, (string) $request->ip());

        return [200, ['option' => $taxonomy->presentItem($item)]];
    }

    #[Put('garment-taxonomy/categories/{taxonomyId}', name: 'admin.garment-taxonomy.categories.update')]
    #[Patch('garment-taxonomy/categories/{taxonomyId}')]
    public function updateCategory(UpdateGarmentTaxonomyOptionRequest $request, string $taxonomyId, GarmentTaxonomy $taxonomy): array
    {
        $item = $this->findOption($taxonomyId);
        $this->assertCategory($item);
        $data = $request->validated();

        if ($item->type !== 'subcategory' && array_key_exists('parent_id', $data)) {
            throw ValidationException::withMessages(['parent_id' => '只有二级分类可以设置父级分类。']);
        }

        $item = $taxonomy->updateOption($item, $data, (int) $request->user()->id, (string) $request->ip());

        return [200, ['option' => $taxonomy->presentItem($item)]];
    }

    #[Put('garment-taxonomy/tags/{taxonomyId}', name: 'admin.garment-taxonomy.tags.update')]
    #[Patch('garment-taxonomy/tags/{taxonomyId}')]
    public function updateTag(UpdateGarmentTaxonomyOptionRequest $request, string $taxonomyId, GarmentTaxonomy $taxonomy): array
    {
        $item = $this->findOption($taxonomyId);
        $this->assertTag($item);
        $data = $request->validated();

        if (array_key_exists('parent_id', $data)) {
            throw ValidationException::withMessages(['parent_id' => '标签不能设置父级分类。']);
        }

        $item = $taxonomy->updateOption($item, $data, (int) $request->user()->id, (string) $request->ip());

        return [200, ['option' => $taxonomy->presentItem($item)]];
    }

    #[Delete('garment-taxonomy/categories/{taxonomyId}', name: 'admin.garment-taxonomy.categories.destroy')]
    public function deleteCategory(BasicRequest $request, string $taxonomyId, GarmentTaxonomy $taxonomy): array|JsonResponse
    {
        $item = $this->findOption($taxonomyId);
        $this->assertCategory($item);

        return $this->deleteOption($request, $taxonomy, $item);
    }

    #[Delete('garment-taxonomy/tags/{taxonomyId}', name: 'admin.garment-taxonomy.tags.destroy')]
    public function deleteTag(BasicRequest $request, string $taxonomyId, GarmentTaxonomy $taxonomy): array|JsonResponse
    {
        $item = $this->findOption($taxonomyId);
        $this->assertTag($item);

        return $this->deleteOption($request, $taxonomy, $item);
    }

    #[Patch('garment-taxonomy/categories/reorder', name: 'admin.garment-taxonomy.categories.reorder')]
    #[Put('garment-taxonomy/categories/reorder')]
    public function reorderCategories(ReorderGarmentTaxonomyOptionsRequest $request, GarmentTaxonomy $taxonomy): array
    {
        $data = $request->validated();
        $type = $data['type'] ?? (($data['parent_id'] ?? null) !== null ? 'subcategory' : 'category');

        if (! in_array($type, GarmentTaxonomy::CATEGORY_TYPES, true)) {
            throw ValidationException::withMessages(['type' => '分类排序只能处理一级或二级分类。']);
        }

        $taxonomy->reorderOptions(
            $type,
            $type === 'subcategory' ? ($data['parent_id'] ?? null) : null,
            $data['ids'],
            (int) $request->user()->id,
            (string) $request->ip(),
        );

        return [200, ['categories' => $taxonomy->presentCategories()['categories']]];
    }

    #[Patch('garment-taxonomy/tags/reorder', name: 'admin.garment-taxonomy.tags.reorder')]
    #[Put('garment-taxonomy/tags/reorder')]
    public function reorderTags(ReorderGarmentTaxonomyOptionsRequest $request, GarmentTaxonomy $taxonomy): array
    {
        $data = $request->validated();
        $type = $data['type'] ?? null;

        if ($type === null || ! in_array($type, GarmentTaxonomy::TAG_TYPES, true)) {
            throw ValidationException::withMessages(['type' => '标签排序必须指定颜色、图案、季节或场合类型。']);
        }

        $taxonomy->reorderOptions($type, null, $data['ids'], (int) $request->user()->id, (string) $request->ip());

        return [200, ['tags' => $taxonomy->presentTags()['tags']]];
    }

    #[Get('garment-taxonomy/categories/{taxonomyId}/references', name: 'admin.garment-taxonomy.categories.references')]
    public function categoryReferences(string $taxonomyId, GarmentTaxonomy $taxonomy): array
    {
        $item = $this->findOption($taxonomyId);
        $this->assertCategory($item);

        return [200, $this->referencesPayload($taxonomy, $item)];
    }

    #[Get('garment-taxonomy/tags/{taxonomyId}/references', name: 'admin.garment-taxonomy.tags.references')]
    public function tagReferences(string $taxonomyId, GarmentTaxonomy $taxonomy): array
    {
        $item = $this->findOption($taxonomyId);
        $this->assertTag($item);

        return [200, $this->referencesPayload($taxonomy, $item)];
    }

    #[Get('garment-taxonomy/references/{taxonomyId}', name: 'admin.garment-taxonomy.references')]
    public function references(string $taxonomyId, GarmentTaxonomy $taxonomy): array
    {
        return [200, $this->referencesPayload($taxonomy, $this->findOption($taxonomyId))];
    }

    private function findOption(string $taxonomyId): GarmentTaxonomyItem
    {
        return GarmentTaxonomyItem::query()->findOrFail($taxonomyId);
    }

    private function assertCategory(GarmentTaxonomyItem $item): void
    {
        if (! in_array($item->type, GarmentTaxonomy::CATEGORY_TYPES, true)) {
            throw ValidationException::withMessages(['taxonomyId' => '所选选项不是分类。']);
        }
    }

    private function assertTag(GarmentTaxonomyItem $item): void
    {
        if (! in_array($item->type, GarmentTaxonomy::TAG_TYPES, true)) {
            throw ValidationException::withMessages(['taxonomyId' => '所选选项不是标签。']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function referencesPayload(GarmentTaxonomy $taxonomy, GarmentTaxonomyItem $item): array
    {
        $references = $taxonomy->references($item->id);

        return [
            'option' => $taxonomy->presentItem($item),
            'references' => $references,
            'count' => array_sum(array_column($references, 'count')),
        ];
    }

    private function deleteOption(BasicRequest $request, GarmentTaxonomy $taxonomy, GarmentTaxonomyItem $item): array|JsonResponse
    {
        $result = $taxonomy->deleteOption($item, (int) $request->user()->id, (string) $request->ip());

        if ($result[0] === 409) {
            return response()->json([
                'ret' => 409,
                'msg' => $result[1]['message'] ?? '选项仍被业务记录引用。',
                'data' => $result[1],
            ]);
        }

        return $result;
    }
}
