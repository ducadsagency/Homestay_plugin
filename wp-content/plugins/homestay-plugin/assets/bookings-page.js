(function () {
    'use strict';

    const formatDate = (date) => {
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${date.getFullYear()}-${month}-${day}`;
    };

    const startOfWeek = (date) => {
        const start = new Date(date.getFullYear(), date.getMonth(), date.getDate());
        start.setDate(start.getDate() - ((start.getDay() + 6) % 7));
        return start;
    };

    const endOfWeek = (date) => {
        const end = startOfWeek(date);
        end.setDate(end.getDate() + 6);
        return end;
    };

    const startOfQuarter = (date) => new Date(date.getFullYear(), Math.floor(date.getMonth() / 3) * 3, 1);

    const endOfQuarter = (date) => {
        const end = new Date(date.getFullYear(), Math.floor(date.getMonth() / 3) * 3 + 3, 0);
        return end;
    };

    const periodRange = (period) => {
        const today = new Date();
        const start = new Date(today.getFullYear(), today.getMonth(), today.getDate());
        const end = new Date(today.getFullYear(), today.getMonth(), today.getDate());

        switch (period) {
            case 'today':
                return [start, end];
            case 'yesterday':
                start.setDate(start.getDate() - 1);
                end.setDate(end.getDate() - 1);
                return [start, end];
            case 'this_week':
                return [startOfWeek(today), endOfWeek(today)];
            case 'last_week': {
                const lastWeek = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 7);
                return [startOfWeek(lastWeek), endOfWeek(lastWeek)];
            }
            case 'this_month':
                return [new Date(today.getFullYear(), today.getMonth(), 1), new Date(today.getFullYear(), today.getMonth() + 1, 0)];
            case 'last_month':
                return [new Date(today.getFullYear(), today.getMonth() - 1, 1), new Date(today.getFullYear(), today.getMonth(), 0)];
            case 'this_quarter':
                return [startOfQuarter(today), endOfQuarter(today)];
            case 'last_quarter': {
                const lastQuarter = new Date(today.getFullYear(), today.getMonth() - 3, 1);
                return [startOfQuarter(lastQuarter), endOfQuarter(lastQuarter)];
            }
            default:
                return [null, null];
        }
    };

    const boot = () => {
        const root = document.querySelector('.hotel-booking-admin');
        if (!root) {
            return;
        }

        const form = root.querySelector('.hotel-booking-filters');
        const controls = root.querySelector('[data-hb-period-controls]');
        const toggle = root.querySelector('[data-hb-period-toggle]');
        const popover = root.querySelector('[data-hb-period-popover]');
        const preset = root.querySelector('[name="createdPreset"]');
        const from = root.querySelector('[name="createdFrom"]');
        const to = root.querySelector('[name="createdTo"]');
        const range = root.querySelector('[data-hb-period-range]');

        if (form && controls && toggle && popover && preset && from && to && range) {
            const closePopover = () => {
                popover.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
            };
            const openPopover = () => {
                popover.hidden = false;
                toggle.setAttribute('aria-expanded', 'true');
                popover.querySelector('[data-hb-period]')?.focus();
            };
            const setPeriodFields = (period) => {
                const [start, end] = periodRange(period);
                preset.value = period;
                from.value = start ? formatDate(start) : '';
                to.value = end ? formatDate(end) : '';
            };

            controls.hidden = false;
            root.classList.add('hb-period-enhanced');
            toggle.addEventListener('click', () => {
                if (popover.hidden) {
                    openPopover();
                } else {
                    closePopover();
                }
            });
            root.querySelectorAll('[data-hb-period]').forEach((button) => {
                button.addEventListener('click', () => {
                    const period = button.dataset.hbPeriod;
                    if (period === 'custom') {
                        preset.value = period;
                        closePopover();
                        range.querySelector('input')?.focus();
                        return;
                    }
                    setPeriodFields(period);
                    closePopover();
                    form.requestSubmit();
                });
            });
            [from, to].forEach((field) => {
                field.addEventListener('input', () => {
                    preset.value = 'custom';
                });
            });
            document.addEventListener('click', (event) => {
                if (!popover.hidden && event.target instanceof Node && !controls.contains(event.target)) {
                    closePopover();
                }
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !popover.hidden) {
                    closePopover();
                    toggle.focus();
                }
            });
        }

        const isInteractiveTarget = (target) => target instanceof Element && target.closest('a, button, input, label, select, textarea, summary, [role="button"], [contenteditable="true"]');
        root.querySelectorAll('[data-hb-row-url]').forEach((row) => {
            const navigate = () => window.location.assign(row.dataset.hbRowUrl);
            row.addEventListener('click', (event) => {
                if (!isInteractiveTarget(event.target)) {
                    navigate();
                }
            });
            row.addEventListener('keydown', (event) => {
                if ((event.key === 'Enter' || event.key === ' ') && !isInteractiveTarget(event.target)) {
                    event.preventDefault();
                    navigate();
                }
            });
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot, { once: true });
    } else {
        boot();
    }
}());
