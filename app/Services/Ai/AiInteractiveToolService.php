<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Ai\Capabilities\InteractiveTools\InteractiveToolSpec;
use App\Ai\Capabilities\InteractiveTools\InvalidInteractiveToolSpec;
use App\Models\AiConversation;
use App\Models\AiInteractiveTool;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Salva, lista, abre e compartilha as ferramentas criadas pelo copiloto.
 * A definição salva vem sempre de um bloco já validado na conversa do próprio usuário e é validada de novo.
 */
final class AiInteractiveToolService
{
    public function __construct(private readonly InteractiveToolSpec $specs) {}

    /**
     * @return list<array{id: string, name: string, description: ?string, visibility: string, is_owner: bool, owner_name: ?string, updated_at: ?string}>
     */
    public function listFor(User $user): array
    {
        return AiInteractiveTool::query()
            ->visibleTo($user)
            ->with('owner:id,name')
            ->latest('updated_at')
            ->limit(50)
            ->get()
            ->map(fn (AiInteractiveTool $tool) => $this->summary($tool, $user))
            ->all();
    }

    /**
     * @throws ValidationException
     */
    public function saveFromConversation(User $user, string $conversationId, string $messageId, int $blockIndex): AiInteractiveTool
    {
        $conversation = AiConversation::query()->where('user_id', $user->id)->findOrFail($conversationId);
        $message = $conversation->messages()->where('role', 'assistant')->findOrFail($messageId);
        $block = ($message->metadata['blocks'] ?? [])[$blockIndex] ?? null;

        if (! is_array($block) || ($block['type'] ?? null) !== 'interactive_tool' || ! is_array($block['spec'] ?? null)) {
            throw ValidationException::withMessages(['block_index' => 'Essa resposta não tem uma ferramenta para salvar.']);
        }

        $spec = $this->normalizeOrFail($block['spec']);

        return AiInteractiveTool::query()->create([
            'name' => $spec['title'],
            'description' => $spec['description'],
            'spec' => $spec,
            'owner_user_id' => $user->id,
            'visibility' => AiInteractiveTool::VISIBILITY_PRIVATE,
            'source_conversation_id' => $conversation->id,
        ]);
    }

    /**
     * Bloco pronto para a tela, com as consultas refeitas com as permissões de quem abre.
     *
     * @return array<string, mixed>
     */
    public function render(AiInteractiveTool $tool, User $user): array
    {
        $spec = $this->normalizeOrFail((array) $tool->spec);

        return [
            'type' => 'interactive_tool',
            'spec' => $spec,
            ...$this->specs->render($spec, $user),
            'saved_tool' => $this->summary($tool, $user),
        ];
    }

    public function setVisibility(AiInteractiveTool $tool, string $visibility): AiInteractiveTool
    {
        $tool->forceFill(['visibility' => $visibility])->save();

        return $tool;
    }

    /**
     * @return array{id: string, name: string, description: ?string, visibility: string, is_owner: bool, owner_name: ?string, updated_at: ?string}
     */
    public function summary(AiInteractiveTool $tool, User $user): array
    {
        return [
            'id' => (string) $tool->id,
            'name' => (string) $tool->name,
            'description' => $tool->description,
            'visibility' => (string) $tool->visibility,
            'is_owner' => $tool->isOwnedBy($user),
            'owner_name' => $tool->owner?->name,
            'updated_at' => $tool->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $spec
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function normalizeOrFail(array $spec): array
    {
        try {
            return $this->specs->normalize($spec);
        } catch (InvalidInteractiveToolSpec $exception) {
            throw ValidationException::withMessages(['spec' => $exception->getMessage()]);
        }
    }
}
