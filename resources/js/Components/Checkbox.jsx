import { checkboxClasses } from '@/config/formClasses';

export default function Checkbox({ className = '', ...props }) {
    return (
        <input
            {...props}
            type="checkbox"
            className={`${checkboxClasses} ${className}`}
        />
    );
}
