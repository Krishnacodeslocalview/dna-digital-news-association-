/* â”€â”€ DNA Scroll Animations â”€â”€ */

// Elements to animate and their entrance styles
const animationMap = [
  { selector: '.hero-eyebrow',     anim: 'fade-down',  delay: 0   },
  { selector: '.hero h1',          anim: 'fade-up',    delay: 100 },
  { selector: '.hero p',           anim: 'fade-up',    delay: 200 },
  { selector: '.hero-actions',     anim: 'fade-up',    delay: 300 },
  { selector: '.hero-trust',       anim: 'fade-up',    delay: 400 },

  { selector: '.section-center',   anim: 'fade-up',    delay: 0   },
  { selector: '.section-label',    anim: 'fade-up',    delay: 0   },
  { selector: '.section-title',    anim: 'fade-up',    delay: 80  },
  { selector: '.section-subtitle', anim: 'fade-up',    delay: 160 },

  { selector: '.feature-card',     anim: 'fade-up',    delay: 'stagger' },

  { selector: '.hero-pillars .pillar', anim: 'fade-up', delay: 'stagger' },
  { selector: '.stat-block',       anim: 'fade-up',    delay: 'stagger' },

  { selector: '.srb-define',       anim: 'fade-right', delay: 0   },
  { selector: '.srb-functions',    anim: 'fade-left',  delay: 100 },
  { selector: '.srb-steps-head',   anim: 'fade-up',    delay: 0   },
  { selector: '.srb-step',         anim: 'fade-up',    delay: 'stagger' },
  { selector: '.srb-note',         anim: 'fade-up',    delay: 100 },

  { selector: '.president-banner',          anim: 'fade-up', delay: 0 },
  { selector: '.team-grid .member-card',    anim: 'fade-up', delay: 'stagger' },

  { selector: '.perk-item',        anim: 'fade-left',  delay: 'stagger' },
  { selector: '.membership-form',  anim: 'fade-right', delay: 100 },
  { selector: '.membership-copy',  anim: 'fade-left',  delay: 0   },

  { selector: '.compliance-card',  anim: 'fade-up',    delay: 'stagger' },
  { selector: '.compliance-subhead', anim: 'fade-up',  delay: 0   },
  { selector: '.tier-card',        anim: 'fade-up',    delay: 'stagger' },
  { selector: '.compliance-source', anim: 'fade-up',   delay: 100 },

  { selector: '.support-item',     anim: 'fade-up',    delay: 'stagger' },
  { selector: '.footer-col',       anim: 'fade-up',    delay: 'stagger' },

  { selector: '.page-hero-inner',  anim: 'fade-up',    delay: 0   },
  { selector: '.members-search-bar', anim: 'fade-up',  delay: 100 },
  { selector: '.members-table-wrap', anim: 'fade-up',  delay: 200 },
];

const STAGGER_STEP = 80; // ms between staggered siblings

function initAnimations() {
  // Register all elements
  animationMap.forEach(({ selector, anim, delay }) => {
    const elements = document.querySelectorAll(selector);

    elements.forEach((el, index) => {
      // Skip if already marked (avoid double-registering shared selectors)
      if (el.dataset.animRegistered) return;
      el.dataset.animRegistered = 'true';

      const d = delay === 'stagger' ? index * STAGGER_STEP : delay;
      el.dataset.animType = anim;
      el.dataset.animDelay = d;
      el.classList.add('anim-hidden');
    });
  });

  // Observe
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      const el = entry.target;
      const delay = parseInt(el.dataset.animDelay) || 0;
      const type  = el.dataset.animType || 'fade-up';

      setTimeout(() => {
        el.classList.remove('anim-hidden');
        el.classList.add('anim-in', `anim-${type}`);
      }, delay);

      observer.unobserve(el);
    });
  }, {
    threshold: 0.12,
    rootMargin: '0px 0px -40px 0px'
  });

  document.querySelectorAll('.anim-hidden').forEach(el => observer.observe(el));
}

// Loader
function initLoader() {
  const loader = document.getElementById('page-loader');
  if (!loader) return;

  window.addEventListener('load', () => {
    setTimeout(() => {
      loader.classList.add('loader-out');
      setTimeout(() => loader.remove(), 500);
    }, 400);
  });
}

// Nav scroll effect
function initNavScroll() {
  const nav = document.querySelector('nav');
  if (!nav) return;
  window.addEventListener('scroll', () => {
    nav.classList.toggle('nav-scrolled', window.scrollY > 20);
  }, { passive: true });
}
// Subtle hero emblem parallax
function initHeroEmblemScroll() {
  const emblem = document.querySelector('.hero-emblem');
  const hero = document.querySelector('.hero');
  if (!emblem || !hero) return;

  let ticking = false;

  function update() {
    const rect = hero.getBoundingClientRect();
    const heroHeight = rect.height || 1;
    const progress = Math.min(Math.max(-rect.top / heroHeight, 0), 1);
    const offset = progress * 72;
    emblem.style.transform = `translate(-50%, calc(-50% + ${offset}px))`;
    ticking = false;
  }

  window.addEventListener('scroll', () => {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(update);
  }, { passive: true });

  update();
}

// Smooth counter (for stats)
function initCounters() {
  const counters = document.querySelectorAll('.stat-block .num, .hero-stat .num');
  if (!counters.length) return;

  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      const el = entry.target;
      if (el.dataset.counted) return;
      el.dataset.counted = 'true';

      // Extract numeric part and suffix
      const raw = el.textContent.trim();
      const match = raw.match(/^([\d,.]+)(.*)/);
      if (!match) return;

      const endVal = parseFloat(match[1].replace(/,/g, ''));
      const suffix = match[2] || '';
      const duration = 1600;
      const start = performance.now();

      function tick(now) {
        const progress = Math.min((now - start) / duration, 1);
        // Ease out cubic
        const ease = 1 - Math.pow(1 - progress, 3);
        const current = Math.round(endVal * ease);
        el.textContent = (endVal >= 1000 ? current.toLocaleString() : current) + suffix;
        if (progress < 1) requestAnimationFrame(tick);
      }

      requestAnimationFrame(tick);
      observer.unobserve(el);
    });
  }, { threshold: 0.5 });

  counters.forEach(el => observer.observe(el));
}

document.addEventListener('DOMContentLoaded', () => {
  initLoader();
  initNavScroll();
  initHeroEmblemScroll();
  // Slight delay so CSS is ready
  requestAnimationFrame(() => {
    initAnimations();
    initCounters();
  });
});

