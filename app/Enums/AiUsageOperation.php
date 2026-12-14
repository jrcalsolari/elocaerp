<?php

namespace App\Enums;

/**
 * Tipo de chamada feita ao provedor de IA; define a unidade de cobrança.
 */
enum AiUsageOperation: string
{
    case Text = 'text';
    case Embeddings = 'embeddings';
    case Transcription = 'transcription';
    case TextToSpeech = 'tts';
    case Image = 'image';
    case Rerank = 'rerank';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Texto',
            self::Embeddings => 'Embeddings',
            self::Transcription => 'Transcrição',
            self::TextToSpeech => 'Texto para fala',
            self::Image => 'Imagem',
            self::Rerank => 'Reordenação',
        };
    }
}
