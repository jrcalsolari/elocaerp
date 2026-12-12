const React = window.__CONSTRUTOR_PREVIEW__.React;

export function Link({ href, children, className, ...props }) {
    return React.createElement('a', { href: href ?? '#', className, ...props }, children);
}

export const router = {
    visit: () => {},
    get: () => {},
    post: () => {},
    put: () => {},
    patch: () => {},
    delete: () => {},
    reload: () => {},
};

export function Head() {
    return null;
}

export function usePage() {
    return { props: {} };
}

export function useForm(initial = {}) {
    const [data, setData] = React.useState(initial);

    return {
        data,
        setData: (key, value) => setData((current) => ({ ...current, [key]: value })),
        processing: false,
        errors: {},
        post: () => {},
        put: () => {},
        patch: () => {},
        delete: () => {},
        reset: () => setData(initial),
    };
}
