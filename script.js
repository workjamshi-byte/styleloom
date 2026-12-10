(() => {
'use strict';
const C = Object.assign({ storeName: 'StyleLoom', whatsappNumber: '918547451001', currency: 'INR', locale: 'en-IN', defaultDeliveryCharge: 0, upiQrImage: 'upi-qr.png', upiId: '', requireUpiReference: false }, typeof STORE_CONFIG !== 'undefined' ? STORE_CONFIG : {});
const P = typeof PRODUCTS !== 'undefined' ? PRODUCTS : [];
const $ = id => document.getElementById(id);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const money = n => new Intl.NumberFormat(C.locale, { style: 'currency', currency: C.currency, maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);
const byId = id => P.find(p => String(p.id) === String(id));
const STATES = ['Andaman and Nicobar Islands','Andhra Pradesh','Arunachal Pradesh','Assam','Bihar','Chandigarh','Chhattisgarh','Dadra and Nagar Haveli and Daman and Diu','Delhi','Goa','Gujarat','Haryana','Himachal Pradesh','Jammu and Kashmir','Jharkhand','Karnataka','Kerala','Ladakh','Lakshadweep','Madhya Pradesh','Maharashtra','Manipur','Meghalaya','Mizoram','Nagaland','Odisha','Puducherry','Punjab','Rajasthan','Sikkim','Tamil Nadu','Telangana','Tripura','Uttar Pradesh','Uttarakhand','West Bengal'];
const S = { q: '', cat: '__all', sort: 'f', size: '', qty: 1, items: [], touched: {}, sent: false };
let cart = [];
try { cart = JSON.parse(localStorage.getItem('cart') || '[]').filter(i => byId(i.id)); } catch (e) { cart = []; }
const saveCart = () => { try { localStorage.setItem('cart', JSON.stringify(cart)); } catch (e) {} $('cart-count').textContent = cart.reduce((a, i) => a + i.qty, 0); };
let tt; const toast = m => { const t = $('toast'); t.textContent = m; t.classList.add('on'); clearTimeout(tt); tt = setTimeout(() => t.classList.remove('on'), 2200); };

/* ---------- product helpers ---------- */
function ph(p) {
  let h = 0; for (const c of String(p.category || p.name)) h = (h * 31 + c.charCodeAt(0)) % 360;
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400"><rect width="400" height="400" fill="hsl(${h} 30% 94%)"/><circle cx="200" cy="170" r="70" fill="hsl(${h} 30% 86%)"/><rect x="150" y="250" width="100" height="14" rx="7" fill="hsl(${h} 30% 82%)"/><text x="200" y="196" font-family="Arial" font-size="72" font-weight="700" text-anchor="middle" fill="hsl(${h} 25% 55%)">${esc((p.name || '?')[0])}</text></svg>`;
  return 'data:image/svg+xml,' + encodeURIComponent(svg);
}
const imgs = p => (p.images && p.images.filter(Boolean).length) ? p.images.filter(Boolean) : [];
const imgTag = (p, i = 0, alt = '') => `<img src="${esc(imgs(p)[i] || ph(p))}" data-ph="${esc(ph(p))}" alt="${esc(alt || p.name)}" loading="lazy" onerror="this.onerror=null;this.src=this.dataset.ph">`;
const sizes = p => (p.sizes || []).map(s => typeof s === 'object' ? s.label : s);
const disc = p => p.originalPrice > p.price ? Math.round((1 - p.price / p.originalPrice) * 100) : 0;
const stars = r => `<span class="stars" aria-hidden="true"><i style="width:${Math.max(0, Math.min(5, r)) * 20}%">★★★★★</i>★★★★★</span>`;
function stock(p) {
  const s = p.stock; if (s === undefined || s === null || s === '') return null;
  if (typeof s === 'number') return s <= 0 ? ['out', 'Out of stock'] : s <= 5 ? ['low', `Only ${s} left`] : ['ok', 'In stock'];
  const k = String(s).toLowerCase();
  return /out/.test(k) ? ['out', 'Out of stock'] : /low|few/.test(k) ? ['low', 'Only a few left'] : ['ok', 'In stock'];
}
const canBuy = p => !(stock(p) && stock(p)[0] === 'out');
const maxQty = p => typeof p.stock === 'number' ? Math.max(1, Math.min(10, p.stock)) : 10;
const priceHTML = p => `<div class="price">${money(p.price)}${p.originalPrice > p.price ? `<s>${money(p.originalPrice)}</s><em>${disc(p)}% off</em>` : ''}</div>`;
const rateHTML = p => p.rating ? `<div class="rate"><span class="badge">${Number(p.rating).toFixed(1)} ★</span>${stars(p.rating)}${p.reviewCount ? `<span>${p.reviewCount} ${p.reviewCount === 1 ? 'review' : 'reviews'}</span>` : ''}</div>` : '';

/* ---------- home ---------- */
function filtered() {
  const q = S.q.trim().toLowerCase();
  let l = P.filter(p => (S.cat === '__all' || p.category === S.cat) && (!q || [p.name, p.category, p.id, p.description].join(' ').toLowerCase().includes(q)));
  if (S.sort === 'pl') l.sort((a, b) => a.price - b.price); else if (S.sort === 'ph') l.sort((a, b) => b.price - a.price);
  else if (S.sort === 'r') l.sort((a, b) => (b.rating || 0) - (a.rating || 0)); else l.sort((a, b) => !!b.featured - !!a.featured);
  return l;
}
function renderHome() {
  const cats = ['__all', ...new Set(P.map(p => p.category).filter(Boolean))];
  $('chips').innerHTML = cats.map(c => `<button class="chip ${c === S.cat ? 'on' : ''}" data-cat="${esc(c)}">${c === '__all' ? 'All' : esc(c)}</button>`).join('');
  const l = filtered();
  $('count').textContent = `${l.length} ${l.length === 1 ? 'product' : 'products'}`;
  $('empty').hidden = l.length > 0;
  $('grid').innerHTML = l.map(p => `<article class="card"><a class="card-img" href="#/product/${encodeURIComponent(p.id)}" aria-label="${esc(p.name)}">${imgTag(p)}</a><div class="card-b"><small>${esc(p.category || '')}</small><h3><a href="#/product/${encodeURIComponent(p.id)}">${esc(p.name)}</a></h3>${rateHTML(p)}${priceHTML(p)}${canBuy(p) ? `<a class="btn primary" href="#/product/${encodeURIComponent(p.id)}">Buy now</a>` : '<button class="btn" disabled>Out of stock</button>'}</div></article>`).join('');
  $('hero-tiles').innerHTML = P.filter(p => p.featured).concat(P).slice(0, 3).map(p => `<a href="#/product/${encodeURIComponent(p.id)}">${imgTag(p)}</a>`).join('');
}

/* ---------- product page ---------- */
function renderProduct(id) {
  const p = byId(id); const v = $('view-product');
  if (!p) { v.innerHTML = '<a class="back" href="#/">← Back</a><h1>Product not found</h1>'; return; }
  S.size = ''; S.qty = 1;
  const st = stock(p), n = imgs(p).length || 1, sz = sizes(p);
  const specs = p.specifications ? Object.entries(p.specifications) : [];
  v.innerHTML = `<a class="back" href="#/">← All products</a><div class="pd">
  <div class="gal"><div class="thumbs">${Array.from({ length: n }, (_, i) => `<button class="${i ? '' : 'on'}" data-i="${i}" aria-label="View image ${i + 1}">${imgTag(p, i)}</button>`).join('')}</div><div class="main-img" id="main-img">${imgTag(p, 0)}</div></div>
  <div><small class="muted">${esc(p.category || '')}</small><h1>${esc(p.name)}</h1>${rateHTML(p)}${priceHTML(p)}<div class="pd-id">Product ID: ${esc(p.id)}</div>
  ${st ? `<div class="stock ${st[0]}">${st[1]}</div>` : ''}
  ${sz.length ? `<div class="sec"><h3>Select size</h3><div class="sizes" id="sizes">${sz.map(s => `<button type="button" class="size" data-s="${esc(s)}">${esc(s)}</button>`).join('')}</div><small class="err" id="size-err"></small></div>` : ''}
  <div class="sec"><h3>Quantity</h3><div class="qty"><button type="button" id="q-" aria-label="Decrease">−</button><span id="q">1</span><button type="button" id="q+" aria-label="Increase">+</button></div></div>
  <div class="acts"><button class="btn primary" id="buy" ${canBuy(p) ? '' : 'disabled'}>Buy now</button><button class="btn" id="add" ${canBuy(p) ? '' : 'disabled'}>Add to cart</button></div>
  ${(p.highlights || []).length ? `<div class="sec"><h3>Highlights</h3><ul class="hl">${p.highlights.map(h => `<li>${esc(h)}</li>`).join('')}</ul></div>` : ''}
  ${specs.length ? `<div class="sec"><h3>Specifications</h3><dl class="spec">${specs.map(([k, x]) => `<dt>${esc(k)}</dt><dd>${esc(x)}</dd>`).join('')}</dl></div>` : ''}
  ${p.description ? `<div class="sec"><h3>Description</h3><p>${esc(p.description)}</p></div>` : ''}
  ${(p.reviews || []).length ? `<div class="sec"><h3>Customer reviews</h3>${p.reviews.map(r => `<div class="rev"><b>${esc(r.name || 'Customer')}</b> ${r.rating ? stars(r.rating) : ''}<p>${esc(r.comment || '')}</p></div>`).join('')}</div>` : ''}
  </div></div>`;
  v.onclick = e => {
    const t = e.target.closest('button'); if (!t) return;
    if (t.dataset.i !== undefined) { $('main-img').innerHTML = imgTag(p, +t.dataset.i); v.querySelectorAll('.thumbs button').forEach(b => b.classList.toggle('on', b === t)); }
    else if (t.dataset.s !== undefined) { S.size = t.dataset.s; v.querySelectorAll('.size').forEach(b => b.classList.toggle('on', b === t)); $('size-err').textContent = ''; }
    else if (t.id === 'q-' || t.id === 'q+') { S.qty = Math.max(1, Math.min(maxQty(p), S.qty + (t.id === 'q+' ? 1 : -1))); $('q').textContent = S.qty; }
    else if (t.id === 'buy' || t.id === 'add') {
      if (sz.length && !S.size) { $('size-err').textContent = 'Please select a size.'; $('sizes').scrollIntoView({ block: 'center' }); return; }
      if (t.id === 'add') { addCart(p.id, S.size, S.qty); toast('Added to cart'); }
      else { S.items = [{ p, size: S.size, qty: S.qty }]; location.hash = '#/checkout'; }
    }
  };
}

/* ---------- cart ---------- */
function addCart(id, size, qty) {
  const ex = cart.find(i => i.id === id && i.size === size);
  if (ex) ex.qty = Math.min(10, ex.qty + qty); else cart.push({ id, size, qty });
  saveCart(); renderCart();
}
function renderCart() {
  const rows = cart.map((i, k) => ({ i, k, p: byId(i.id) })).filter(r => r.p);
  const total = rows.reduce((a, r) => a + r.p.price * r.i.qty, 0);
  $('cart-body').innerHTML = rows.length ? rows.map(({ i, k, p }) => `<div class="ci">${imgTag(p)}<div><a href="#/product/${encodeURIComponent(p.id)}">${esc(p.name)}</a>${i.size ? `<br><small class="muted">Size: ${esc(i.size)}</small>` : ''}<div>${money(p.price)}</div><div class="ci-r"><div class="qty"><button data-k="${k}" data-d="-1" aria-label="Decrease">−</button><span>${i.qty}</span><button data-k="${k}" data-d="1" aria-label="Increase">+</button></div><button class="link" data-rm="${k}">Remove</button></div></div></div>`).join('') + `<div class="row t"><span>Subtotal</span><span>${money(total)}</span></div><p class="muted">Delivery is calculated at checkout.</p><button class="btn primary wide" id="cart-go">Checkout</button>` : '<p class="muted">Your cart is empty.</p>';
}
const drawer = open => { $('drawer').hidden = $('scrim').hidden = !open; if (open) renderCart(); };

/* ---------- checkout ---------- */
const val = id => $(id).value.trim();
const phone = v => { const d = v.replace(/[\s-]/g, '').replace(/^(\+91|91|0)(?=\d{10}$)/, ''); return /^[6-9]\d{9}$/.test(d) ? d : null; };
const RULES = {
  name: v => v.length < 2 ? 'Enter your full name.' : '',
  phone: v => !v ? 'Enter your mobile number.' : phone(v) ? '' : 'Enter a valid 10-digit Indian mobile number.',
  alt: v => v && !phone(v) ? 'Enter a valid 10-digit mobile number or leave blank.' : '',
  email: v => v && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) ? 'Enter a valid email address.' : '',
  house: v => !v ? 'Enter your house number or building name.' : '',
  road: v => !v ? 'Enter your road, area or colony.' : '',
  pin: v => /^[1-9]\d{5}$/.test(v) ? '' : 'Enter a valid 6-digit pincode.',
  city: v => !v ? 'Enter your city.' : '',
  state: v => !v ? 'Select your state.' : '',
  upiref: v => C.requireUpiReference && getPay() === 'UPI' && !v ? 'Enter your UPI transaction reference.' : ''
};
const getPay = () => (document.querySelector('input[name=pay]:checked') || {}).value || '';
function totals() {
  const sub = S.items.reduce((a, i) => a + i.p.price * i.qty, 0);
  const save = S.items.reduce((a, i) => a + Math.max(0, (i.p.originalPrice || 0) - i.p.price) * i.qty, 0);
  const del = Math.max(0, ...S.items.map(i => Number.isFinite(i.p.deliveryCharge) ? i.p.deliveryCharge : (C.defaultDeliveryCharge || 0)));
  return { sub, save, del, total: sub + del };
}
function errors() { const e = {}; Object.keys(RULES).forEach(k => { const m = RULES[k](val(k)); if (m) e[k] = m; }); if (!getPay()) e.pay = 'Select a payment method.'; return e; }
function paintErrors() {
  const e = errors();
  Object.keys(RULES).forEach(k => { const f = $(k).closest('.f') || $(k).parentElement; const show = S.touched[k] && e[k]; f.classList.toggle('bad', !!show); const s = f.querySelector('small'); if (s) s.textContent = show ? e[k] : ''; });
  $('pay-err').textContent = S.touched.pay && e.pay ? e.pay : '';
  const n = Object.keys(e).length;
  $('go').disabled = n > 0 || S.items.length === 0;
  $('missing').textContent = n ? `Complete the required fields to continue (${n} remaining).` : '';
  return e;
}
function renderSummary() {
  const t = totals(), pay = getPay();
  $('summary').innerHTML = `<h2>Order summary</h2>${S.items.map(i => `<div class="line">${imgTag(i.p)}<div><b>${esc(i.p.name)}</b><small>ID: ${esc(i.p.id)}${i.size ? ' · Size: ' + esc(i.size) : ''}</small><small>Qty ${i.qty} × ${money(i.p.price)}</small></div><b>${money(i.p.price * i.qty)}</b></div>`).join('')}
  <div class="row"><span>Subtotal</span><span>${money(t.sub)}</span></div><div class="row"><span>Delivery</span><span>${t.del ? money(t.del) : 'Free'}</span></div>${t.save ? `<div class="row sv"><span>You save (included)</span><span>${money(t.save)}</span></div>` : ''}<div class="row t"><span>Total</span><span>${money(t.total)}</span></div>
  <div class="sum-meta">Payment: ${pay === 'COD' ? 'Cash on Delivery' : pay === 'UPI' ? 'UPI (verified manually)' : 'Not selected'}${val('city') || val('pin') ? `<br>Deliver to: ${esc([val('city'), val('pin')].filter(Boolean).join(' – '))}` : ''}</div>`;
  $('upi-amt').textContent = money(t.total);
}
function openCheckout() {
  if (!S.items.length) S.items = cart.map(i => ({ p: byId(i.id), size: i.size, qty: i.qty })).filter(i => i.p);
  if (!S.items.length) { location.hash = '#/'; return; }
  S.touched = {}; S.sent = false; $('go').classList.remove('loading'); $('go-label').textContent = 'Continue to WhatsApp';
  refresh();
}
const refresh = () => { renderSummary(); paintErrors(); };
function payUI() { const p = getPay(); $('pay-cod').hidden = p !== 'COD'; $('upi').hidden = p !== 'UPI'; $('upiref-opt').textContent = C.requireUpiReference ? '(required)' : '(optional)'; }

function message(ref) {
  const t = totals(), L = [], add = (k, v) => { if (v) L.push(`${k}: ${v}`); };
  L.push('NEW ORDER REQUEST', '', `Order Reference: ${ref}`, '', 'CUSTOMER DETAILS');
  add('Name', val('name')); add('Phone', phone(val('phone'))); add('Alternate Phone', val('alt') && phone(val('alt'))); add('Email', val('email'));
  L.push('', 'DELIVERY ADDRESS'); add('House/Building', val('house')); add('Road/Area', val('road')); add('Pincode', val('pin')); add('City', val('city')); add('State', val('state')); add('Landmark', val('land')); add('Instructions', val('ins'));
  L.push('', 'PRODUCT DETAILS');
  S.items.forEach((i, k) => { if (S.items.length > 1) L.push(`Item ${k + 1}:`); add('Product', i.p.name); add('Product ID', i.p.id); add('Size/Variant', i.size); add('Quantity', i.qty); add('Unit Price', money(i.p.price)); if (S.items.length > 1) add('Item Total', money(i.p.price * i.qty)); });
  add('Subtotal', money(t.sub)); add('Delivery', t.del ? money(t.del) : 'Free'); if (t.save) add('Discount (already applied)', money(t.save)); add('TOTAL', money(t.total));
  L.push('', 'PAYMENT DETAILS'); add('Method', getPay() === 'COD' ? 'Cash on Delivery' : 'UPI (to be verified by seller)'); add('UPI Reference', getPay() === 'UPI' && val('upiref'));
  L.push('', 'Please confirm product availability and delivery details.');
  return L.join('\n');
}
const waUrl = m => `https://wa.me/${String(C.whatsappNumber).replace(/\D/g, '')}?text=${encodeURIComponent(m)}`;
function submit(e) {
  e.preventDefault(); if ($('go').classList.contains('loading')) return;
  Object.keys(RULES).forEach(k => S.touched[k] = true); S.touched.pay = true;
  if (Object.keys(paintErrors()).length) { const b = document.querySelector('.f.bad'); if (b) b.scrollIntoView({ block: 'center' }); return; }
  $('go').classList.add('loading'); $('go').disabled = true; $('go-label').textContent = 'Opening WhatsApp…';
  const ref = (C.storeName.replace(/[^A-Za-z]/g, '').slice(0, 3).toUpperCase() || 'ORD') + '-' + new Date().toISOString().slice(2, 10).replace(/-/g, '') + '-' + Math.random().toString(36).slice(2, 6).toUpperCase();
  const url = waUrl(message(ref));
  try { sessionStorage.setItem('lastOrder', JSON.stringify({ ref, url })); } catch (x) {}
  const w = window.open(url, '_blank'); if (w) w.opener = null;
  setTimeout(() => { S.sent = true; showDone({ ref, url }); }, 600);
}
function showDone(o) { $('done-ref').textContent = o.ref; $('done-open').href = o.url; location.hash = '#/done'; }

/* ---------- routing ---------- */
function route() {
  const h = location.hash || '#/'; const v = ['home', 'product', 'checkout', 'done'];
  let name = 'home';
  if (h.startsWith('#/product/')) name = 'product'; else if (h === '#/checkout') name = 'checkout'; else if (h === '#/done') name = 'done';
  if (name === 'done' && !sessionStorage.getItem('lastOrder')) { location.hash = '#/'; return; }
  v.forEach(x => $('view-' + x).hidden = x !== name);
  if (name === 'product') renderProduct(decodeURIComponent(h.slice(10)));
  if (name === 'checkout') openCheckout();
  if (name === 'done') { const o = JSON.parse(sessionStorage.getItem('lastOrder')); $('done-ref').textContent = o.ref; $('done-open').href = o.url; }
  if (name === 'home') { renderHome(); if (h !== '#/' && $(h.slice(1))) $(h.slice(1)).scrollIntoView(); }
  if (name !== 'home' || h === '#/') window.scrollTo(0, 0);
  $('nav').classList.remove('open'); drawer(false);
}

/* ---------- init ---------- */
function init() {
  document.title = `${C.storeName} — Online Store`;
  if (!$('brand').querySelector('img')) { $('brand').textContent = C.storeName; }
  $('foot-name').textContent = `© ${new Date().getFullYear()} ${C.storeName}`;
  $('help-link').href = `https://wa.me/${String(C.whatsappNumber).replace(/\D/g, '')}`;
  $('state').insertAdjacentHTML('beforeend', STATES.map(s => `<option>${s}</option>`).join(''));
  if (C.upiQrImage) $('qr').src = C.upiQrImage;
  $('qr').onerror = function () { this.onerror = null; this.replaceWith(Object.assign(document.createElement('p'), { className: 'muted', textContent: 'QR code image not found. Add upi-qr.png next to index.html.' })); };
  if (C.upiId) { $('upi-id-row').hidden = false; $('upi-id').textContent = C.upiId; $('copy-upi').onclick = () => (navigator.clipboard ? navigator.clipboard.writeText(C.upiId) : Promise.reject()).then(() => toast('UPI ID copied'), () => toast('Select the UPI ID and copy it manually')); }
  saveCart();
  $('chips').onclick = e => { const b = e.target.closest('[data-cat]'); if (b) { S.cat = b.dataset.cat; renderHome(); } };
  document.querySelector('.nav').onclick = e => { const a = e.target.closest('[data-cat]'); if (a) { S.cat = '__all'; S.q = ''; $('search').value = ''; } };
  $('sort').onchange = e => { S.sort = e.target.value; renderHome(); };
  $('search').oninput = e => { S.q = e.target.value; if (location.hash.startsWith('#/') && location.hash !== '#/') location.hash = '#/'; else renderHome(); };
  $('search-form').onsubmit = e => { e.preventDefault(); $('shop-grid').scrollIntoView(); };
  $('clear').onclick = () => { S.q = ''; S.cat = '__all'; $('search').value = ''; renderHome(); };
  $('menu-btn').onclick = () => { const o = $('nav').classList.toggle('open'); $('menu-btn').setAttribute('aria-expanded', o); };
  $('cart-open').onclick = () => drawer(true); $('cart-close').onclick = $('scrim').onclick = () => drawer(false);
  $('drawer').onclick = e => {
    const b = e.target.closest('button'); if (!b) return;
    if (b.dataset.d) { const i = cart[b.dataset.k]; i.qty = Math.max(1, Math.min(10, i.qty + +b.dataset.d)); }
    else if (b.dataset.rm !== undefined) cart.splice(b.dataset.rm, 1);
    else if (b.id === 'cart-go') { S.items = []; drawer(false); if (location.hash === '#/checkout') openCheckout(); else location.hash = '#/checkout'; return; }
    saveCart(); renderCart();
  };
  const form = $('co-form');
  form.addEventListener('input', e => { if (e.target.id === 'pin') e.target.value = e.target.value.replace(/\D/g, '').slice(0, 6); S.touched[e.target.id] = S.touched[e.target.id] || e.target.matches('select'); refresh(); });
  form.addEventListener('focusout', e => { if (e.target.id) { S.touched[e.target.id] = true; paintErrors(); } });
  form.addEventListener('change', e => { if (e.target.name === 'pay') { S.touched.pay = true; payUI(); refresh(); } else if (e.target.id) { S.touched[e.target.id] = true; refresh(); } });
  form.onsubmit = submit;
  $('co-back').onclick = e => { if (S.items.length === 1 && cart.length === 0 || S.items.length === 1) { e.preventDefault(); history.back(); } };
  $('done-edit').onclick = () => { location.hash = '#/checkout'; };
  $('done-home').onclick = () => { try { sessionStorage.removeItem('lastOrder'); } catch (x) {} S.items = []; form.reset(); payUI(); location.hash = '#/'; };
  window.addEventListener('hashchange', route);
  window.addEventListener('pageshow', () => { $('go').classList.remove('loading'); });
  payUI(); route();
}
document.addEventListener('DOMContentLoaded', init);
})();