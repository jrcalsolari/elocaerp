const preview = window.__CONSTRUTOR_PREVIEW__;
const jsxRuntime = preview.jsxRuntime;

export const jsx = jsxRuntime.jsx;
export const jsxs = jsxRuntime.jsxs;
export const jsxDEV = jsxRuntime.jsxDEV ?? jsxRuntime.jsx;
export const Fragment = jsxRuntime.Fragment ?? preview.React.Fragment;
