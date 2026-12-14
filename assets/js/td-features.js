// Dots for the Teak Drops Features scroll-snap slideshow (port of the Shopify td-features.js).
// The slideshow scrolls without this; the dots only show position and jump between pages.
(() => {
  const init = (block) => {
    const track = block.querySelector('.td-features__track');
    const dots = block.querySelector('[data-td-features-dots]');
    if (!track || !dots || block.dataset.tdReady) return;
    block.dataset.tdReady = 'true';

    const slides = Array.from(track.children);

    const perView = () => {
      const first = slides[0];
      return first ? Math.max(1, Math.round(track.clientWidth / first.getBoundingClientRect().width)) : 1;
    };

    const render = () => {
      const pages = Math.ceil(slides.length / perView());
      dots.hidden = pages < 2;
      dots.innerHTML = '';
      for (let i = 0; i < pages; i++) {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.setAttribute('aria-label', `Slide ${i + 1} of ${pages}`);
        dot.addEventListener('click', () => {
          const target = slides[i * perView()];
          if (target) track.scrollTo({ left: target.offsetLeft });
        });
        dots.appendChild(dot);
      }
      sync();
    };

    const sync = () => {
      const page = Math.round(track.scrollLeft / track.clientWidth);
      Array.from(dots.children).forEach((dot, i) => dot.setAttribute('aria-current', i === page ? 'true' : 'false'));
    };

    track.addEventListener('scroll', () => window.requestAnimationFrame(sync), { passive: true });
    window.addEventListener('resize', render);
    render();
  };

  const run = () => document.querySelectorAll('[data-td-features]').forEach(init);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }
})();
