<?php

return [
    'enabled' => env('ATTRIBUTE_ROUTE_ENABLED', true),

    'paths' => [
        app_path('Modules'),
    ],

    'groups' => [
        'corp' => [
            'prefix' => 'api/houselease/corp',
            'middleware' => ['api'],
        ],
        'employee' => [
            'prefix' => 'api/houselease/employee',
            'middleware' => ['api'],
        ],
        'member' => [
            'prefix' => 'api/houselease/member',
            'middleware' => ['api'],
        ],
    ],
];
