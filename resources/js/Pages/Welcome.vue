<script setup>
import { Head } from '@inertiajs/vue3';
import { ref, onMounted, onBeforeUnmount } from 'vue';
import ScienceBackground from '@/Components/ScienceBackground.vue';
import { csfTheme, saveCsfTheme } from '@/csfTheme';

defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
    laravelVersion: String,
    phpVersion: String,
});

// Light / dark, the same choice as on the survey pages.
const theme = ref(csfTheme());
function toggleTheme() {
    theme.value = theme.value === 'dark' ? 'light' : 'dark';
    saveCsfTheme(theme.value);
}

// Nav gains a solid backdrop once the hero scrolls away.
const scrolled = ref(false);
function onScroll() {
    scrolled.value = window.scrollY > 24;
}

onMounted(() => window.addEventListener('scroll', onScroll, { passive: true }));
onBeforeUnmount(() => window.removeEventListener('scroll', onScroll));
</script>

<template>
    <Head title="DOST Customer Relation Management System" />

    <div class="landing" :class="{ light: theme === 'light' }">
        <!-- Shared 3D scene (canvas + fallback + veil) -->
        <ScienceBackground :key="theme" :light="theme === 'light'" />

        <!-- Navbar -->
        <nav class="nav" :class="{ 'is-scrolled': scrolled }">
            <a href="/" class="nav-brand">
                <img src="/images/dost-logo.png" alt="DOST Logo" class="nav-logo" />
                <span class="nav-title">Department of Science and Technology</span>
            </a>
            <div class="nav-actions">
                <button
                    type="button"
                    class="theme-toggle"
                    :aria-label="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                    :title="theme === 'dark' ? 'Light mode' : 'Dark mode'"
                    @click="toggleTheme"
                >
                    <i :class="theme === 'dark' ? 'ri-sun-line' : 'ri-moon-line'"></i>
                </button>
                <a href="/services/csf/regions" class="btn btn-ghost">Get Started</a>
            </div>
        </nav>

        <!-- Hero -->
        <header class="hero">
            <div class="hero-inner">
                <span class="hero-kicker">Region IX · Zamboanga Peninsula</span>
                <h1 class="hero-title">
                    <span class="line">Customer Relation</span>
                    <span class="line gradient">Management System</span>
                </h1>
                <p class="hero-sub">
                    Transforming citizen feedback into science-driven insight and a unified
                    platform for measuring service satisfaction across every DOST unit and services.
                </p>
                <div class="hero-actions">
                    <a href="/services/csf/regions" class="btn btn-primary">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                        Start Your Survey
                    </a>
                    <a href="/citizens-charter" class="btn btn-outline">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.5C10.5 5 8 4.5 4 4.5v13c4 0 6.5.5 8 2 1.5-1.5 4-2 8-2v-13c-4 0-6.5.5-8 2zm0 0v13" />
                        </svg>
                        Citizen's Charter
                    </a>
                    <a href="#about" class="btn btn-outline">Learn more</a>
                </div>
            </div>

            <a href="#about" class="scroll-cue" aria-label="Scroll to content">
                <span class="mouse"><span class="wheel"></span></span>
            </a>
        </header>

        <!-- Capabilities -->
        <section id="about" class="section">
            <div class="section-head">
                <span class="section-kicker">What it does</span>
                <h2>Built for evidence-based public service</h2>
                <p>
                    Every scanned survey flows into live dashboards, giving each office a
                    faithful picture of how citizens experience its services.
                </p>
            </div>

            <div class="cards">
                <article class="card">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 15l4-4 3 3 5-6" />
                        </svg>
                    </div>
                    <h3>Live analytics</h3>
                    <p>Customer Satisfaction Index and Net Promoter Score computed per month, quarter and year.</p>
                </article>
                <article class="card">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="3.5" y="3.5" width="6.5" height="6.5" rx="1.2" />
                            <rect x="14" y="3.5" width="6.5" height="6.5" rx="1.2" />
                            <rect x="3.5" y="14" width="6.5" height="6.5" rx="1.2" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M14 14h2.5v2.5M20.5 14v2.5M14 20.5h2.5M20.5 20.5h-.01" />
                        </svg>
                    </div>
                    <h3>QR-based collection</h3>
                    <p>Each unit generates a unique QR that opens the right survey — no manual routing.</p>
                </article>
                <article class="card">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7l8-4zM8.8 12.2l2.2 2.2 4.2-4.4" />
                        </svg>
                    </div>
                    <h3>Privacy first</h3>
                    <p>Feedback is collected solely for documentation and never published to any public platform.</p>
                </article>
            </div>

            <div class="section-cta">
                <div>
                    <h3>Received a service from DOST?</h3>
                    <p>Tell us how it went. Your feedback helps us improve.</p>
                </div>
                <a href="/services/csf/regions" class="btn btn-primary">Begin a survey</a>
            </div>
        </section>

        <footer class="footer">
            <img src="/images/dost-logo.png" alt="DOST Logo" class="footer-logo" />
            <p>Department of Science and Technology — Customer Relation Management System</p>
            <span class="footer-note">For authorized use in citizen satisfaction measurement.</span>
        </footer>
    </div>
