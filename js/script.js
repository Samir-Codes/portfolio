/**
 * js/script.js
 * ------------
 * Interactive behavior for the public portfolio page:
 * 1. Dark / Light mode toggle (saved in localStorage)
 * 2. Mobile hamburger navigation menu
 * 3. Subtle scroll-triggered fade-in animations
 * 4. Client-side contact form validation + pre-filled mailto: launch
 */

document.addEventListener('DOMContentLoaded', () => {
    initThemeToggle();
    initMobileMenu();
    initScrollReveal();
    initContactForm();
});

/**
 * 1. Dark / Light Mode Toggle
 * Toggles the 'dark' class on <html> and remembers the choice in localStorage.
 */
function initThemeToggle() {
    const toggleButtons = document.querySelectorAll('[data-theme-toggle]');
    const root = document.documentElement;

    toggleButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            const isDark = root.classList.toggle('dark');
            localStorage.setItem('portfolio_theme', isDark ? 'dark' : 'light');
        });
    });
}

/**
 * 2. Mobile Hamburger Menu
 * Opens/closes the mobile nav dropdown and closes it when a link is clicked.
 */
function initMobileMenu() {
    const menuBtn = document.getElementById('mobile-menu-btn');
    const mobileMenu = document.getElementById('mobile-menu');

    if (!menuBtn || !mobileMenu) return;

    menuBtn.addEventListener('click', () => {
        const isHidden = mobileMenu.classList.toggle('hidden');
        menuBtn.setAttribute('aria-expanded', String(!isHidden));
    });

    // Close the mobile menu after choosing a section link
    mobileMenu.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => {
            mobileMenu.classList.add('hidden');
            menuBtn.setAttribute('aria-expanded', 'false');
        });
    });
}

/**
 * 3. Scroll Fade-In Animations
 * Uses IntersectionObserver to add .is-visible when a .reveal block enters view.
 */
function initScrollReveal() {
    const elements = document.querySelectorAll('.reveal');
    if (!elements.length) return;

    if (!('IntersectionObserver' in window)) {
        elements.forEach((el) => el.classList.add('is-visible'));
        return;
    }

    const observer = new IntersectionObserver(
        (entries, obs) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    obs.unobserve(entry.target);
                }
            });
        },
        { threshold: 0.12 }
    );

    elements.forEach((el) => observer.observe(el));
}

/**
 * 4. Contact Form Validation + mailto: Launcher
 * Validates name, email format, and message length on the client,
 * then opens the visitor's email app pre-filled with their message.
 */
function initContactForm() {
    const form = document.getElementById('contact-form');
    const feedback = document.getElementById('contact-feedback');

    if (!form || !feedback) return;

    const showFeedback = (message, isError) => {
        feedback.textContent = message;
        feedback.classList.remove(
            'hidden',
            'bg-red-50',
            'text-red-700',
            'dark:bg-red-900/30',
            'dark:text-red-300',
            'bg-emerald-50',
            'text-emerald-700',
            'dark:bg-emerald-900/30',
            'dark:text-emerald-300'
        );

        if (isError) {
            feedback.classList.add('bg-red-50', 'text-red-700', 'dark:bg-red-900/30', 'dark:text-red-300');
        } else {
            feedback.classList.add('bg-emerald-50', 'text-emerald-700', 'dark:bg-emerald-900/30', 'dark:text-emerald-300');
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();

        const recipient = (form.dataset.recipientEmail || '').trim();
        const name = form.querySelector('#contact-name').value.trim();
        const email = form.querySelector('#contact-email').value.trim();
        const message = form.querySelector('#contact-message').value.trim();

        if (name.length < 2) {
            showFeedback('Please enter your name (at least 2 characters).', true);
            return;
        }

        const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailPattern.test(email)) {
            showFeedback('Please enter a valid email address.', true);
            return;
        }

        if (message.length < 10) {
            showFeedback('Please write a message of at least 10 characters.', true);
            return;
        }

        if (!recipient) {
            showFeedback('Recipient email is not configured yet.', true);
            return;
        }

        const subject = encodeURIComponent(`Portfolio Inquiry from ${name}`);
        const body = encodeURIComponent(
            `Name: ${name}\nEmail: ${email}\n\nMessage:\n${message}`
        );

        showFeedback('Opening your email app with your message pre-filled...', false);
        window.location.href = `mailto:${recipient}?subject=${subject}&body=${body}`;
    });
}
