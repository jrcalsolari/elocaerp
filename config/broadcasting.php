<?php

use App\Support\Runtime\LambdaRuntime;

return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        'pusher' => [
            'driver' => 'pusher',
            'key' => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'app_id' => env('PUSHER_APP_ID'),
            'options' => array_merge(
                [
                    'cluster' => env('PUSHER_APP_CLUSTER', 'mt1'),
                ],
                filled(env('PUSHER_HOST')) ? [
                    'host' => env('PUSHER_HOST'),
                    'port' => (int) env('PUSHER_PORT', 6001),
                    'scheme' => env('PUSHER_SCHEME', 'http'),
                    'encrypted' => env('PUSHER_SCHEME', 'http') === 'https',
                    'useTLS' => env('PUSHER_SCHEME', 'http') === 'https',
                ] : [],
            ),
            // VPC sem NAT: falha rápida se o host REST não responder.
            'client_options' => LambdaRuntime::isLambda() ? [
                'connect_timeout' => 2,
                'timeout' => 3,
            ] : [],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
