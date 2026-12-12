/** Wrapper full-width para seções de formulário. */
export default function FormLayout({ children, className = '' }) {
    return <div className={`w-full ${className}`.trim()}>{children}</div>;
}
