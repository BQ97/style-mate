<?php

declare(strict_types=1);

use Illuminate\Http\JsonResponse;

if (! function_exists('ajax')) {
    function ajax(int $code, string $msg = 'ok', mixed $data = null): JsonResponse
    {
        return response()->json([
            'ret' => $code,
            'data' => $data,
            'msg' => $msg,
        ]);
    }
}
