import Modal from '@/Components/Modal';
import { PAPER_PRESETS } from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';

export default function PrintPageSetupDialog({ show, design, onClose, onSave }) {
    if (!show) return null;

    const page = design.page;

    const updatePage = (patch) => onSave({ ...design, page: { ...page, ...patch } });
    const updateMargin = (key, value) => onSave({
        ...design,
        page: { ...page, margin: { ...page.margin, [key]: Number(value) } },
    });

    const applyPreset = (presetKey) => {
        const preset = PAPER_PRESETS[presetKey];
        if (!preset) return;
        onSave({
            ...design,
            page: {
                ...page,
                widthMm: preset.widthMm,
                heightMm: preset.heightMm,
            },
        });
    };

    const matchingPreset = Object.entries(PAPER_PRESETS).find(
        ([, p]) => p.widthMm === page.widthMm && p.heightMm === page.heightMm,
    )?.[0] ?? 'custom';

    return (
        <Modal show={show} onClose={onClose} maxWidth="lg">
            <div className="p-6">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Configurar página</h2>

                <label className="mt-4 block text-sm">
                    <span className="text-gray-600 dark:text-gray-300">Tamanho do papel</span>
                    <select
                        className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                        value={matchingPreset}
                        onChange={(e) => {
                            if (e.target.value !== 'custom') {
                                applyPreset(e.target.value);
                            }
                        }}
                    >
                        {Object.entries(PAPER_PRESETS).map(([key, preset]) => (
                            <option key={key} value={key}>
                                {preset.label} ({preset.widthMm} × {preset.heightMm} mm)
                            </option>
                        ))}
                    </select>
                </label>

                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                    <label className="block text-sm">
                        <span className="text-gray-600 dark:text-gray-300">Orientação</span>
                        <select
                            className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900"
                            value={page.orientation}
                            onChange={(e) => updatePage({ orientation: e.target.value })}
                        >
                            <option value="portrait">Retrato</option>
                            <option value="landscape">Paisagem</option>
                        </select>
                    </label>
                    <label className="block text-sm">
                        <span className="text-gray-600 dark:text-gray-300">Largura (mm)</span>
                        <input type="number" className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={page.widthMm} onChange={(e) => updatePage({ widthMm: Number(e.target.value) })} />
                    </label>
                    <label className="block text-sm">
                        <span className="text-gray-600 dark:text-gray-300">Altura (mm)</span>
                        <input type="number" className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={page.heightMm} onChange={(e) => updatePage({ heightMm: Number(e.target.value) })} />
                    </label>
                    <label className="block text-sm">
                        <span className="text-gray-600 dark:text-gray-300">Distância cabeçalho (mm)</span>
                        <input type="number" className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={page.headerDistanceMm} onChange={(e) => updatePage({ headerDistanceMm: Number(e.target.value) })} />
                    </label>
                    <label className="block text-sm">
                        <span className="text-gray-600 dark:text-gray-300">Distância rodapé (mm)</span>
                        <input type="number" className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={page.footerDistanceMm} onChange={(e) => updatePage({ footerDistanceMm: Number(e.target.value) })} />
                    </label>
                </div>

                <p className="mt-4 text-xs text-gray-500">Margens da página (área imprimível)</p>
                <div className="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[
                        ['topMm', 'Superior'],
                        ['rightMm', 'Direita'],
                        ['bottomMm', 'Inferior'],
                        ['leftMm', 'Esquerda'],
                    ].map(([key, label]) => (
                        <label key={key} className="block text-sm">
                            <span className="text-gray-600 dark:text-gray-300">{label}</span>
                            <input type="number" className="mt-1 block w-full rounded-md border-gray-300 dark:border-gray-700 dark:bg-gray-900" value={page.margin[key]} onChange={(e) => updateMargin(key, e.target.value)} />
                        </label>
                    ))}
                </div>

                <div className="mt-4 space-y-2">
                    <label className="flex items-center gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={Boolean(page.repeatHeader)}
                            onChange={(e) => updatePage({ repeatHeader: e.target.checked })}
                        />
                        Repetir cabeçalho em todas as páginas
                    </label>
                    <p className="pl-6 text-xs text-gray-500 dark:text-gray-400">
                        Desmarcado: o cabeçalho (logo, título etc.) aparece só na primeira página. O rodapé com número de página continua em todas.
                    </p>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={page.differentFirstPage} onChange={(e) => updatePage({ differentFirstPage: e.target.checked })} />
                        Primeira página diferente
                    </label>
                    <label className="flex items-center gap-2 text-sm">
                        <input type="checkbox" checked={page.differentOddEven} onChange={(e) => updatePage({ differentOddEven: e.target.checked })} />
                        Páginas ímpares e pares diferentes
                    </label>
                </div>

                <div className="mt-6 flex justify-end">
                    <button type="button" className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white" onClick={onClose}>Fechar</button>
                </div>
            </div>
        </Modal>
    );
}
