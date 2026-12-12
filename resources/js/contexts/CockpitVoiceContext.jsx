import { isPdvTerminalActive } from '@/config/commandPalette';
import {
    isCockpitVoiceShortcut,
    queueCockpitVoice,
} from '@/config/cockpitVoice';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { unlockMicrophoneAudio } from '@/utils/microphoneAudio';
import { createContext, useCallback, useContext, useEffect, useMemo } from 'react';

const CockpitVoiceContext = createContext(null);

export function CockpitVoiceProvider({ children }) {
    const { openTab } = useWorkspaceTabs();

    const requestOpen = useCallback(({ welcome = false } = {}) => {
        unlockMicrophoneAudio();
        queueCockpitVoice({ welcome });
        openTab({ route: 'cockpit.index' });
    }, [openTab]);

    useEffect(() => {
        const onKeyDown = (event) => {
            if (!isCockpitVoiceShortcut(event)) {
                return;
            }

            if (isPdvTerminalActive()) {
                return;
            }

            event.preventDefault();
            requestOpen({ welcome: false });
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [requestOpen]);

    const value = useMemo(
        () => ({ requestOpen }),
        [requestOpen],
    );

    return (
        <CockpitVoiceContext.Provider value={value}>
            {children}
        </CockpitVoiceContext.Provider>
    );
}

export function useCockpitVoice() {
    const context = useContext(CockpitVoiceContext);

    if (!context) {
        throw new Error('useCockpitVoice must be used within CockpitVoiceProvider');
    }

    return context;
}
