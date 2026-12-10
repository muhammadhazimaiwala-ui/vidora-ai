'use strict';
// Site-wide motion: fade sections in as they scroll into view, and type out the hero prompts.
(() => {
  const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const targets = document.querySelectorAll('.sect-head, .feat, .model, .steps li, .plan, .faq details, .uc-panel, .final, .logos');
  if (!still && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } }), { rootMargin: '0px 0px -8% 0px' });
    targets.forEach((el, i) => { el.classList.add('reveal'); el.style.transitionDelay = (i % 3) * 70 + 'ms'; io.observe(el); });
  }
  const hp = document.getElementById('heroPrompt');
  if (hp && !still) {
    const lines = [
      hp.textContent.trim(),
      'A 3D animated boy in a striped shirt rides a roller coaster, laughing, golden hour, Pixar style',
      'Studio shot of a glass perfume bottle on wet black stone, droplets catching neon light, slow push-in',
    ];
    let li = 0;
    const type = () => {
      const text = lines[li]; let i = 0; hp.classList.add('typing'); hp.textContent = '';
      const t = setInterval(() => {
        hp.textContent = text.slice(0, ++i);
        if (i >= text.length) { clearInterval(t); hp.classList.remove('typing'); li = (li + 1) % lines.length; setTimeout(type, 3200); }
      }, 28);
    };
    setTimeout(type, 2500);
  }
})();
