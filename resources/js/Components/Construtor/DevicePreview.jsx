export const PREVIEW_DEVICES = {
    desktop: {
        id: 'desktop',
        label: 'Desktop',
        icon: 'fa-desktop',
        width: null,
    },
    tablet: {
        id: 'tablet',
        label: 'Tablet',
        icon: 'fa-tablet-screen-button',
        width: 768,
    },
    mobile: {
        id: 'mobile',
        label: 'Mobile',
        icon: 'fa-mobile-screen-button',
        width: 390,
    },
};

export function DevicePreviewToolbar({ value, onChange, className = '' }) {
    return (
        <div
            className={`inline-flex items-center gap-0.5 rounded-md border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-600 dark:bg-gray-800 ${className}`}
            role="group"
            aria-label="Tamanho do dispositivo"
        >
            {Object.values(PREVIEW_DEVICES).map((device) => {
                const active = value === device.id;

                return (
                    <button
                        key={device.id}
                        type="button"
                        onClick={() => onChange(device.id)}
                        title={device.label}
                        aria-label={device.label}
                        aria-pressed={active}
                        className={`inline-flex h-7 w-8 items-center justify-center rounded text-xs transition ${
                            active
                                ? 'bg-white text-indigo-600 shadow-sm dark:bg-gray-900 dark:text-indigo-400'
                                : 'text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200'
                        }`}
                    >
                        <i className={`fa-solid ${device.icon}`} aria-hidden />
                    </button>
                );
            })}
        </div>
    );
}

export function DevicePreviewFrame({ device, children, className = '' }) {
    const preset = PREVIEW_DEVICES[device] ?? PREVIEW_DEVICES.desktop;

    if (device === 'desktop') {
        return (
            <div className={`flex h-full min-h-0 w-full min-w-0 flex-col overflow-x-hidden overflow-y-auto ${className}`}>
                {children}
            </div>
        );
    }

    const isMobile = device === 'mobile';

    return (
        <div className={`flex h-full min-h-0 justify-center ${className}`}>
            <div
                className={`flex h-full max-h-full min-h-0 max-w-full flex-col overflow-hidden bg-gray-900 shadow-2xl ${
                    isMobile ? 'rounded-[2.25rem] border-[10px] border-gray-900' : 'rounded-2xl border-[8px] border-gray-900'
                }`}
                style={{ width: preset.width }}
            >
                {isMobile && (
                    <div className="flex h-7 shrink-0 items-center justify-center bg-gray-900">
                        <div className="h-1 w-14 rounded-full bg-gray-700" />
                    </div>
                )}
                <div className="min-h-0 flex-1 overflow-x-auto overflow-y-auto bg-white dark:bg-gray-900">
                    {children}
                </div>
                {isMobile && <div className="h-2 shrink-0 bg-gray-900" />}
            </div>
        </div>
    );
}
