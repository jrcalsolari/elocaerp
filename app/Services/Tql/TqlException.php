<?php

namespace App\Services\Tql;

use RuntimeException;

/**
 * Erro de sintaxe/semântica em uma consulta TQL (Task Query Language).
 */
class TqlException extends RuntimeException {}
