<?php

namespace App\Services\Integrations\Inbound\Exceptions;

use RuntimeException;

/**
 * O registro vinculado está numa situação que não permite alteração.
 */
class InboundRecordLockedException extends RuntimeException {}
