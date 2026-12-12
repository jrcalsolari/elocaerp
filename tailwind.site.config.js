import defaultTheme from 'tailwindcss/defaultTheme';

/**
 * Tailwind do site institucional (resources/css/site.css): escaneia só as views
 * do site para gerar um CSS enxuto, independente do bundle da aplicação.
 *
 * @type {import('tailwindcss').Config}
 */
export default {
    darkMode: 'class',

    content: ['./resources/views/site/**/*.blade.php', './resources/js/site/**/*.js'],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter Tight', ...defaultTheme.fontFamily.sans],
            },
        },
    },
};
