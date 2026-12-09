<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Return an explicit response until an endpoint's business logic is implemented.
     *
     * @return array{0: int, 1: string}
     */
    protected function notImplemented(): array
    {
        return [501, '接口骨架已定义，业务逻辑尚未实现。'];
    }
}
