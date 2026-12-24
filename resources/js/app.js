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

const ARABIC_MONTHS = [
    'يناير',
    'فبراير',
    'مارس',
    'أبريل',
    'مايو',
    'يونيو',
    'يوليو',
    'أغسطس',
    'سبتمبر',
    'أكتوبر',
    'نوفمبر',
    'ديسمبر',
];

const ARABIC_WEEKDAYS = ['أحد', 'اثنين', 'ثلاثاء', 'أربعاء', 'خميس', 'جمعة', 'سبت'];

function parseIsoDate(value) {
    const normalized = String(value ?? '').trim();
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(normalized);

    if (!match) {
        return null;
    }

    const year = Number(match[1]);
    const month = Number(match[2]) - 1;
    const day = Number(match[3]);
    const date = new Date(year, month, day);

    if (date.getFullYear() !== year || date.getMonth() !== month || date.getDate() !== day) {
        return null;
    }

    return date;
}

function toIsoDate(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

function todayIsoDate() {
    return toIsoDate(new Date());
}

function normalizeIsoDate(value) {
    const date = parseIsoDate(value);

    return date ? toIsoDate(date) : '';
}

function daysInMonth(year, month) {
    return new Date(year, month + 1, 0).getDate();
}

window.datePicker = (config = {}) => ({
    value: config.value ?? '',
    placeholder: typeof config.placeholder === 'string' ? config.placeholder : 'اختر التاريخ',
    open: false,
    viewYear: new Date().getFullYear(),
    viewMonth: new Date().getMonth(),
    activeDate: '',

    init() {
        const initial = parseIsoDate(this.value);
        const base = initial ?? this.clampedToday();

        this.viewYear = base.getFullYear();
        this.viewMonth = base.getMonth();
        this.activeDate = toIsoDate(base);

        this.$watch('value', (value) => {
            const parsed = parseIsoDate(value);

            if (parsed && this.open) {
                this.viewYear = parsed.getFullYear();
                this.viewMonth = parsed.getMonth();
                this.activeDate = toIsoDate(parsed);
            }
        });
    },

    get effectiveMinDate() {
        return normalizeIsoDate(this.$el?.dataset?.minDate);
    },

    get effectiveMaxDate() {
        return normalizeIsoDate(this.$el?.dataset?.maxDate);
    },

    get displayValue() {
        const date = parseIsoDate(this.value);

        return date ? `${date.getDate()} ${ARABIC_MONTHS[date.getMonth()]} ${date.getFullYear()}` : '';
    },

    get monthLabel() {
        return `${ARABIC_MONTHS[this.viewMonth]} ${this.viewYear}`;
    },

    get weekDays() {
        return ARABIC_WEEKDAYS;
    },

    get days() {
        const today = todayIsoDate();
        const selected = normalizeIsoDate(this.value);
        const firstDay = new Date(this.viewYear, this.viewMonth, 1);
        const gridStart = new Date(this.viewYear, this.viewMonth, 1 - firstDay.getDay());

        return Array.from({ length: 42 }, (_, index) => {
            const date = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + index);
            const iso = toIsoDate(date);

            return {
                iso,
                day: date.getDate(),
                isCurrentMonth: date.getMonth() === this.viewMonth,
                isToday: iso === today,
                isSelected: iso === selected,
                isActive: iso === this.activeDate,
                disabled: this.isDisabled(iso),
                label: `${date.getDate()} ${ARABIC_MONTHS[date.getMonth()]} ${date.getFullYear()}`,
            };
        });
    },

    get todayDisabled() {
        return this.isDisabled(todayIsoDate());
    },

    get canGoPrevious() {
        const min = this.effectiveMinDate;

        if (!min) {
            return true;
        }

        return toIsoDate(new Date(this.viewYear, this.viewMonth, 0)) >= min;
    },

    get canGoNext() {
        const max = this.effectiveMaxDate;

        if (!max) {
            return true;
        }

        return toIsoDate(new Date(this.viewYear, this.viewMonth + 1, 1)) <= max;
    },

    isDisabled(iso) {
        const value = normalizeIsoDate(iso);

        if (!value) {
            return true;
        }

        const min = this.effectiveMinDate;
        const max = this.effectiveMaxDate;

        return (min !== '' && value < min) || (max !== '' && value > max);
    },

    clampIso(iso) {
        let next = normalizeIsoDate(iso) || todayIsoDate();
        const min = this.effectiveMinDate;
        const max = this.effectiveMaxDate;

        if (min !== '' && next < min) {
            next = min;
        }

        if (max !== '' && next > max) {
            next = max;
        }

        return next;
    },

    clampedToday() {
        const clamped = this.clampIso(todayIsoDate());

        return parseIsoDate(clamped) ?? new Date();
    },

    openMenu() {
        if (this.open) {
            return;
        }

        let base = parseIsoDate(this.value);

        if (!base) {
            base = this.clampedToday();
        }

        this.viewYear = base.getFullYear();
        this.viewMonth = base.getMonth();

        let active = normalizeIsoDate(this.value) || toIsoDate(base);

        if (this.isDisabled(active)) {
            active = toIsoDate(base);
        }

        this.activeDate = active;
        this.open = true;

        this.$nextTick(() => {
            if (this.isDisabled(this.activeDate)) {
                const firstEnabled = this.days.find((day) => !day.disabled);

                if (firstEnabled) {
                    this.activeDate = firstEnabled.iso;
                }
            }

            this.focusActive();
        });
    },

    toggle() {
        if (this.open) {
            this.close();
        } else {
            this.openMenu();
        }
    },

    close(refocus = false) {
        this.open = false;

        if (refocus) {
            this.$nextTick(() => this.$refs.trigger?.focus());
        }
    },

    select(day) {
        if (day.disabled) {
            return;
        }

        this.value = day.iso;
        this.activeDate = day.iso;
        this.close(true);
    },

    clear() {
        this.value = '';
        this.close(true);
    },

    selectToday() {
        const iso = todayIsoDate();

        if (this.isDisabled(iso)) {
            return;
        }

        const date = parseIsoDate(iso);

        this.value = iso;
        this.activeDate = iso;

        if (date) {
            this.viewYear = date.getFullYear();
            this.viewMonth = date.getMonth();
        }

        this.close(true);
    },

    shiftMonth(delta) {
        if ((delta < 0 && !this.canGoPrevious) || (delta > 0 && !this.canGoNext)) {
            return;
        }

        const base = parseIsoDate(this.activeDate) ?? this.clampedToday();
        const firstOfTargetMonth = new Date(base.getFullYear(), base.getMonth() + delta, 1);
        const targetYear = firstOfTargetMonth.getFullYear();
        const targetMonth = firstOfTargetMonth.getMonth();
        const targetDay = Math.min(base.getDate(), daysInMonth(targetYear, targetMonth));
        const nextDate = parseIsoDate(this.clampIso(toIsoDate(new Date(targetYear, targetMonth, targetDay)))) ?? firstOfTargetMonth;

        this.viewYear = nextDate.getFullYear();
        this.viewMonth = nextDate.getMonth();
        this.activeDate = toIsoDate(nextDate);
        this.$nextTick(() => this.focusActive());
    },

    moveByDays(days) {
        const base = parseIsoDate(this.activeDate) ?? this.clampedToday();
        const target = new Date(base.getFullYear(), base.getMonth(), base.getDate() + days);
        const nextDate = parseIsoDate(this.clampIso(toIsoDate(target)));

        if (!nextDate) {
            return;
        }

        this.viewYear = nextDate.getFullYear();
        this.viewMonth = nextDate.getMonth();
        this.activeDate = toIsoDate(nextDate);
        this.$nextTick(() => this.focusActive());
    },

    moveToWeekBoundary(edge) {
        const base = parseIsoDate(this.activeDate) ?? this.clampedToday();
        const offset = edge === 'start' ? -base.getDay() : 6 - base.getDay();

        this.moveByDays(offset);
    },

    onGridKeydown(event) {
        const keys = ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End', 'PageUp', 'PageDown'];

        if (!keys.includes(event.key)) {
            return;
        }

        event.preventDefault();

        if (event.key === 'ArrowLeft') {
            this.moveByDays(1);
        } else if (event.key === 'ArrowRight') {
            this.moveByDays(-1);
        } else if (event.key === 'ArrowUp') {
            this.moveByDays(-7);
        } else if (event.key === 'ArrowDown') {
            this.moveByDays(7);
        } else if (event.key === 'Home') {
            this.moveToWeekBoundary('start');
        } else if (event.key === 'End') {
            this.moveToWeekBoundary('end');
        } else if (event.key === 'PageUp') {
            this.shiftMonth(-1);
        } else if (event.key === 'PageDown') {
            this.shiftMonth(1);
        }
    },

    focusActive() {
        const button = this.$refs.grid?.querySelector(`[data-date="${this.activeDate}"]`);

        if (button && !button.disabled) {
            button.focus();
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