</template>

<style scoped>
.landing {
    position: relative;
    min-height: 100vh;
    color: #e7ecff;
    background: radial-gradient(120% 120% at 50% 0%, #0d1533 0%, #070b1e 55%, #05060f 100%);
    overflow-x: hidden;
    font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
}

/* Navbar */
.nav {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 20;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 28px;
    transition: background 0.4s ease, backdrop-filter 0.4s ease, padding 0.4s ease;
}
.nav.is-scrolled {
    background: rgba(7, 11, 30, 0.72);
    backdrop-filter: blur(14px);
    padding: 10px 28px;
    box-shadow: 0 8px 30px rgba(0, 0, 0, 0.35);
}
.nav-brand {
    display: flex;
    align-items: center;
    gap: 12px;
    text-decoration: none;
    color: #fff;
}
.nav-logo {
    height: 42px;
    width: 42px;
    object-fit: contain;
}
.nav-title {
    font-weight: 700;
    font-size: 1.05rem;
    letter-spacing: 0.2px;
}

.nav-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}
.theme-toggle {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border: 1px solid rgba(231, 236, 255, 0.3);
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.05);
    color: #fde68a;
    font-size: 1.15rem;
    transition: background 0.25s ease;
}
.theme-toggle:hover { background: rgba(255, 255, 255, 0.12); }
.theme-toggle:focus-visible { outline: 3px solid #38bdf8; outline-offset: 2px; }

/* Buttons */
.btn {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    border-radius: 999px;
    font-weight: 600;
    font-size: 0.98rem;
    padding: 13px 26px;
    text-decoration: none;
    cursor: pointer;
    border: 1px solid transparent;
    transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease, border-color 0.25s ease;
    white-space: nowrap;
}
.btn:hover { transform: translateY(-2px); }
.btn-primary {
    color: #06122b;
    background: linear-gradient(135deg, #67e8f9 0%, #38bdf8 45%, #818cf8 100%);
    box-shadow: 0 10px 30px rgba(56, 189, 248, 0.35);
}
.btn-primary:hover { box-shadow: 0 16px 44px rgba(56, 189, 248, 0.5); }
.btn-outline {
    color: #e7ecff;
    border-color: rgba(231, 236, 255, 0.35);
    background: rgba(255, 255, 255, 0.04);
}
.btn-outline:hover { border-color: rgba(231, 236, 255, 0.7); background: rgba(255, 255, 255, 0.09); }
.btn-ghost {
    color: #e7ecff;
    border-color: rgba(231, 236, 255, 0.3);
    padding: 10px 22px;
    background: rgba(255, 255, 255, 0.05);
}
.btn-ghost:hover { background: rgba(255, 255, 255, 0.12); }

/* Hero */
.hero {
    position: relative;
    z-index: 10;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 120px 24px 80px;
}
.hero-inner {
    max-width: 860px;
    animation: rise 1s cubic-bezier(0.22, 1, 0.36, 1) both;
}
.hero-kicker {
    display: inline-block;
    text-transform: uppercase;
    letter-spacing: 3px;
    font-size: 0.78rem;
    font-weight: 700;
    color: #7dd3fc;
    padding: 7px 16px;
    border: 1px solid rgba(125, 211, 252, 0.35);
    border-radius: 999px;
    background: rgba(125, 211, 252, 0.08);
    margin-bottom: 26px;
}
.hero-title {
    font-size: clamp(2.6rem, 7vw, 5.2rem);
    line-height: 1.02;
    font-weight: 800;
    letter-spacing: -1.5px;
    margin: 0 0 22px;
    text-shadow: 0 2px 30px rgba(5, 8, 20, 0.75);
}
.hero-title .line { display: block; }
.hero-title .gradient {
    background: linear-gradient(120deg, #67e8f9 0%, #38bdf8 40%, #818cf8 80%);
    -webkit-background-clip: text;
    background-clip: text;
    -webkit-text-fill-color: transparent;
    /* the shadow would show through the clear letters */
    text-shadow: none;
    /* room for the tails of "g" and "y", which the background is cut to */
    padding-bottom: 0.16em;
    margin-bottom: -0.16em;
}
.hero-sub {
    font-size: clamp(1.02rem, 2.2vw, 1.28rem);
    line-height: 1.6;
    color: #c6d0ee;
    max-width: 620px;
    margin: 0 auto 38px;
    text-shadow: 0 2px 24px rgba(5, 8, 20, 0.9);
}
.hero-actions {
    display: flex;
    gap: 16px;
    justify-content: center;
    flex-wrap: wrap;
    margin-bottom: 0;
}

/* Scroll cue */
.scroll-cue {
    position: absolute;
    bottom: 30px;
    left: 50%;
    transform: translateX(-50%);
}
.mouse {
    display: block;
    width: 26px;
    height: 42px;
    border: 2px solid rgba(231, 236, 255, 0.5);
    border-radius: 14px;
    position: relative;
}
.wheel {
    position: absolute;
    top: 8px;
    left: 50%;
    width: 4px;
    height: 8px;
    margin-left: -2px;
    border-radius: 2px;
    background: #7dd3fc;
    animation: wheel 1.6s infinite;
}

/* Section */
.section {
    position: relative;
    z-index: 10;
    /* full width, so its background has no edges; the content stays within 1120px */
    padding: 100px max(24px, calc(50% - 560px));
    background: linear-gradient(180deg, transparent, rgba(7, 11, 30, 0.6) 12%, rgba(7, 11, 30, 0.85));
}
.section-head { text-align: center; max-width: 640px; margin: 0 auto 56px; }
.section-kicker {
    text-transform: uppercase;
    letter-spacing: 3px;
    font-size: 0.78rem;
    font-weight: 700;
    color: #7dd3fc;
}
.section-head h2 {
    font-size: clamp(1.8rem, 4vw, 2.7rem);
    font-weight: 800;
    letter-spacing: -0.5px;
    margin: 14px 0 16px;
}
.section-head p { color: #b7c2e8; line-height: 1.6; font-size: 1.05rem; }

.cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    gap: 22px;
}
.card {
    position: relative;
    overflow: hidden;
    padding: 32px 28px;
    /* Bootstrap's .card has a dark text colour of its own */
    color: inherit;
    border-radius: 20px;
    background: rgba(148, 178, 255, 0.07);
    border: 1px solid rgba(148, 178, 255, 0.18);
    backdrop-filter: blur(10px);
    transition: transform 0.3s ease, border-color 0.3s ease, background 0.3s ease;
}
.card:hover {
    transform: translateY(-8px);
    border-color: rgba(125, 211, 252, 0.5);
    background: rgba(56, 189, 248, 0.07);
}
/* a line of colour along the top on hover */
.card::before {
    content: '';
    position: absolute;
    inset: 0 0 auto;
    height: 3px;
    background: linear-gradient(90deg, #67e8f9, #38bdf8, #818cf8);
    transform: scaleX(0);
    transform-origin: left;
    transition: transform 0.35s ease;
}
.card:hover::before { transform: scaleX(1); }
.card-icon {
    width: 52px;
    height: 52px;
    border-radius: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 20px;
    color: #06122b;
    background: linear-gradient(135deg, #67e8f9, #818cf8);
}
.card-icon svg { width: 26px; height: 26px; }
.card h3 { font-size: 1.25rem; font-weight: 700; margin: 0 0 10px; }
.card p { color: #b7c2e8; line-height: 1.55; margin: 0; font-size: 0.98rem; }

.section-cta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    margin-top: 28px;
    padding: 28px 32px;
    border: 1px solid rgba(125, 211, 252, 0.28);
    border-radius: 20px;
    background: linear-gradient(120deg, rgba(56, 189, 248, 0.14), rgba(129, 140, 248, 0.14));
}
.section-cta h3 { margin: 0 0 6px; font-size: 1.3rem; font-weight: 700; }
.section-cta p { margin: 0; color: #c6d0ee; }

/* Footer */
.footer {
    position: relative;
    z-index: 10;
    text-align: center;
    padding: 48px 24px 60px;
    background: rgba(5, 6, 15, 0.9);
    border-top: 1px solid rgba(255, 255, 255, 0.07);
}
.footer-logo { height: 48px; width: 48px; object-fit: contain; margin-bottom: 14px; }
.footer p { margin: 0 0 6px; font-weight: 600; color: #d7deff; }
.footer-note { font-size: 0.85rem; color: #7d88b0; }

/* Light theme: the ground and colours of the survey pages' light theme */
.landing.light {
    color: #10214a;
    background:
        radial-gradient(60% 50% at 15% 10%, rgba(56, 189, 248, 0.2), transparent 70%),
        radial-gradient(50% 45% at 88% 20%, rgba(99, 102, 241, 0.16), transparent 70%),
        linear-gradient(180deg, #f8fbff 0%, #eef4fc 100%);
}
.light .nav.is-scrolled {
    background: rgba(255, 255, 255, 0.85);
    box-shadow: 0 6px 24px rgba(13, 47, 84, 0.1);
}
.light .nav-brand { color: #10214a; }
.light .theme-toggle { border-color: #cbd7ea; background: #fff; color: #4338ca; }
.light .theme-toggle:hover { background: #f1f6fc; }
.light .btn-ghost,
.light .btn-outline { color: #24405f; border-color: #b9c9df; background: rgba(255, 255, 255, 0.85); }
.light .btn-ghost:hover,
.light .btn-outline:hover { border-color: #8fa8c8; background: #fff; }
.light .btn-primary {
    color: #fff;
    background: linear-gradient(135deg, #0e7490 0%, #0369a1 45%, #4338ca 100%);
    box-shadow: 0 10px 26px rgba(3, 105, 161, 0.28);
}
.light .btn-primary:hover { box-shadow: 0 16px 36px rgba(3, 105, 161, 0.36); }
.light .hero-kicker { color: #1d5a94; border-color: rgba(34, 102, 168, 0.35); background: rgba(255, 255, 255, 0.75); }
.light .hero-title { text-shadow: none; }
.light .hero-title .gradient { background-image: linear-gradient(120deg, #0e7490 0%, #0369a1 45%, #4338ca 90%); }
/* a soft halo keeps the text clear of the moving lines behind it */
.light .hero-sub { color: #38506b; text-shadow: 0 0 12px #f4f8fe, 0 0 4px #f4f8fe; }
.light .mouse { border-color: rgba(16, 33, 74, 0.45); }
.light .wheel { background: #0369a1; }
.light .section { background: linear-gradient(180deg, transparent, rgba(255, 255, 255, 0.6) 12%, rgba(255, 255, 255, 0.85)); }
.light .section-kicker { color: #1d5a94; }
.light .section-head p,
.light .card p,
.light .section-cta p { color: #4a607a; }
.light .card { background: #fff; border-color: #dbe6f3; box-shadow: 0 8px 24px rgba(13, 47, 84, 0.07); }
.light .card:hover { border-color: #7fb4dc; background: #fbfdff; }
.light .section-cta { border-color: #bcd6ec; background: linear-gradient(120deg, #e3f3fc, #e9eafd); }
.light .card-icon { color: #fff; background: linear-gradient(135deg, #0e7490, #4338ca); }
.light .footer { background: rgba(255, 255, 255, 0.92); border-top-color: #dbe6f3; }
.light .footer p { color: #24405f; }
.light .footer-note { color: #5b7088; }

/* Animations */
@keyframes rise {
    from { opacity: 0; transform: translateY(28px); }
    to { opacity: 1; transform: translateY(0); }
}
@keyframes wheel {
    0% { opacity: 0; transform: translateY(0); }
    30% { opacity: 1; }
    100% { opacity: 0; transform: translateY(14px); }
}

@media (max-width: 640px) {
    .nav-title { display: none; }
}

@media (prefers-reduced-motion: reduce) {
    .hero-inner { animation: none; }
    .wheel { animation: none; }
    .card::before { transition: none; }
    .btn:hover, .card:hover { transform: none; }
}
</style>
