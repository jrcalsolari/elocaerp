import { createContext, useContext } from 'react';

const HoistedPageContext = createContext(false);

export function HoistedPageProvider({ children }) {
    return <HoistedPageContext.Provider value={true}>{children}</HoistedPageContext.Provider>;
}

export function useHoistedPage() {
    return useContext(HoistedPageContext);
}
