export default function Icon({ name, className = '', ...props }) {
    if (!name) {
        return null;
    }

    return (
        <i
            className={`fa-solid fa-${name}${className ? ` ${className}` : ''}`}
            aria-hidden
            {...props}
        />
    );
}
