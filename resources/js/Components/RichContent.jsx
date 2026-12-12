import { renderRichContent } from '@/utils/richContent';

const CONTENT_CLASS = [
    'space-y-2 text-sm leading-relaxed text-gray-700 dark:text-gray-200',
    '[&_a]:font-medium [&_a]:text-indigo-600 [&_a]:underline [&_a]:underline-offset-2 dark:[&_a]:text-indigo-300',
    '[&_h1]:text-base [&_h1]:font-semibold [&_h2]:text-sm [&_h2]:font-semibold [&_h3]:font-semibold [&_h4]:font-semibold',
    '[&_h1]:text-gray-900 [&_h2]:text-gray-900 [&_h3]:text-gray-900 dark:[&_h1]:text-gray-100 dark:[&_h2]:text-gray-100 dark:[&_h3]:text-gray-100',
    '[&_ul]:my-1.5 [&_ul]:list-disc [&_ul]:space-y-0.5 [&_ul]:pl-5',
    '[&_ol]:my-1.5 [&_ol]:list-decimal [&_ol]:space-y-0.5 [&_ol]:pl-5',
    '[&_blockquote]:my-2 [&_blockquote]:border-l-2 [&_blockquote]:border-gray-300 [&_blockquote]:pl-3 [&_blockquote]:text-gray-600 dark:[&_blockquote]:border-gray-600 dark:[&_blockquote]:text-gray-300',
    '[&_pre]:my-2 [&_pre]:overflow-x-auto [&_pre]:rounded-lg [&_pre]:bg-gray-900 [&_pre]:p-3 [&_pre]:text-xs [&_pre]:text-gray-100',
    '[&_code]:rounded [&_code]:bg-black/10 [&_code]:px-1 [&_code]:py-0.5 [&_code]:text-[0.85em] dark:[&_code]:bg-white/10',
    '[&_table]:w-full [&_table]:border-collapse [&_table]:text-left',
    '[&_th]:border [&_th]:border-gray-200 [&_th]:px-2 [&_th]:py-1 [&_th]:font-semibold dark:[&_th]:border-gray-700',
    '[&_td]:border [&_td]:border-gray-200 [&_td]:px-2 [&_td]:py-1 dark:[&_td]:border-gray-700',
    '[&_img]:h-auto [&_img]:max-w-full [&_img]:rounded',
    '[&_p]:whitespace-pre-wrap',
].join(' ');

export default function RichContent({ text, className = '' }) {
    const html = renderRichContent(text);

    if (!html) {
        return null;
    }

    return (
        <div
            className={`${CONTENT_CLASS} ${className}`}
            dangerouslySetInnerHTML={{ __html: html }}
        />
    );
}
