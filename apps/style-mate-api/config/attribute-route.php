<?php

return [
    'paths' => [
        app_path('Modules'),
    ],

    'groups' => [
        'admin' => [
            'prefix' => 'api/admin',
            'middleware' => ['api'],
        ],
        'employee' => [
            'prefix' => 'api/employee',
            'middleware' => ['api'],
        ],
        'customer' => [
            'prefix' => 'api/customer',
            'middleware' => ['api'],
        ],
    ],
];
