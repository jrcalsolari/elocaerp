import Icon from '@/Components/Icon';
import { useEffect, useState } from 'react';

const PHRASE_SETS = {
    message: [
        'Analisando seu pedido',
        'Consultando ferramentas',
        'Buscando informações',
        'Processando dados',
        'Montando resposta',
    ],
    confirm: [
        'Confirmando ação',
        'Gravando no sistema',
        'Finalizando operação',
    ],
    transcribe: [
        'Ouvindo áudio',
        'Transcrevendo fala',
        'Convertendo em texto',
    ],
    construtor: [
        'Analisando seu pedido',
        'Consultando a IA',
        'Organizando ideias',
        'Quase pronto',
    ],
    blind_spot_analysis: [
        'Cruzando os dados da tela',
        'Procurando pontos cegos',
        'Verificando riscos',
        'Organizando os achados',
    ],
    money_finder: [
        'Procurando valores parados',
        'Conferindo cobranças e faturamento',
        'Separando valores por tipo',
    ],
    investigate: [
        'Levantando evidências',
        'Comparando períodos',
        'Testando hipóteses',
    ],
    decision_simulator: [
        'Carregando os valores reais',
        'Montando o simulador',
        'Avaliando riscos da decisão',
    ],
    recommend: [
        'Analisando os dados da empresa',
        'Comparando alternativas',
        'Estimando benefícios',
    ],
    audit: [
        'Rodando as verificações',
        'Conferindo regras de negócio',
        'Separando inconsistências',
    ],
    explain_history: [
        'Reunindo o histórico do registro',
        'Ordenando os acontecimentos',
        'Destacando o que importa',
    ],
    build: [
        'Montando a tela',
        'Gerando a interface',
        'Validando a tela',
        'Finalizando alterações',
    ],
};

export default function AiThinkingIndicator({ mode = 'message', label = null }) {
    const phrases = PHRASE_SETS[mode] ?? PHRASE_SETS.message;
    const [index, setIndex] = useState(0);
    const [visible, setVisible] = useState(true);
    const useExternalLabel = typeof label === 'string' && label.trim() !== '';

    useEffect(() => {
        setIndex(0);
        setVisible(true);
    }, [mode, label]);

    useEffect(() => {
        if (useExternalLabel) {
            return undefined;
        }

        const rotate = setInterval(() => {
            setVisible(false);

            window.setTimeout(() => {
                setIndex((current) => (current + 1) % phrases.length);
                setVisible(true);
            }, 180);
        }, 2400);

        return () => clearInterval(rotate);
    }, [phrases.length, useExternalLabel]);

    const phrase = useExternalLabel ? label.trim() : phrases[index];

    return (
        <div className="copilot-animate-bubble-in flex items-start gap-2.5 pr-4">
            <span className="relative mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center overflow-hidden rounded-xl text-white shadow-md shadow-violet-500/25">
                <span aria-hidden className="copilot-orbit-ring copilot-animate-orbit-fast absolute -inset-2" />
                <span className="relative flex h-[1.65rem] w-[1.65rem] items-center justify-center rounded-[0.6rem] bg-gradient-to-br from-indigo-500 via-violet-500 to-fuchsia-500">
                    <Icon name="wand-magic-sparkles" className="copilot-animate-sparkle text-xs" />
                </span>
            </span>
            <div className="min-w-0 flex-1 rounded-2xl rounded-tl-md border border-gray-200/70 bg-white/80 px-4 py-3 shadow-sm backdrop-blur dark:border-gray-700/70 dark:bg-gray-800/80">
                <div className="flex items-center gap-2">
                    <span
                        className={`copilot-shimmer-text copilot-animate-shimmer text-sm font-medium transition-opacity duration-200 ${
                            visible ? 'opacity-100' : 'opacity-0'
                        }`}
                    >
                        {phrase}
                    </span>
                    <span className="flex items-center gap-1" aria-hidden>
                        {[0, 150, 300].map((delay) => (
                            <span
                                key={delay}
                                className="inline-block h-1.5 w-1.5 animate-bounce rounded-full bg-violet-400 dark:bg-violet-300"
                                style={{ animationDelay: `${delay}ms` }}
                            />
                        ))}
                    </span>
                </div>
            </div>
        </div>
    );
}
