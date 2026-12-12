<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveGarmentTaxonomyRequest;
use App\Http\Requests\BasicRequest;
use App\Routing\Attributes\Get;
use App\Routing\Attributes\Middleware;
use App\Routing\Attributes\Put;
use App\Routing\Attributes\RouteGroup;
use App\Support\GarmentTaxonomy;
use Illuminate\Http\JsonResponse;

#[RouteGroup('admin')]
#[Middleware(['auth:sanctum', 'admin'])]
class GarmentTaxonomyController extends Controller
{
    #[Get('garment-taxonomy', name: 'admin.garment-taxonomy.show')]
    public function show(BasicRequest $request, GarmentTaxonomy $taxonomy): array
    {
        $published = $taxonomy->present();

        return $published === null ? [404, '尚未发布衣物分类规则。'] : [200, ['taxonomy' => $published]];
    }

    #[Put('garment-taxonomy', name: 'admin.garment-taxonomy.publish')]
    public function publish(SaveGarmentTaxonomyRequest $request, GarmentTaxonomy $taxonomy): array|JsonResponse
    {
        $result = $taxonomy->publish($request->validated(), $request->user()->id, (string) $request->ip());

        if ($result[0] === 409 && is_array($result[1])) {
            return response()->json([
                'ret' => 409,
                'msg' => $result[1]['message'],
                'data' => ['protected_options' => $result[1]['protected_options']],
            ]);
        }

        return $result;
    }
}
