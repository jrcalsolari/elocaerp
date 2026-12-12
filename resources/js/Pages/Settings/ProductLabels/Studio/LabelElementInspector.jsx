import DangerButton from '@/Components/DangerButton';
import FormField from '@/Components/Form/FormField';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';

export default function LabelElementInspector({
    element,
    onChange,
    onDelete,
    onDuplicate,
}) {
    if (!element) {
        return (
            <div className="rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
                Selecione um elemento no canvas para editar propriedades.
            </div>
        );
    }

    const style = element.style ?? {};

    const update = (patch) => onChange({ ...element, ...patch });
    const updateStyle = (patch) => onChange({ ...element, style: { ...style, ...patch } });

    return (
        <div className="space-y-4">
            <div className="flex items-center justify-between">
                <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Propriedades</h3>
                <span className="rounded bg-gray-100 px-2 py-0.5 text-xs uppercase text-gray-600 dark:bg-gray-800 dark:text-gray-300">{element.type}</span>
            </div>

            {(element.type === 'text' || element.type === 'barcode' || element.type === 'qr' || element.type === 'image') && (
                <FormField label="Conteúdo">
                    <textarea
                        className="block w-full rounded-md border-gray-300 font-mono text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                        rows={3}
                        value={element.content ?? ''}
                        onChange={(e) => update({ content: e.target.value })}
                        placeholder={element.type === 'image' ? '{{produto.imagem}}' : '{{campo}}'}
                    />
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        {element.type === 'image'
                            ? <>URL fixa ou campo dinâmico, ex.: {'{{produto.imagem}}'} ou {'{{filial.logo}}'}.</>
                            : <>Use chaves duplas para campos dinâmicos, ex.: {'{{titulo}}'} ou Cód: {'{{codigo}}'}.</>}
                    </p>
                </FormField>
            )}

            {element.type === 'image' && (
                <FormField label="Ajuste da imagem">
                    <select className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900" value={style.fit ?? 'contain'} onChange={(e) => updateStyle({ fit: e.target.value })}>
                        <option value="contain">Conter (proporção)</option>
                        <option value="cover">Cobrir (recortar)</option>
                        <option value="fill">Esticar</option>
                    </select>
                </FormField>
            )}

            {element.type === 'shape' && (
                <FormField label="Tipo">
                    <select className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900" value={style.shape ?? 'line'} onChange={(e) => updateStyle({ shape: e.target.value })}>
                        <option value="line">Linha</option>
                        <option value="rect">Retângulo</option>
                    </select>
                </FormField>
            )}

            {element.type === 'text' && (
                <>
                    <FormField label="Tamanho da fonte (pt)">
                        <TextInput type="number" min="6" max="24" value={style.fontSize ?? 9} onChange={(e) => updateStyle({ fontSize: Number(e.target.value) })} />
                    </FormField>
                    <FormField label="Alinhamento">
                        <select className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900" value={style.align ?? 'left'} onChange={(e) => updateStyle({ align: e.target.value })}>
                            <option value="left">Esquerda</option>
                            <option value="center">Centro</option>
                            <option value="right">Direita</option>
                        </select>
                    </FormField>
                    <FormField label="Negrito">
                        <select className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900" value={style.fontWeight ?? '400'} onChange={(e) => updateStyle({ fontWeight: e.target.value })}>
                            <option value="400">Normal</option>
                            <option value="700">Negrito</option>
                        </select>
                    </FormField>
                </>
            )}

            {element.type === 'barcode' && (
                <FormField label="Simbologia">
                    <select className="block w-full rounded-md border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900" value={style.symbology ?? 'auto'} onChange={(e) => updateStyle({ symbology: e.target.value })}>
                        <option value="auto">Automática</option>
                        <option value="ean13">EAN-13</option>
                        <option value="code128">CODE128</option>
                    </select>
                </FormField>
            )}

            <div className="grid grid-cols-2 gap-2">
                <FormField label="X (mm)"><TextInput type="number" step="0.5" value={element.x} onChange={(e) => update({ x: Number(e.target.value) })} /></FormField>
                <FormField label="Y (mm)"><TextInput type="number" step="0.5" value={element.y} onChange={(e) => update({ y: Number(e.target.value) })} /></FormField>
                <FormField label="Largura (mm)"><TextInput type="number" step="0.5" value={element.w} onChange={(e) => update({ w: Number(e.target.value) })} /></FormField>
                <FormField label="Altura (mm)"><TextInput type="number" step="0.5" value={element.h} onChange={(e) => update({ h: Number(e.target.value) })} /></FormField>
            </div>

            <div className="flex gap-2">
                <SecondaryButton type="button" icon="copy" onClick={() => onDuplicate(element)}>Duplicar</SecondaryButton>
                <DangerButton type="button" icon="trash" onClick={() => onDelete(element.id)}>Remover</DangerButton>
            </div>
        </div>
    );
}
