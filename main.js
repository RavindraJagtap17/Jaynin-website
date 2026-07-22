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
// Submits the form to send-enquiry.php (PHPMailer backend) and only
// redirects to thank-you.html once the server confirms the email was
// actually sent. On failure, an inline error message is shown instead
// and the user stays on the form so they can try again.
//
// IMPORTANT: raw JavaScript/network errors (e.g. "Unexpected end of
// JSON input" when the server returns something that isn't valid
// JSON) must NEVER be shown to the visitor. Every failure path below
// falls back to ENQUIRY_GENERIC_ERROR; the full technical detail is
// only ever written to the browser console for developers.
const ENQUIRY_GENERIC_ERROR = 'Unable to send your enquiry at the moment. Please try again later or contact us directly.';

async function handleEnquirySubmit(e) {
  e.preventDefault();

  if (!validateCaptcha()) {
    alert('Incorrect CAPTCHA answer. Please try again.');
    generateCaptcha();
    return false;
  }

  const form = e.target;
  const submitBtn = form.querySelector('.btn-submit');
  const errorBox = document.getElementById('formError');
  const originalBtnText = submitBtn ? submitBtn.textContent : '';

  // Clear any previous error message
  if (errorBox) {
    errorBox.classList.remove('active');
    errorBox.textContent = '';
  }

  // Show a "sending" state on the submit button
  if (submitBtn) {
    submitBtn.disabled = true;
    submitBtn.textContent = 'Sending...';
  }

  let succeeded = false;
  let userMessage = ENQUIRY_GENERIC_ERROR;

  try {
    const formData = new FormData(form);
    const response = await fetch('send-enquiry.php', {
      method: 'POST',
      body: formData
    });

    // ---- Guard 1: content-type must actually be JSON ----
    // A 404 page, an Apache/PHP error page, or an empty body will all
    // have a content-type other than application/json (or none at
    // all) — never attempt response.json() on those.
    const contentType = response.headers.get('content-type') || '';
    const looksLikeJson = contentType.toLowerCase().includes('application/json');

    if (!looksLikeJson) {
      const bodyText = await response.text().catch(() => '(could not read response body)');
      console.error('[Enquiry Form] Server did not return JSON.', {
        status: response.status,
        statusText: response.statusText,
        contentType: contentType || '(none)',
        body: bodyText.slice(0, 1000)
      });
      // userMessage stays ENQUIRY_GENERIC_ERROR
    } else {
      // ---- Guard 2: even JSON-labeled responses might be malformed
      // (empty body, truncated output, a stray PHP warning printed
      // before the JSON, etc.) — parse defensively via response.text()
      // first so a bad body can never throw an uncaught parsing error.
      const bodyText = await response.text().catch(() => '');
      let result = null;
      try {
        result = bodyText ? JSON.parse(bodyText) : null;
      } catch (parseErr) {
        console.error('[Enquiry Form] Failed to parse JSON response.', parseErr, { body: bodyText.slice(0, 1000) });
        result = null;
      }

      if (!result || typeof result.success === 'undefined') {
        console.error('[Enquiry Form] Unexpected response shape.', { status: response.status, body: bodyText.slice(0, 1000) });
        // userMessage stays ENQUIRY_GENERIC_ERROR
      } else if (result.success) {
        succeeded = true;
      } else {
        // A well-formed error response from our own backend — this
        // message already respects DEBUG_MODE server-side, so it's
        // safe to show as-is (falls back to the generic text if the
        // backend didn't include one).
        userMessage = result.message || ENQUIRY_GENERIC_ERROR;
      }
    }
  } catch (networkErr) {
    // fetch() itself threw — server unreachable, DNS failure, offline, etc.
    console.error('[Enquiry Form] Network error while submitting the form.', networkErr);
    // userMessage stays ENQUIRY_GENERIC_ERROR
  }

  if (succeeded) {
    // Redirect to the dedicated Thank You page ONLY after the
    // backend confirms the email was sent successfully.
    const thankYouPath = window.location.pathname.includes('/products/') ? '../thank-you.html' : 'thank-you.html';
    window.location.href = thankYouPath;
    return false;
  }

  // ---- Failure of any kind: show only the friendly message ----
  if (errorBox) {
    errorBox.textContent = userMessage;
    errorBox.classList.add('active');
    errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
  } else {
    alert(userMessage);
  }

  if (submitBtn) {
    submitBtn.disabled = false;
    submitBtn.textContent = originalBtnText;
  }

  // Give the visitor a fresh CAPTCHA for their retry
  generateCaptcha();
  return false;
}
