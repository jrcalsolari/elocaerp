<?php

declare(strict_types=1);

namespace App\Support\Import;

use RuntimeException;

/**
 * Problema no arquivo enviado (formato, tamanho, estrutura). A mensagem é mostrada ao usuário.
 */
final class ImportFileException extends RuntimeException {}
