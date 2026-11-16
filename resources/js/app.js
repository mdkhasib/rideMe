import Alpine from 'alpinejs';

window.Alpine = Alpine;

/** Count a number up from zero when it scrolls into view. */
Alpine.data('counter', (target) => ({
    value: 0,
    init() {
        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) {
                return;
            }
            observer.disconnect();
            const started = performance.now();
            const tick = (now) => {
                const progress = Math.min(1, (now - started) / 1200);
                this.value = Math.round(target * (1 - Math.pow(1 - progress, 3)));
                if (progress < 1) {
                    requestAnimationFrame(tick);
                }
            };
            requestAnimationFrame(tick);
        });
        observer.observe(this.$el);
    },
}));

/** Fare range for a distance, from the limits the admin has set. Amounts arrive in paisa per km. */
Alpine.data('fareEstimator', (rules) => ({
    rules,
    key: rules[0]?.key ?? null,
    km: 8,
    get rule() {
        return this.rules.find((rule) => rule.key === this.key) ?? null;
    },
    taka(perKm) {
        return Math.round((perKm * this.km) / 100).toLocaleString('en-BD');
    },
}));

/** Pick seats on a bus seat map. */
Alpine.data('seatPicker', (taken, max = 6) => ({
    taken,
    picked: [],
    toggle(label) {
        if (this.taken.includes(label)) {
            return;
        }
        if (this.picked.includes(label)) {
            this.picked = this.picked.filter((seat) => seat !== label);
        } else if (this.picked.length < max) {
            this.picked.push(label);
        }
    },
}));

/** Build a route as an ordered list of stops. */
Alpine.data('stopBuilder', (initial) => ({
    stops: initial.length ? initial : [{ pickup_point_id: '', offset_minutes: 0 }, { pickup_point_id: '', offset_minutes: 30 }],
    add() {
        const last = this.stops[this.stops.length - 1];
        this.stops.push({ pickup_point_id: '', offset_minutes: Number(last?.offset_minutes ?? 0) + 15 });
    },
    remove(index) {
        if (this.stops.length > 2) {
            this.stops.splice(index, 1);
        }
    },
}));

/** Fill hidden lat/lng fields from the browser's location, then submit the form anyway if it is refused. */
window.submitWithLocation = (form) => {
    const submit = () => form.submit();
    if (!navigator.geolocation) {
        return submit();
    }
    navigator.geolocation.getCurrentPosition(
        (position) => {
            form.querySelector('[name=lat]').value = position.coords.latitude.toFixed(7);
            form.querySelector('[name=lng]').value = position.coords.longitude.toFixed(7);
            submit();
        },
        submit,
        { timeout: 4000 },
    );
};

/** Fade sections in as they enter the screen. */
document.addEventListener('DOMContentLoaded', () => {
    const observer = new IntersectionObserver(
        (entries) => entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                observer.unobserve(entry.target);
            }
        }),
        { threshold: 0.12 },
    );
    document.querySelectorAll('.reveal').forEach((element) => observer.observe(element));
});

Alpine.start();
