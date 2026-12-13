/* Progressive enhancement: no network, no runtime dependency, no hidden content without JS. */
(() => {
  'use strict';
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
  const mobile = window.matchMedia('(max-width: 850px)');
  const menu = document.querySelector('.market-menu');
  const nav = document.getElementById('market-navigation');
  if (menu && nav) {
    const sync = () => {
      menu.hidden = !mobile.matches;
      menu.setAttribute('aria-expanded', 'false');
      nav.hidden = mobile.matches;
    };
    const close = (focus = false) => {
      if (!mobile.matches) return;
      nav.hidden = true;
      menu.setAttribute('aria-expanded', 'false');
      if (focus) menu.focus();
    };
    menu.addEventListener('click', () => {
      nav.hidden = !nav.hidden;
      menu.setAttribute('aria-expanded', String(!nav.hidden));
    });
    nav.addEventListener('click', event => { if (event.target.closest('a')) close(); });
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && mobile.matches && !nav.hidden) close(true);
    });
    mobile.addEventListener('change', sync);
    sync();
  }
  for (const pricing of document.querySelectorAll('[data-pricing]')) {
    const controls = pricing.querySelector('[data-pricing-controls]');
    const context = pricing.querySelector('[data-pricing-context]');
    if (!controls) continue;
    const update = () => {
      const period = controls.querySelector('input[name="marketing-period"]:checked')?.value || 'monthly';
      const market = controls.querySelector('input[name="marketing-market"]:checked')?.value || 'GBP';
      for (const price of pricing.querySelectorAll('[data-price-market]')) {
        price.hidden = price.dataset.priceMarket !== market || price.dataset.pricePeriod !== period;
      }
      if (context) {
        context.textContent = (period === 'annual' ? 'Annual billing; monthly equivalent shown. ' : 'Monthly billing. ') +
          (market === 'NPR' ? 'Nepal regional quotation; reviewed setup, not online NPR checkout.' : 'International pricing in GBP.');
        context.hidden = false;
      }
      for (const link of pricing.querySelectorAll('[data-plan-link]')) {
        const target = new URL(link.href);
        target.searchParams.set('period', period);
        target.searchParams.set('market', market);
        link.href = target.href;
      }
    };
    controls.addEventListener('change', update);
    update();
    controls.hidden = false;
  }

  // Reveal once as sections enter the viewport. The static layout remains
  // visible if animation is unsupported, blocked, or reduced motion is set.
  if (!('IntersectionObserver' in window) || !Element.prototype.animate || reduce.matches) return;
  const running = new Set();
  const animate = (element, frames, options) => {
    if (reduce.matches) return;
    const animation = element.animate(frames, options);
    running.add(animation);
    animation.finished.catch(() => {}).finally(() => running.delete(animation));
  };
  const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      observer.unobserve(entry.target);
      animate(entry.target, [{ opacity: .7, transform: 'translateY(16px)' }, { opacity: 1, transform: 'translateY(0)' }],
        { duration: 560, easing: 'cubic-bezier(.2,.7,.2,1)' });
    }
  }, { threshold: .13 });
  document.querySelectorAll('[data-reveal]').forEach(element => observer.observe(element));
  // A short, staggered first-load sequence gives the product illustration
  // depth without continuous parallax, scroll hijacking or layout changes.
  document.querySelectorAll('.hero-copy > *').forEach((element, index) => {
    animate(element, [{ opacity: .55, transform: 'translateY(12px)' }, { opacity: 1, transform: 'translateY(0)' }],
      { duration: 550, delay: index * 55, easing: 'cubic-bezier(.2,.7,.2,1)', fill: 'backwards' });
  });
  const preview = document.querySelector('[data-hero-visual]');
  if (preview) animate(preview, [{ opacity: .65, transform: 'translateY(14px)' }, { opacity: 1, transform: 'translateY(0)' }], { duration: 750, easing: 'cubic-bezier(.2,.7,.2,1)' });
  const phone = document.querySelector('.market-phone');
  if (phone) animate(phone, [{ opacity: .5, transform: 'translate(10px,18px) rotate(8deg)' }, { opacity: 1, transform: 'translate(0,0) rotate(4deg)' }],
    { duration: 750, delay: 170, easing: 'cubic-bezier(.2,.7,.2,1)', fill: 'backwards' });
  const translation = document.querySelector('.floating-translation');
  if (translation) animate(translation, [{ opacity: .4, transform: 'translate(-8px,12px)' }, { opacity: 1, transform: 'translate(0,0)' }],
    { duration: 650, delay: 260, easing: 'cubic-bezier(.2,.7,.2,1)', fill: 'backwards' });
  reduce.addEventListener('change', event => {
    if (event.matches) { observer.disconnect(); running.forEach(animation => animation.cancel()); }
  });
})();
