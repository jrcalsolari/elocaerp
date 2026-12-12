const preview = window.__CONSTRUTOR_PREVIEW__;
const runtime = preview.jsxDevRuntime ?? preview.jsxRuntime;

export const jsx = runtime.jsx;
export const jsxs = runtime.jsxs;
export const jsxDEV = runtime.jsxDEV ?? runtime.jsx;
export const Fragment = runtime.Fragment ?? preview.React.Fragment;
