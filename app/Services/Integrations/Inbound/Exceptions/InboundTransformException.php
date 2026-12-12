<?php

namespace App\Services\Integrations\Inbound\Exceptions;

use RuntimeException;

/**
 * Transformação de campo que não conseguiu produzir valor (ex.: data em formato diferente, lookup sem resultado).
 */
class InboundTransformException extends RuntimeException {}
