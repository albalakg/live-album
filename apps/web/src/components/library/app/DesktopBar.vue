<template>
    <header class="snap-nav">
        <div class="snap-nav-inner">
            <a :href="homeHref" class="snap-logo" aria-label="SnapShare">
                <span class="snap-mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none">
                        <circle cx="12" cy="12" r="7.2" stroke="#C9A36A" stroke-width="1.8"/>
                        <circle cx="12" cy="12" r="2.6" fill="#DC5B66"/>
                    </svg>
                </span>
                SnapShare
            </a>
            <nav class="snap-links" aria-label="ראשי">
                <a :href="marketing('/#events')">לכל אירוע</a>
                <a :href="marketing('/#how')">איך זה עובד</a>
                <a :href="marketing('/#capabilities')">יכולות</a>
                <a :href="marketing('/pricing')">מחירים</a>
                <a :href="marketing('/faq')">שאלות</a>
            </nav>
            <div class="snap-nav-end">
                <div class="snap-cta">
                    <template v-if="user">
                        <span class="snap-hello">שלום<template v-if="firstName">, {{ firstName }}</template></span>
                        <router-link class="snap-btn ghost" to="/profile">פרופיל</router-link>
                        <router-link class="snap-btn ghost" to="/logout">התנתק</router-link>
                        <router-link class="snap-btn primary" to="/event">לאירוע</router-link>
                    </template>
                    <template v-else>
                        <router-link class="snap-btn ghost" to="/login">התחברות</router-link>
                        <router-link class="snap-btn primary" to="/order">נסו בחינם</router-link>
                    </template>
                </div>
                <!-- Event smart-search trigger is teleported here on desktop (EventIndexView). -->
                <div id="event-topbar-search" class="snap-event-search-slot"></div>
            </div>
        </div>
    </header>
</template>

<script lang="ts">
import { marketingHref } from '@/helpers/marketingUrl';
import { defineComponent } from 'vue';
import { IUserInfo } from '@/helpers/interfaces'

export default defineComponent({
    name: 'DesktopBar',

    data() {
        return {}
    },

    created() {
        this.createLinks();
    },
    
    watch: {
        user() {
            this.createLinks();
        },
        hasActiveEvent() {
            this.createLinks();
        }
    },

    computed: {
        user(): IUserInfo | null {
            return this.$store.getters['user/getUser'];
        },
        
        hasActiveEvent(): boolean {
            return this.$store.getters['event/hasActiveEvent'];
        },

        firstName(): string {
            return this.user?.first_name ? String(this.user.first_name) : '';
        },

        homeHref(): string {
            return marketingHref('/');
        },
    },

    methods: {
        createLinks() {
            return undefined;
        },

        marketing(path: string) {
            return marketingHref(path);
        },
    },
});

</script>

<style lang="scss" scoped>
.snap-nav {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 100;
    height: 72px;
    display: flex;
    align-items: center;
    background: rgba(243, 238, 230, 0.92);
    backdrop-filter: blur(18px);
    border-bottom: 1px solid rgba(22, 19, 16, 0.08);
}
.snap-nav-inner {
    width: min(1160px, calc(100% - 40px));
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: nowrap;
}
.snap-logo {
    display: flex;
    align-items: center;
    gap: 10px;
    font-family: Outfit, Heebo, sans-serif;
    font-weight: 800;
    font-size: 1.35rem;
    letter-spacing: -0.04em;
    color: #161310;
    text-decoration: none;
    flex: none;
}
.snap-mark {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    background: #12100e;
    display: grid;
    place-items: center;
}
.snap-mark svg { width: 20px; height: 20px; }
.snap-links {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-wrap: nowrap;
}
.snap-links a {
    text-decoration: none;
    font-weight: 600;
    font-size: 0.95rem;
    padding: 8px 12px;
    border-radius: 999px;
    color: #5e564e;
    white-space: nowrap;
}
.snap-links a:hover { color: #161310; background: rgba(22, 19, 16, 0.05); }
.snap-cta { display: flex; align-items: center; gap: 10px; flex: none; }
.snap-hello {
    font-weight: 700;
    font-size: 0.92rem;
    color: #5e564e;
    white-space: nowrap;
    @media only screen and (max-width: 1180px) {
        display: none;
    }
}
.snap-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-decoration: none;
    font-weight: 800;
    font-size: 1.05rem;
    letter-spacing: -0.01em;
    border-radius: 999px;
    padding: 14px 28px;
    white-space: nowrap;
    transition: transform 0.2s ease, box-shadow 0.2s ease, border-color 0.2s ease;
}
.snap-btn.ghost {
    border: 1.5px solid var(--line, rgba(22, 19, 16, 0.11));
    background: transparent;
    color: var(--ink, #161310);
}
.snap-btn.ghost:hover {
    border-color: var(--ink, #161310);
}
.snap-btn.primary {
    border: 0;
    color: #fff;
    background: linear-gradient(
        135deg,
        var(--accent-2, #dc5b66),
        var(--accent, #c9a36a)
    );
    box-shadow: 0 10px 28px var(--glow, rgba(201, 163, 106, 0.45));
}
.snap-btn.primary:hover {
    transform: translateY(-2px);
}
/* The end group is invisible to layout unless the event search sits in the top bar. */
.snap-nav-end { display: contents; }
.snap-event-search-slot { display: none; }

/* Event pages, desktop (≥ 901px, the event shell's desktop breakpoint): the smart-search trigger
   lives in the top bar's left (inline-end) corner, anchored to the bar's edge. The logo and the
   marketing links keep their usual (centred 1160px) positions; only the account buttons step
   inwards when the search would otherwise overlap them (narrow desktops / laptops). */
@media (min-width: 901px) {
    .snap-event-search-slot:not(:empty) {
        display: flex;
        align-items: center;
        position: absolute;
        inset-inline-end: 28px;
        top: 50%;
        transform: translateY(-50%);
    }
    /* The search needs 380px from the bar's left edge (28px inset + up to 340px trigger + 12px gap).
       The account buttons sit at the left edge of the centred 1160px row, i.e.
       (100vw - min(1160px, 100vw - 40px)) / 2 from the edge. Push them inwards by the shortfall. */
    .snap-nav:has(.snap-event-search-slot:not(:empty)) .snap-cta {
        margin-inline-end: max(0px, calc(380px - (100vw - min(1160px, 100vw - 40px)) / 2));
    }
}

/* Laptops (901–1599px): once the account buttons step inwards there is no room left for the
   marketing links, so they are hidden on event pages only (the side menu is the event navigation). */
@media (min-width: 901px) and (max-width: 1599px) {
    .snap-nav:has(.snap-event-search-slot:not(:empty)) .snap-links { display: none; }
}
</style>
