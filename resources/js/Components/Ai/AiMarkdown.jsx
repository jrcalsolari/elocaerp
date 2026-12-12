import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';

const COMPONENTS = {
    p: ({ node, ...props }) => <p className="leading-relaxed [&:not(:first-child)]:mt-2" {...props} />,
    strong: ({ node, ...props }) => <strong className="font-semibold text-gray-900 dark:text-white" {...props} />,
    em: ({ node, ...props }) => <em className="italic" {...props} />,
    a: ({ node, ...props }) => (
        <a
            className="font-medium text-indigo-600 underline decoration-indigo-300 underline-offset-2 hover:text-indigo-700 dark:text-indigo-300 dark:decoration-indigo-700"
            target="_blank"
            rel="noopener noreferrer"
            {...props}
        />
    ),
    ul: ({ node, ...props }) => <ul className="mt-2 list-disc space-y-1 pl-5 marker:text-indigo-400" {...props} />,
    ol: ({ node, ...props }) => <ol className="mt-2 list-decimal space-y-1 pl-5 marker:font-semibold marker:text-indigo-500" {...props} />,
    li: ({ node, ...props }) => <li className="leading-relaxed" {...props} />,
    h1: ({ node, ...props }) => <h3 className="mt-3 text-base font-bold text-gray-900 first:mt-0 dark:text-white" {...props} />,
    h2: ({ node, ...props }) => <h3 className="mt-3 text-[0.95rem] font-bold text-gray-900 first:mt-0 dark:text-white" {...props} />,
    h3: ({ node, ...props }) => <h4 className="mt-3 text-sm font-semibold text-gray-900 first:mt-0 dark:text-white" {...props} />,
    h4: ({ node, ...props }) => <h4 className="mt-2 text-sm font-semibold text-gray-900 first:mt-0 dark:text-white" {...props} />,
    blockquote: ({ node, ...props }) => (
        <blockquote className="mt-2 border-l-4 border-indigo-200 pl-3 text-gray-600 dark:border-indigo-800 dark:text-gray-300" {...props} />
    ),
    hr: () => <hr className="my-3 border-gray-200 dark:border-gray-700" />,
    code: ({ node, className, children, ...props }) => {
        const isBlock = /language-/.test(className ?? '') || String(children).includes('\n');

        if (isBlock) {
            return <code className={`${className ?? ''} block`} {...props}>{children}</code>;
        }

        return (
            <code className="rounded-md bg-indigo-50 px-1.5 py-0.5 font-mono text-[0.8em] text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-200" {...props}>
                {children}
            </code>
        );
    },
    pre: ({ node, ...props }) => (
        <pre className="mt-2 overflow-x-auto rounded-xl bg-gray-900 p-3 font-mono text-xs leading-relaxed text-gray-100 dark:bg-black/60" {...props} />
    ),
    table: ({ node, ...props }) => (
        <div className="mt-2 overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
            <table className="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700" {...props} />
        </div>
    ),
    thead: ({ node, ...props }) => <thead className="bg-gray-50 dark:bg-gray-900/60" {...props} />,
    tbody: ({ node, ...props }) => <tbody className="divide-y divide-gray-100 dark:divide-gray-800" {...props} />,
    th: ({ node, ...props }) => <th className="whitespace-nowrap px-3 py-2 text-left font-semibold text-gray-700 dark:text-gray-200" {...props} />,
    td: ({ node, ...props }) => <td className="px-3 py-2 align-top text-gray-700 dark:text-gray-300" {...props} />,
};

/** Markdown seguro (sem HTML cru) para respostas do copiloto. */
export default function AiMarkdown({ content }) {
    if (! content) {
        return null;
    }

    return (
        <div className="break-words text-sm">
            <ReactMarkdown remarkPlugins={[remarkGfm]} components={COMPONENTS}>
                {content}
            </ReactMarkdown>
        </div>
    );
}
