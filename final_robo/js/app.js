document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.card').forEach((card, i) => {
        card.style.animationDelay = (i * 70) + 'ms';
    });

    // Theme toggle: supports one or multiple buttons on the same page.
    const root = document.documentElement;
    const themeButtons = document.querySelectorAll('[data-theme-toggle]');

    function updateThemeButtons() {
        const dark = root.classList.contains('dark-mode');
        themeButtons.forEach(button => {
            const icon = button.querySelector('.theme-icon');
            const label = button.querySelector('.theme-label');
            if (icon) icon.textContent = dark ? '☀' : '☾';
            if (label) label.textContent = dark ? 'Light' : 'Dark';
            button.setAttribute('aria-label', dark ? 'Switch to light mode' : 'Switch to dark mode');
            button.title = dark ? 'Switch to Light Mode' : 'Switch to Dark Mode';
        });
    }

    updateThemeButtons();
    themeButtons.forEach(button => {
        button.addEventListener('click', () => {
            root.classList.toggle('dark-mode');
            try {
                localStorage.setItem(
                    'roboshack-theme',
                    root.classList.contains('dark-mode') ? 'dark' : 'light'
                );
            } catch (e) {}
            updateThemeButtons();
        });
    });

    // Safe logout confirmation. The actual logout is handled by logout.php.
    document.querySelectorAll('[data-logout]').forEach(link => {
        link.addEventListener('click', event => {
            if (!window.confirm('Are you sure you want to logout?')) {
                event.preventDefault();
            }
        });
    });
});
