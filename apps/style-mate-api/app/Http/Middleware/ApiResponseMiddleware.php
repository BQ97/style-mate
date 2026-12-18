<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiResponseMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $payload = $response->getData(true);

        if (! is_array($payload) || ! array_is_list($payload) || count($payload) !== 2 || ! is_int($payload[0])) {
            return $response;
        }

        [$ret, $data] = $payload;

        if ($ret === Response::HTTP_OK) {
            return ajax($ret, 'ok', $data);
        }

        if (is_string($data)) {
            return ajax($ret, $data);
        }

        return ajax(
            $ret,
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $data,
        );
    }
}
