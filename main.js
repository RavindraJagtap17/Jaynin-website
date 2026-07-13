// ===== Jaynin Crop Sciences - Main JS =====

document.addEventListener('DOMContentLoaded', () => {

  // --- Inject tracking codes from localStorage ---
  injectTrackingCodes();

  // --- Header scroll effect ---
  const header = document.querySelector('.site-header');
  if (header) {
    window.addEventListener('scroll', () => {
      header.classList.toggle('scrolled', window.scrollY > 20);
    });
  }

  // --- Mobile menu toggle ---
  const hamburger = document.querySelector('.hamburger');
  const navLinks = document.querySelector('.nav-links');
  if (hamburger && navLinks) {
    hamburger.addEventListener('click', () => {
      navLinks.classList.toggle('open');
      const spans = hamburger.querySelectorAll('span');
      if (navLinks.classList.contains('open')) {
        spans[0].style.transform = 'rotate(45deg) translate(5px, 5px)';
        spans[1].style.opacity = '0';
        spans[2].style.transform = 'rotate(-45deg) translate(5px, -5px)';
      } else {
        spans.forEach(s => { s.style.transform = 'none'; s.style.opacity = '1'; });
      }
    });

    // Close on link click
    navLinks.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', () => {
        navLinks.classList.remove('open');
        const spans = hamburger.querySelectorAll('span');
        spans.forEach(s => { s.style.transform = 'none'; s.style.opacity = '1'; });
      });
    });
  }

  // --- Scroll-to-top button ---
  const scrollBtn = document.querySelector('.scroll-top');
  if (scrollBtn) {
    window.addEventListener('scroll', () => {
      scrollBtn.classList.toggle('visible', window.scrollY > 400);
    });
    scrollBtn.addEventListener('click', () => {
      window.scrollTo({ top: 0, behavior: 'smooth' });
    });
  }

  // --- Fade-up animations on scroll ---
  const fadeEls = document.querySelectorAll('.fade-up');
  if (fadeEls.length) {
    const observer = new IntersectionObserver((entries) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.add('visible');
        }
      });
    }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });
    fadeEls.forEach(el => observer.observe(el));
  }

  // --- Active nav link ---
  const currentPage = window.location.pathname.split('/').pop() || 'index.html';
  document.querySelectorAll('.nav-links a').forEach(link => {
    const href = link.getAttribute('href');
    if (href === currentPage || (currentPage === '' && href === 'index.html')) {
      link.classList.add('active');
    }
  });

});

// ===== Tracking Code Injection =====
function injectTrackingCodes() {
  const config = JSON.parse(localStorage.getItem('jaynin_tracking') || '{}');

  // GTM Head code
  if (config.gtmHead) {
    const div = document.createElement('div');
    div.innerHTML = config.gtmHead;
    const scripts = div.querySelectorAll('script');
    scripts.forEach(script => {
      const newScript = document.createElement('script');
      if (script.src) newScript.src = script.src;
      else newScript.textContent = script.textContent;
      for (const attr of script.attributes) {
        if (attr.name !== 'src') newScript.setAttribute(attr.name, attr.value);
      }
      document.head.appendChild(newScript);
    });
    // Non-script elements (like noscript, meta, link)
    div.querySelectorAll(':not(script)').forEach(el => {
      document.head.appendChild(el.cloneNode(true));
    });
  }

  // GTM Body code (usually noscript iframe)
  if (config.gtmBody) {
    const div = document.createElement('div');
    div.innerHTML = config.gtmBody;
    document.body.insertBefore(div, document.body.firstChild);
  }

  // Additional head tracking (e.g., Facebook Pixel, GA4)
  if (config.additionalHead) {
    const div = document.createElement('div');
    div.innerHTML = config.additionalHead;
    const scripts = div.querySelectorAll('script');
    scripts.forEach(script => {
      const newScript = document.createElement('script');
      if (script.src) newScript.src = script.src;
      else newScript.textContent = script.textContent;
      for (const attr of script.attributes) {
        if (attr.name !== 'src') newScript.setAttribute(attr.name, attr.value);
      }
      document.head.appendChild(newScript);
    });
    div.querySelectorAll(':not(script)').forEach(el => {
      document.head.appendChild(el.cloneNode(true));
    });
  }

  // Additional body tracking
  if (config.additionalBody) {
    const div = document.createElement('div');
    div.innerHTML = config.additionalBody;
    document.body.insertBefore(div, document.body.firstChild);
  }
}

// ===== CAPTCHA System =====
let captchaAnswer = 0;

function generateCaptcha() {
  const a = Math.floor(Math.random() * 20) + 1;
  const b = Math.floor(Math.random() * 15) + 1;
  const ops = ['+', '-', '×'];
  const opIndex = Math.floor(Math.random() * 3);
  const op = ops[opIndex];
  let answer;
  switch(opIndex) {
    case 0: answer = a + b; break;
    case 1: answer = a - b; break;
    case 2: answer = a * b; break;
  }
  captchaAnswer = answer;
  const display = document.getElementById('captchaMath');
  if (display) {
    display.textContent = `${a} ${op} ${b} = ?`;
  }
  const input = document.getElementById('captchaInput');
  if (input) input.value = '';
}

function validateCaptcha() {
  const input = document.getElementById('captchaInput');
  return input && parseInt(input.value, 10) === captchaAnswer;
}

// ===== Enquiry Form Handler =====
function handleEnquirySubmit(e) {
  e.preventDefault();

  if (!validateCaptcha()) {
    alert('Incorrect CAPTCHA answer. Please try again.');
    generateCaptcha();
    return false;
  }

  // Collect form data
  const form = e.target;
  const data = new FormData(form);
  const entries = {};
  data.forEach((val, key) => entries[key] = val);

  // In production, you'd send this to a server
  console.log('Enquiry submitted:', entries);

  // Show thank you modal
  const modal = document.getElementById('thankYouModal');
  if (modal) {
    modal.classList.add('active');
  }

  // Reset form
  form.reset();
  generateCaptcha();

  return false;
}

function closeThankYou() {
  const modal = document.getElementById('thankYouModal');
  if (modal) modal.classList.remove('active');
}
