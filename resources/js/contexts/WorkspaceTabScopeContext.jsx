import { createContext, useContext } from 'react';

const WorkspaceTabScopeContext = createContext({ isActive: true, tabKey: null });

export function WorkspaceTabScopeProvider({ isActive, tabKey, children }) {
    return (
        <WorkspaceTabScopeContext.Provider value={{ isActive, tabKey }}>
            {children}
        </WorkspaceTabScopeContext.Provider>
    );
}

export function useWorkspaceTabScope() {
    return useContext(WorkspaceTabScopeContext);
}
