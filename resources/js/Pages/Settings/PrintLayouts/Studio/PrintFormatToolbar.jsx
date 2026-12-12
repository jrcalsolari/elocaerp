import AlignButtons from '@/Pages/Settings/PrintLayouts/Studio/AlignButtons';
import { FONT_WHITELIST } from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';

export default function PrintFormatToolbar({
    selection,
    canFormat,
    canUndo = false,
    canRedo = false,
    zoom = 1,
    showGrid = false,
    showMargins = true,
    onApply,
    onUndo,
    onRedo,
    onZoomChange,
    onToggleGrid,
    onToggleMargins,
}) {
    const style = selection?.run ?? {};

    const apply = (patch) => onApply?.({ ...style, ...patch });

    return (
        <div className="flex flex-wrap items-center gap-2 border-b border-gray-200 bg-white px-4 py-2 dark:border-gray-700 dark:bg-gray-900">
            <div className="flex items-center gap-1 border-r border-gray-200 pr-2 dark:border-gray-700">
                <button
                    type="button"
                    disabled={!canUndo}
                    title="Desfazer (Ctrl+Z)"
                    className="rounded px-2 py-1 text-sm hover:bg-gray-100 disabled:opacity-40 dark:hover:bg-gray-800"
                    onClick={onUndo}
                >
                    <i className="fa-solid fa-rotate-left" aria-hidden />
                </button>
                <button
                    type="button"
                    disabled={!canRedo}
                    title="Refazer (Ctrl+Shift+Z)"
                    className="rounded px-2 py-1 text-sm hover:bg-gray-100 disabled:opacity-40 dark:hover:bg-gray-800"
                    onClick={onRedo}
                >
                    <i className="fa-solid fa-rotate-right" aria-hidden />
                </button>
            </div>

            <div className="flex items-center gap-1 border-r border-gray-200 pr-2 dark:border-gray-700">
                <button
                    type="button"
                    title="Diminuir zoom"
                    className="rounded px-2 py-1 text-xs hover:bg-gray-100 dark:hover:bg-gray-800"
                    onClick={() => onZoomChange?.(Math.max(0.5, Math.round((zoom - 0.1) * 10) / 10))}
                >
                    −
                </button>
                <select
                    className="min-w-[5.5rem] rounded border-gray-300 py-1 pl-2 pr-7 text-xs dark:border-gray-700 dark:bg-gray-800"
                    value={zoom}
                    onChange={(e) => onZoomChange?.(Number(e.target.value))}
                    title="Zoom"
                >
                    {[0.5, 0.75, 1, 1.25, 1.5, 2].map((z) => (
                        <option key={z} value={z}>{Math.round(z * 100)}%</option>
                    ))}
                </select>
                <button
                    type="button"
                    title="Aumentar zoom"
                    className="rounded px-2 py-1 text-xs hover:bg-gray-100 dark:hover:bg-gray-800"
                    onClick={() => onZoomChange?.(Math.min(2, Math.round((zoom + 0.1) * 10) / 10))}
                >
                    +
                </button>
                <button
                    type="button"
                    title="Alternar grade"
                    className={`rounded px-2 py-1 text-xs ${showGrid ? 'bg-indigo-100 text-indigo-700' : 'hover:bg-gray-100 dark:hover:bg-gray-800'}`}
                    onClick={onToggleGrid}
                >
                    Grade
                </button>
                <button
                    type="button"
                    title="Alternar guias de margem"
                    className={`rounded px-2 py-1 text-xs ${showMargins ? 'bg-indigo-100 text-indigo-700' : 'hover:bg-gray-100 dark:hover:bg-gray-800'}`}
                    onClick={onToggleMargins}
                >
                    Margens
                </button>
            </div>

            <select
                className="rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800"
                value={style.fontFamily ?? 'Arial'}
                disabled={!canFormat}
                onChange={(e) => apply({ fontFamily: e.target.value })}
            >
                {FONT_WHITELIST.map((font) => (
                    <option key={font} value={font}>{font}</option>
                ))}
            </select>

            <input
                type="number"
                min="6"
                max="72"
                className="w-16 rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800"
                value={style.fontSizePt ?? 11}
                disabled={!canFormat}
                onChange={(e) => apply({ fontSizePt: Number(e.target.value) })}
            />

            <input
                type="number"
                min="0.8"
                max="3"
                step="0.05"
                className="w-14 rounded border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-800"
                value={selection?.lineHeight ?? 1.15}
                disabled={!canFormat}
                title="Entrelinhas"
                onChange={(e) => onApply?.({ lineHeight: Number(e.target.value) })}
            />

            <button type="button" disabled={!canFormat} className={`rounded px-2 py-1 text-sm font-bold ${style.bold ? 'bg-indigo-100 text-indigo-700' : 'hover:bg-gray-100 disabled:opacity-40'}`} onClick={() => apply({ bold: !style.bold })}>N</button>
            <button type="button" disabled={!canFormat} className={`rounded px-2 py-1 text-sm italic ${style.italic ? 'bg-indigo-100 text-indigo-700' : 'hover:bg-gray-100 disabled:opacity-40'}`} onClick={() => apply({ italic: !style.italic })}>I</button>
            <button type="button" disabled={!canFormat} className={`rounded px-2 py-1 text-sm underline ${style.underline ? 'bg-indigo-100 text-indigo-700' : 'hover:bg-gray-100 disabled:opacity-40'}`} onClick={() => apply({ underline: !style.underline })}>S</button>
            <button type="button" disabled={!canFormat} className={`rounded px-2 py-1 text-sm line-through ${style.strike ? 'bg-indigo-100 text-indigo-700' : 'hover:bg-gray-100 disabled:opacity-40'}`} onClick={() => apply({ strike: !style.strike })}>T</button>

            <input
                type="color"
                value={style.color ?? '#111827'}
                disabled={!canFormat}
                onChange={(e) => apply({ color: e.target.value })}
                className="h-8 w-10 cursor-pointer rounded border border-gray-300 disabled:opacity-40"
                title="Cor do texto"
            />

            <input
                type="color"
                value={style.background && style.background !== 'transparent' ? style.background : '#ffffff'}
                disabled={!canFormat}
                onChange={(e) => apply({ background: e.target.value })}
                className="h-8 w-10 cursor-pointer rounded border border-gray-300 disabled:opacity-40"
                title="Cor de fundo"
            />

            <AlignButtons
                className="ml-1"
                value={selection?.align ?? 'left'}
                disabled={!canFormat}
                onChange={(align) => onApply?.({ align })}
            />
        </div>
    );
}
