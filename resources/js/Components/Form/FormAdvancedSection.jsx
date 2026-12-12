import FormSection from '@/Components/FormSection';

/**
 * Seção colapsada padrão §17 — "Modo avançado".
 * Use no create essencial; edit mantém campos visíveis conforme necessidade.
 *
 * Regra: só campos opcionais / com default silencioso. Nunca coloque `required`
 * aqui — obrigatório sem inferência segura fica no 1º paint (essencial).
 */
export default function FormAdvancedSection({
    children,
    description = 'Só se precisar alterar padrões do tenant ou detalhes opcionais.',
    ...props
}) {
    return (
        <FormSection
            title="Modo avançado"
            icon="sliders"
            tone="sky"
            defaultOpen={false}
            description={description}
            {...props}
        >
            {children}
        </FormSection>
    );
}
