<?php

namespace App\Enums;

enum ConstrutorRenderMode: string
{
    case Schema = 'schema';
    case Codegen = 'codegen';
}
