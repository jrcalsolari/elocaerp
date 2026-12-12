<?php

namespace App\Ai\Capabilities\InteractiveTools;

use RuntimeException;

/**
 * Definição de ferramenta interativa recusada pela validação (o motivo vai para o modelo ou para a tela).
 */
class InvalidInteractiveToolSpec extends RuntimeException {}
