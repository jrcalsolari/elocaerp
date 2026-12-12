<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Site institucional
    |--------------------------------------------------------------------------
    |
    | Servido na raiz do domínio central (ex.: gestaohuberp.com.br), onde a
    | tenancy não é inicializada. Nos subdomínios de empresa a raiz continua
    | levando ao login.
    |
    */

    'contact_email' => env('SITE_CONTACT_EMAIL') ?: env('MAIL_FROM_ADDRESS'),

    'privacy_email' => env('SITE_PRIVACY_EMAIL') ?: null,

    'whatsapp' => env('SITE_WHATSAPP') ?: null,

    'segments' => [
        'locacao' => 'Locação de equipamentos',
        'andaimes' => 'Andaimes e formas',
        'maquinas' => 'Máquinas, geradores e containers',
        'eventos' => 'Eventos e estruturas',
        'climatizacao' => 'Climatização e PMOC',
        'assistencia' => 'Assistência técnica e serviços',
        'comercio' => 'Comércio e distribuição',
        'outro' => 'Outro segmento',
    ],
];
