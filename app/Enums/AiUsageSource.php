<?php

namespace App\Enums;

/**
 * Onde a plataforma usou IA: identifica a funcionalidade que originou cada chamada ao modelo.
 */
enum AiUsageSource: string
{
    case ScreenCopilot = 'screen_copilot';
    case CockpitGia = 'cockpit_gia';
    case Automation = 'automation';
    case Construtor = 'construtor';
    case ConstrutorStudio = 'construtor_studio';
    case Activation = 'activation';
    case PrintLayout = 'print_layout';
    case Transcription = 'transcription';
    case TextToSpeech = 'tts';
    case Compaction = 'compaction';
    case Eval = 'eval';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::ScreenCopilot => 'Copiloto de tela',
            self::CockpitGia => 'GIA (Cockpit)',
            self::Automation => 'Automações',
            self::Construtor => 'Construtor de telas',
            self::ConstrutorStudio => 'Construtor (estúdio)',
            self::Activation => 'Ativação da empresa',
            self::PrintLayout => 'Layouts de impressão',
            self::Transcription => 'Transcrição de áudio',
            self::TextToSpeech => 'Voz (texto para fala)',
            self::Compaction => 'Resumo de conversa',
            self::Eval => 'Avaliação interna',
            self::System => 'Sistema',
        };
    }
}
