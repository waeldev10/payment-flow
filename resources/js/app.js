const THEME_KEY = 'theme';
const root = document.documentElement;

function prefersDark() {
    try {
        return window.matchMedia('(prefers-color-scheme: dark)').matches;
    } catch (error) {
        return false;
    }
}

function savedTheme() {
    try {
        const value = localStorage.getItem(THEME_KEY);

        if (value === 'light' || value === 'dark') {
            return value;
        }
    } catch (error) {
        // Storage can be unavailable in private browsing; fall back below.
    }

    return null;
}

function storedTheme() {
    return savedTheme() ?? (prefersDark() ? 'dark' : 'light');
}

function applyTheme(theme = storedTheme()) {
    const resolved = theme === 'dark' ? 'dark' : 'light';
    const dark = resolved === 'dark';

    root.classList.toggle('dark', dark);
    root.style.colorScheme = resolved;

    const themeColor = document.querySelector('meta[name="theme-color"]');

    if (themeColor) {
        themeColor.setAttribute('content', dark ? '#0A2B24' : '#0A382F');
    }

    return resolved;
}

function reducedMotion() {
    try {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch (error) {
        return false;
    }
}

function revealTheme(theme, origin) {
    if (!origin || typeof document.startViewTransition !== 'function' || reducedMotion()) {
        return applyTheme(theme);
    }

    const transition = document.startViewTransition(() => {
        applyTheme(theme);
    });

    transition.ready
        .then(() => {
            const rect = origin.getBoundingClientRect();
            const x = rect.left + rect.width / 2;
            const y = rect.top + rect.height / 2;
            const radius = Math.hypot(
                Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y),
            );

            root.animate(
                {
                    clipPath: [
                        `circle(0px at ${x}px ${y}px)`,
                        `circle(${radius}px at ${x}px ${y}px)`,
                    ],
                },
                {
                    duration: 520,
                    easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                    pseudoElement: '::view-transition-new(root)',
                },
            );
        })
        .catch(() => {
            // If the transition is skipped, the theme has already been applied.
        });

    return theme;
}

window.dashboardSearch = (destinations = []) => ({
    destinations,
    query: '',
    open: false,
    activeIndex: -1,
    searchOpen: false,

    normalize(value) {
        return String(value ?? '')
            .toLowerCase()
            .replace(/[\u064B-\u065F\u0670\u0640]/g, '')
            .replace(/[أإآٱ]/g, 'ا')
            .replace(/ى/g, 'ي')
            .replace(/ة/g, 'ه')
            .replace(/\s+/g, ' ')
            .trim();
    },

    get filteredDestinations() {
        const query = this.normalize(this.query);

        if (!query) {
            return [];
        }

        const terms = query.split(' ');

        return this.destinations.filter((destination) => {
            const searchable = this.normalize(`${destination.label} ${destination.group}`);

            return terms.every((term) => searchable.includes(term));
        });
    },

    onQueryChange(value) {
        this.query = value;
        this.open = this.normalize(value) !== '';
        this.activeIndex = this.open && this.filteredDestinations.length > 0 ? 0 : -1;
    },

    openSearch() {
        if (this.normalize(this.query) === '') {
            return;
        }

        const count = this.filteredDestinations.length;
        this.open = true;

        if (this.activeIndex < 0 || this.activeIndex >= count) {
            this.activeIndex = count > 0 ? 0 : -1;
        }
    },

    closeSearch() {
        this.open = false;
        this.activeIndex = -1;
    },

    clearSearch() {
        this.query = '';
        this.open = false;
        this.activeIndex = -1;

        this.$nextTick(() => {
            if (this.searchOpen) {
                this.$refs.mobileSearch?.focus();
            } else {
                this.$refs.desktopSearch?.focus();
            }
        });
    },

    move(delta) {
        const count = this.filteredDestinations.length;

        if (count === 0) {
            return;
        }

        this.open = true;

        if (this.activeIndex < 0) {
            this.activeIndex = delta > 0 ? 0 : count - 1;

            return;
        }

        this.activeIndex = (this.activeIndex + delta + count) % count;
    },

    selectActive() {
        if (!this.open) {
            return;
        }

        const destination = this.filteredDestinations[this.activeIndex];

        if (destination) {
            this.goTo(destination);
        }
    },

    goTo(destination) {
        if (!destination?.url) {
            return;
        }

        this.open = false;
        this.query = '';
        this.activeIndex = -1;
        this.searchOpen = false;

        if (window.Alpine && typeof window.Alpine.navigate === 'function') {
            window.Alpine.navigate(destination.url);
        } else {
            window.location.href = destination.url;
        }
    },
});

window.dashboardDateTime = (initialDate, initialTime, timezone) => ({
    open: false,
    date: initialDate,
    time: initialTime,
    timer: null,

    start() {
        this.update();
        this.timer = window.setInterval(() => this.update(), 30_000);
    },

    update() {
        const now = new Date();

        this.date = new Intl.DateTimeFormat('ar', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            timeZone: timezone,
        }).format(now);
        this.time = new Intl.DateTimeFormat('ar', {
            hour: 'numeric',
            minute: '2-digit',
            hourCycle: 'h12',
            timeZone: timezone,
        }).format(now);
    },

    destroy() {
        if (this.timer !== null) {
            window.clearInterval(this.timer);
        }
    },
});

window.__currentTheme = storedTheme;
window.__applyTheme = applyTheme;

window.__setTheme = (theme, origin = null) => {
    if (theme !== 'light' && theme !== 'dark') {
        return storedTheme();
    }

    try {
        localStorage.setItem(THEME_KEY, theme);
    } catch (error) {
        // Storage can be unavailable in private browsing; the in-memory theme still applies.
    }

    return revealTheme(theme, origin);
};

applyTheme();

window.addEventListener('storage', (event) => {
    if (event.key === THEME_KEY) {
        applyTheme();
    }
});

try {
    window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
        if (!savedTheme()) {
            applyTheme();
        }
    });
} catch (error) {
    // Older browsers without addEventListener on MediaQueryList keep the initial theme.
}

document.addEventListener('livewire:navigated', () => {
    applyTheme();
});

// Keep the server-rendered theme class in sync if another script toggles it.
try {
    const observer = new MutationObserver(() => {
        if (root.classList.contains('dark') !== (storedTheme() === 'dark')) {
            applyTheme();
        }
    });

    observer.observe(root, {
        attributes: true,
        attributeFilter: ['class'],
    });
} catch (error) {
    // MutationObserver is widely supported; ignore environments without it.
}
