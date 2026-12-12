<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Autenticação reforçada para perfis privilegiados
    |--------------------------------------------------------------------------
    |
    | Quando true, usuários master ou com role admin no tenant atual devem
    | confirmar segundo fator antes de acessar rotas protegidas.
    |
    */

    'require_2fa_for_privileged' => (bool) env('SECURITY_REQUIRE_2FA', false),

];
