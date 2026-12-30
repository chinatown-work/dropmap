/* Terms / privacy modal (shared by the home page and heatmap) */
(function () {
  const $ = (s) => document.querySelector(s);
  const LEGAL = {
    terms: {
      title: 'Terms of use',
      html: `
<h3>1. Who we are</h3>
<p>This website is operated by <b>the operator of this Dropmap instance</b>. Contact: <b>support@example.com</b>.</p>
<p>Dropmap is a leaflet QR-code tracking service for takeaways: it helps shops count scans, check delivery areas, and see how drop zones perform. We do not run a takeaway, take customer orders, or deliver food.</p>
<h3>2. The service</h3>
<ul>
<li>Buy QR codes one at a time (£20 each, one-off, no monthly fee, no subscription).</li>
<li>After a customer scans, they can check whether they are inside the delivery radius you set, then go to your website or call the order phone you provided.</li>
<li>The shop dashboard shows scans and drop areas (the heatmap is area-level, not street-number level).</li>
<li>Drivers can tap Locate once on the driver page to record which area that bundle of leaflets was dropped in.</li>
</ul>
<h3>3. Purchase, activation and refunds</h3>
<p>Payments are processed by Stripe. After a successful payment the QR code is activated and a login link is sent to the email you entered at checkout. Generating and previewing a QR code is free.</p>
<p>For a refund, contact support@example.com. Codes that have already been printed and handed out usually cannot be returned to an “unused” state; we handle this case by case. Card details are stored only by Stripe and never enter our database.</p>
<h3>4. Information you must get right</h3>
<p>Shop name, shop postcode, delivery radius, destination URL or order phone are entered by you. Please keep them accurate. A wrong number, URL or radius is the buyer’s responsibility. We do not review your menu, and we are not responsible for orders placed with your shop.</p>
<h3>5. Acceptable use</h3>
<p>Do not use this service for harassment, fraud or unlawful leaflets. We may disable QR codes if they are abused.</p>
<h3>6. Disclaimer</h3>
<p>Scan volume, conversion and successful deliveries depend on leaflet quality, dropping and how you run the shop. We do not guarantee business results. We will try to keep the site available, but we cannot promise it will never be interrupted.</p>
<h3>7. Governing law</h3>
<p>These terms are governed by the law of England and Wales. If there is a dispute, please email us first.</p>
<p class="fine">These terms are a general description, not legal advice for your situation. Last updated: September 2026.</p>`
    },
    privacy: {
      title: 'Privacy notice',
      html: `
<h3>Principle: keep only the minimum needed to provide the service</h3>
<p>The operator of this Dropmap instance processes data under UK GDPR. We <b>do not collect the owner’s name, home address or identity documents</b>. Shop name, shop postcode and order phone are public business details, not a private home address.</p>
<h3>What we actually store</h3>
<ul>
<li><b>Owner email:</b> from Stripe checkout and magic-link login, used only to send receipts, activation emails and dashboard access. Not used as a marketing list. We do not collect the owner’s name.</li>
<li><b>Shop details you enter:</b> shop name, shop postcode, delivery radius, destination URL or order phone. These are public business details, not a home address or private number.</li>
<li><b>Customer postcode:</b> entered voluntarily, only to check delivery range and for area statistics. We cannot tell a street number or a name from it.</li>
<li><b>Driver location:</b> GPS is read once when the driver taps Locate (plus the area postcode from reverse lookup), to record which area that bundle was dropped in. No continuous tracking, no following the vehicle.</li>
<li><b>Scan counts:</b> scan date, browser type, and an irreversible hash derived from the IP, used to drop repeat scans from the same device on the same day. Plain-text IPs are not stored and are not enough to identify you.</li>
</ul>
<p><b>The dashboard map shows areas, not street numbers.</b> Card numbers are stored by Stripe and never enter our database.</p>
<h3>Do we need a cookie banner?</h3>
<p><b>No. This site has no advertising or analytics cookie bar.</b> Large sites show a banner because they write tracking or marketing cookies to your device. We do not use Google Analytics and we do not run ad remarketing.</p>
<p>Logging into the dashboard sets a <b>login session</b> (a necessary cookie); without it you would be signed out on refresh. Under UK PECR, cookies that are strictly necessary to provide the service you asked for do not need a separate consent banner. The customer scan page and the driver locate page do not rely on tracking cookies.</p>
<h3>Your rights</h3>
<p>Contact support@example.com from the email you used to buy, to access, correct or request deletion of account data (for example a GDPR erasure request, which the admin dashboard can carry out).</p>
<p class="fine">Last updated: September 2026.</p>`
    }
  };

  const legalBg = $('#legalBg'), legalModal = $('#legalModal'), legalTitle = $('#legalTitle'), legalBody = $('#legalBody'), legalClose = $('#legalClose');
  if (!legalBg || !legalModal || !legalTitle || !legalBody || !legalClose) return;

  function openLegal(kind) {
    const pack = LEGAL[kind] || LEGAL.privacy;
    legalTitle.textContent = pack.title;
    legalBody.innerHTML = pack.html;
    legalBody.scrollTop = 0;
    legalBg.hidden = false;
    legalModal.hidden = false;
    document.body.classList.add('legal-open');
    requestAnimationFrame(() => {
      legalBg.classList.add('open');
      legalModal.classList.add('open');
    });
    legalClose.focus();
  }
  function closeLegal() {
    legalBg.classList.remove('open');
    legalModal.classList.remove('open');
    document.body.classList.remove('legal-open');
    setTimeout(() => {
      if (!legalModal.classList.contains('open')) {
        legalBg.hidden = true;
        legalModal.hidden = true;
      }
    }, 200);
  }

  document.querySelectorAll('[data-legal]').forEach((a) => {
    a.addEventListener('click', (e) => {
      e.preventDefault();
      openLegal(a.getAttribute('data-legal'));
    });
  });
  legalClose.addEventListener('click', closeLegal);
  legalBg.addEventListener('click', closeLegal);
  legalModal.addEventListener('click', (e) => e.stopPropagation());
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && legalModal.classList.contains('open')) closeLegal();
  });
  const bootLegal = location.hash.replace(/^#\/?/, '');
  if (bootLegal === 'legal-terms') openLegal('terms');
  if (bootLegal === 'legal-privacy') openLegal('privacy');
})();
