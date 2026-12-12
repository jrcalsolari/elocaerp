import { renderMarkdown } from '@/utils/markdown';

export { plainTextFromMarkdown, renderMarkdown } from '@/utils/markdown';

export default function MarkdownContent({ text, className = '' }) {
    if (!text) {
        return null;
    }

    return (
        <div
            className={`space-y-2 text-sm leading-relaxed ${className}`}
            dangerouslySetInnerHTML={{ __html: renderMarkdown(text) }}
        />
    );
}
