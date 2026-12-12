<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Proxies confiáveis
    |--------------------------------------------------------------------------
    |
    | Lido por Illuminate\Http\Middleware\TrustProxies em tempo de request.
    | Vazio no dia a dia. TRUSTED_PROXIES=* só com o túnel ngrok aberto
    | (scripts/ngrok-api.sh), para a URL https pública valer em logos e links.
    |
    */

    'proxies' => env('TRUSTED_PROXIES'),

];
