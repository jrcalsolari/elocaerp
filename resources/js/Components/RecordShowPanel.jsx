import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    themeFromStatus,
} from '@/Components/RecordShow';

function FieldsSection({ title, icon, description = null, fields, columns }) {
    const visible = (fields ?? []).filter(Boolean);

    if (visible.length === 0) {
        return null;
    }

    return (
        <ShowSection title={title} icon={icon} description={description}>
            <ShowFieldGrid columns={columns}>
                {visible.map((field) => (
                    <ShowDetailField
                        key={field.label}
                        label={field.label}
                        value={field.value}
                        icon={field.icon}
                        hint={field.hint}
                        mono={field.mono}
                        emphasize={field.emphasize}
                        span={field.span}
                    />
                ))}
            </ShowFieldGrid>
        </ShowSection>
    );
}

/**
 * Tela de detalhe pronta: capa + seções de campos. Use `fields` para uma seção única ou `sections`
 * ({ title, icon, fields }) para agrupar; `aside` vira a coluna lateral.
 */
export default function RecordShowPanel({
    title = null,
    eyebrow = null,
    eyebrowIcon = null,
    subtitle = null,
    meta = [],
    theme = null,
    status = null,
    badge = null,
    chips = [],
    amount = null,
    amountLabel = null,
    amountHint = null,
    facts = [],
    actions = null,
    fields = [],
    fieldsTitle = 'Detalhes',
    fieldsIcon = 'circle-info',
    sections = [],
    columns = 3,
    aside = null,
    children = null,
}) {
    const resolvedTheme = theme ?? themeFromStatus(status);
    const groups = sections.length
        ? sections
        : [{ title: fieldsTitle, icon: fieldsIcon, fields }];

    return (
        <div className="space-y-5">
            {title && (
                <RecordShowHero
                    theme={resolvedTheme}
                    eyebrow={eyebrow}
                    eyebrowIcon={eyebrowIcon}
                    title={title}
                    subtitle={subtitle}
                    meta={meta}
                    badge={badge}
                    chips={chips}
                    amount={amount}
                    amountLabel={amountLabel}
                    amountHint={amountHint}
                    facts={facts}
                    actions={actions}
                />
            )}
            <ShowLayout aside={aside}>
                {groups.map((group, index) => (
                    <FieldsSection
                        key={group.title ?? index}
                        title={group.title}
                        icon={group.icon}
                        description={group.description}
                        fields={group.fields}
                        columns={group.columns ?? columns}
                    />
                ))}
                {children}
            </ShowLayout>
        </div>
    );
}
