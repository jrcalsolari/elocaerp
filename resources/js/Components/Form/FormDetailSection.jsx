import FormSection from '@/Components/FormSection';
import { hasErrorsIn, summarizeFields } from '@/utils/formSummary';

/**
 * Seção de detalhe (§17.2): agrupa campos opcionais por assunto de negócio,
 * recolhida por padrão, mostrando no cabeçalho o resumo do que já está preenchido.
 *
 * Regras:
 * - Título é o assunto (Pagamento, Entrega, Fiscal…), nunca um balde genérico.
 * - Nunca coloque campo `required` aqui — obrigatório fica no essencial.
 * - Contexto (filial, depósito, tabela) não entra aqui: vai na FormContextBar.
 * - Abre sozinha quando há erro de validação em `fields`.
 */
export default function FormDetailSection({
    title,
    icon = 'sliders',
    tone = 'slate',
    summary = [],
    emptySummary = 'Opcional',
    fields = [],
    errors = null,
    persistKey = null,
    defaultOpen = false,
    description = null,
    dataTourSection = null,
    className = '',
    children,
}) {
    const summaryText = typeof summary === 'string' ? summary : summarizeFields(summary);

    return (
        <FormSection
            title={title}
            icon={icon}
            tone={tone}
            defaultOpen={defaultOpen}
            forceOpen={hasErrorsIn(errors, fields)}
            persistKey={persistKey ? `detail:${persistKey}` : null}
            description={description}
            summary={summaryText || emptySummary}
            dataTourSection={dataTourSection}
            className={className}
        >
            {children}
        </FormSection>
    );
}
