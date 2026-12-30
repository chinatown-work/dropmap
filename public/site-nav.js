/* Top bar: log in / log out swap, basket always present, hamburger menu */
(function(){
  if (document.body.classList.contains('is-embed')) return;

  const PRICE = 20;
  const KEY = 'cw_cart';
  const HOME = '/';
  const DASH = '/heatmap.html';
  const DEMO = DASH + '?demo=1';

  function homeHref(hash){
    return HOME + (hash || '');
  }

  const onAppPage = /heatmap\.html|guide\.html/.test(location.pathname);
  const LOGIN = '/heatmap.html';
  const $ = (s, el=document) => el.querySelector(s);
  const $$ = (s, el=document) => Array.from(el.querySelectorAll(s));

  function loadCart(){
    try { return JSON.parse(localStorage.getItem(KEY) || '[]'); }
    catch (e) { return []; }
  }
  function saveCart(items){
    localStorage.setItem(KEY, JSON.stringify(items));
  }

  function closeMenu(){
    const mm = $('#mobileMenu'), hb = $('#hamburger');
    if (mm) mm.classList.remove('open');
    if (hb) hb.setAttribute('aria-expanded', 'false');
  }

  function renderCart(){
    const cart = loadCart();
    $$('#cartN').forEach(n => { n.textContent = cart.length; });
    $$('#cartBadge').forEach(b => { b.textContent = cart.length; });
    $$('#cartBtn').forEach(btn => btn.classList.toggle('has', cart.length > 0));
    $$('#mobileCartBtn').forEach(b => {
      b.textContent = cart.length ? ('Basket · ' + cart.length) : 'Basket';
    });
    const body = $('#drawerBody');
    if (!body) return;
    if (!cart.length){
      body.innerHTML = '<div class="drawer-empty">Your basket is empty.<br>Generate a QR code on the home page, then add it.<br><a href="'+homeHref()+'">Go to home</a></div>';
    } else {
      body.innerHTML = cart.map((it,i)=>`
        <div class="citem">
          <img src="${it.img || ''}" alt="">
          <div class="info">
            <p class="nm">${esc(it.shop)}</p>
            <p class="mt">${esc(it.postcode)} · ${esc(String(it.radius))} miles · ${esc(String(it.target||'').replace(/^tel:/i,'').replace(/^https?:\/\//,''))}<br>ID ${esc(it.id)}</p>
            <button class="rm" type="button" data-i="${i}">Remove</button>
          </div>
          <span class="pr">£${PRICE}</span>
        </div>`).join('');
      body.querySelectorAll('.rm').forEach(b=>{
        b.addEventListener('click', ()=>{
          const items = loadCart();
          items.splice(+b.dataset.i, 1);
          saveCart(items);
          renderCart();
        });
      });
    }
    const total = $('#drawerTotal');
    if (total) total.textContent = '£' + (cart.length * PRICE);
    const checkout = $('#checkoutBtn');
    if (checkout) checkout.disabled = cart.length === 0;
  }

  function openDrawer(){
    renderCart();
    const d = $('#drawer'), bg = $('#drawerBg');
    if (d) d.classList.add('open');
    if (bg) bg.classList.add('open');
    closeMenu();
  }
  function closeDrawer(){
    const d = $('#drawer'), bg = $('#drawerBg');
    if (d) d.classList.remove('open');
    if (bg) bg.classList.remove('open');
  }

  function esc(s){
    return String(s||'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }

  window.cwCart = {
    items: loadCart,
    has(id){ return loadCart().some(c => c.id === id); },
    add(item){
      const cart = loadCart();
      if (cart.some(c => c.id === item.id)) { renderCart(); return cart; }
      cart.push(item);
      saveCart(cart);
      renderCart();
      return cart;
    },
    open: openDrawer,
    render: renderCart,
    clear(){ saveCart([]); renderCart(); }
  };

  $$('[data-cw-home]').forEach(a=>{
    a.href = HOME + (a.getAttribute('data-cw-hash') || '');
  });

  const hb = $('#hamburger'), mm = $('#mobileMenu');
  if (hb && mm && !hb.dataset.cwBound){
    hb.dataset.cwBound = '1';
    hb.addEventListener('click', ()=>{
      const open = mm.classList.toggle('open');
      hb.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    mm.querySelectorAll('a').forEach(a=>a.addEventListener('click', closeMenu));
  }

  $$('#cartBtn, #mobileCartBtn').forEach(btn=>{
    btn.addEventListener('click', (e)=>{
      e.preventDefault();
      openDrawer();
    });
  });
  const drawerClose = $('#drawerClose');
  if (drawerClose) drawerClose.addEventListener('click', closeDrawer);
  const drawerBg = $('#drawerBg');
  if (drawerBg) drawerBg.addEventListener('click', closeDrawer);

  const loadConfig = () => fetch('/app_config.php').then(r => r.json()).catch(() => ({}));
  const configReady = loadConfig();
  configReady.then(cfg => {
    if (cfg.mail !== true) return;
    $$('[data-mail-text]').forEach(el => { el.textContent = el.getAttribute('data-mail-text'); });
  });

  const checkoutBtn = $('#checkoutBtn');
  if (checkoutBtn){
    checkoutBtn.addEventListener('click', async ()=>{
      const cart = loadCart();
      if (!cart.length) return;
      checkoutBtn.disabled = true;
      checkoutBtn.textContent = 'Redirecting…';
      const items = cart.map(c => ({
        id: c.id, date: c.date, radius: c.radius,
        shop: c.shop, postcode: c.postcode, target: c.target
      }));
      let extra = {};
      try {
        let cfg = await configReady;
        if (!cfg.ok) cfg = await loadConfig();
        if (cfg.billing === 'off') {
          const email = prompt('BILLING is off. Enter the owner email to issue these QR codes:');
          if (!email) {
            checkoutBtn.disabled = false;
            checkoutBtn.textContent = 'Checkout';
            return;
          }
          extra.email = email.trim();
        }
      } catch (e) {}
      try {
        const res = await fetch('/checkout.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ items, ...extra })
        });
        const data = await res.json();
        if (data.url) {
          // Free checkout skips checkout_success.php, which normally clears the basket.
          if (extra.email) saveCart([]);
          window.location.href = data.url;
        } else {
          alert('Checkout failed. Please try again later. Error: ' + (data.error || 'unknown'));
          checkoutBtn.disabled = false;
          checkoutBtn.textContent = 'Checkout';
        }
      } catch (e) {
        alert('Network error. Please try again later.');
        checkoutBtn.disabled = false;
        checkoutBtn.textContent = 'Checkout';
      }
    });
  }

  function setDashLinks(loggedIn){
    const onHeatmap = /heatmap\.html/.test(location.pathname);
    const onDemoHeatmap = onHeatmap && new URLSearchParams(location.search).get('demo') === '1';
    const onLiveHeatmap = onHeatmap && !onDemoHeatmap;
    $$('[data-nav-dash]').forEach(a=>{
      a.classList.add('nav-dash');
      if (loggedIn) {
        a.textContent = '📊 My dashboard';
        a.href = DASH;
        a.classList.remove('nav-dash-demo');
        a.classList.add('nav-dash-live');
        a.setAttribute('aria-label', 'My dashboard (live data)');
        a.classList.toggle('active', onLiveHeatmap);
        a.removeAttribute('data-cw-home');
        a.removeAttribute('data-cw-hash');
      } else {
        a.textContent = '🧪 Dashboard demo';
        a.href = DEMO;
        a.classList.remove('nav-dash-live');
        a.classList.add('nav-dash-demo');
        a.setAttribute('aria-label', 'Dashboard demo');
        a.classList.toggle('active', onDemoHeatmap);
      }
    });
  }
  setDashLinks(false);

  const onLiveHeatmap = /heatmap\.html/.test(location.pathname)
    && new URLSearchParams(location.search).get('demo') !== '1';
  $$('[data-nav-auth]').forEach(a=>{
    a.textContent = 'Dashboard';
    a.href = LOGIN;
    a.classList.toggle('active', onLiveHeatmap);
  });
  const h0 = location.hash.replace(/^#\/?/, '');
  if (h0 === 'login') location.replace(DASH);

  window.addEventListener('storage', (e)=>{
    if (e.key === KEY) renderCart();
  });

  renderCart();
})();
