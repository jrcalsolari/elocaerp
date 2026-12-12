<?php

namespace App\Construtor\Chat;

final class PlanPrompt
{
    public static function assistantMessage(?string $assistantMessage, ?string $planMarkdown): string
    {
        $message = trim((string) $assistantMessage);
        $plan = PlanCopy::forUser(trim((string) $planMarkdown));
        $message = PlanCopy::forUser($message);

        $message = preg_replace(
            '/^\s*(pronto[.!]?\s*)?(atualizei|apliquei|criei|gerei|montei(?! um plano))[^\n]*\n*/iu',
            '',
            $message,
        ) ?? $message;

        $body = trim($message);

        if ($plan !== '' && ($body === '' || ! str_contains($body, $plan))) {
            $body = trim($body."\n\n".$plan);
        }

        if ($body === '') {
            $body = 'Montei um plano para a tela.';
        }

        if (preg_match('/posso montar|posso implementar|confirma|quer que eu (implemente|aplique|monte)|pode seguir/iu', $body) !== 1) {
            $body .= "\n\nPosso montar essa tela agora?";
        }

        return $body;
    }
}
