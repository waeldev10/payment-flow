<script>
    (function () {
        try {
            var stored = localStorage.getItem('theme');
            var theme = stored === 'light' || stored === 'dark'
                ? stored
                : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
            var dark = theme === 'dark';

            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';

            var themeColor = document.querySelector('meta[name="theme-color"]');
            if (themeColor) {
                themeColor.setAttribute('content', dark ? '#0A2B24' : '#0A382F');
            }
        } catch (error) {
            // If storage is unavailable, the default light theme still renders.
        }
    })();
</script>
