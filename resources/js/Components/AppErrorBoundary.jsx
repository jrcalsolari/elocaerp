import { Component } from 'react';

export default class AppErrorBoundary extends Component {
    constructor(props) {
        super(props);
        this.state = { error: null };
    }

    static getDerivedStateFromError(error) {
        return { error };
    }

    componentDidCatch(error, info) {
        console.error('[Gestão Hub] Falha ao renderizar', error, info);
    }

    render() {
        if (!this.state.error) {
            return this.props.children;
        }

        const message = this.state.error?.message || String(this.state.error);
        const stack = this.state.error?.stack || '';

        return (
            <div className="flex min-h-screen items-center justify-center bg-gray-100 p-6 dark:bg-gray-950">
                <div className="w-full max-w-2xl rounded-xl border border-rose-200 bg-white p-6 shadow-sm dark:border-rose-900 dark:bg-gray-900">
                    <h1 className="text-lg font-semibold text-rose-800 dark:text-rose-200">
                        Não foi possível abrir esta tela
                    </h1>
                    <p className="mt-2 text-sm text-gray-600 dark:text-gray-300">
                        Recarregue a página. Se o problema continuar, envie a mensagem abaixo.
                    </p>
                    <pre className="mt-4 max-h-64 overflow-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-800 dark:bg-gray-950 dark:text-gray-200">
                        {stack || message}
                    </pre>
                    <button
                        type="button"
                        className="mt-4 rounded-md bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                        onClick={() => window.location.reload()}
                    >
                        Recarregar
                    </button>
                </div>
            </div>
        );
    }
}
