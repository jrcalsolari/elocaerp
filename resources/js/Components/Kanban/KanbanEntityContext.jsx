import { createContext, useContext } from 'react';

const KanbanEntityContext = createContext(null);

export function KanbanEntityProvider({ entity = null, children }) {
    return (
        <KanbanEntityContext.Provider value={entity}>
            {children}
        </KanbanEntityContext.Provider>
    );
}

export function useKanbanEntity() {
    return useContext(KanbanEntityContext);
}
