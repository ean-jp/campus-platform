/* ==========================================================================
   admin/common.js: shared code for every admin page (Person 2).
   Load AFTER ui.js and api.js:
     <script src="../assets/js/ui.js"></script>
     <script src="../assets/js/api.js"></script>
     <script src="../assets/js/admin/common.js"></script>
     <script src="../assets/js/admin/<page>.js"></script>

   What it does:
     - admin pages always use the real PHP API (never the mock JSON)
     - A.boot() asks GET /admin/me who is logged in. Not logged in -> login page.
       Logged in but not an admin -> "Admin access only" message. Admin -> it
       saves the CSRF token for api.js, draws the header and runs the page.
     - small helpers (el, tabs, table, pager, confirm box, form box) that build
       the page with textContent only, never innerHTML with data.
   ========================================================================== */
(function (global) {
  'use strict';

  // ---- 1. Admin pages talk to the real backend ----
  API.config.mock = false;
  document.addEventListener('DOMContentLoaded', function () {
    Array.prototype.forEach.call(document.body.children, function (n) {
      if (n.textContent === 'MOCK DATA' && n.getAttribute('aria-hidden') === 'true') n.remove();
    });
  });

  var ROOT = API.config.base.replace(/api\/v1\/?$/, '');
  var A = { root: ROOT, me: null };

  // ---- 2. Building elements safely ----
  // Build an element safely: el('a', { href: 'x.html', text: 'Open' }, child). textContent only, never innerHTML (stops XSS).
  function el(tag, props) {
    var n = document.createElement(tag);
    Object.keys(props || {}).forEach(function (k) {
      var v = props[k];
      if (v === undefined || v === null || v === false) return;
      if (k === 'class') n.className = v;
      else if (k === 'text') n.textContent = v;
      else if (k === 'on') Object.keys(v).forEach(function (e) { n.addEventListener(e, v[e]); });
      else n.setAttribute(k, v === true ? '' : v);
    });
    for (var i = 2; i < arguments.length; i++) add(n, arguments[i]);
    return n;
  }
  function add(parent, c) {
    if (c === undefined || c === null || c === false) return;
    if (Array.isArray(c)) c.forEach(function (x) { add(parent, x); });
    else parent.appendChild(c.nodeType ? c : document.createTextNode(String(c)));
  }
  A.el = el;
  A.clear = function (n) { while (n.firstChild) n.removeChild(n.firstChild); return n; };
  A.icon = function (name) { return el('i', { class: 'ic ic-' + name, 'aria-hidden': 'true' }); };

  // ---- 3. Formatting ----
  A.money = function (n) { return 'GH₵ ' + Number(n || 0).toFixed(2); };   // 12.5 -> 'GH₵ 12.50'
  A.date = function (iso, withTime) {
    if (!iso) return '—';
    var d = new Date(String(iso).replace(' ', 'T'));
    if (isNaN(d)) return iso;
    var o = { day: 'numeric', month: 'short', year: 'numeric' };
    if (withTime) { o.hour = '2-digit'; o.minute = '2-digit'; }
    return d.toLocaleString('en-GB', o);
  };
  A.imgSrc = function (p) { return p ? ROOT + String(p).replace(/^\/+/, '') : ROOT + 'assets/images/placeholder.svg'; };
  A.params = function () {
    var out = {};
    new URLSearchParams(location.search).forEach(function (v, k) { out[k] = v; });
    return out;
  };
  // Change the address bar (?status=pending) without reloading, so refresh keeps the tab.
  A.setParams = function (p) {   // update ?status=... in the address without reloading (history.replaceState)
    var q = new URLSearchParams();
    Object.keys(p).forEach(function (k) { if (p[k] !== '' && p[k] !== null && p[k] !== undefined) q.set(k, p[k]); });
    history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q : ''));
  };
  A.cap = function (s) { s = String(s || '').replace(/_/g, ' '); return s.charAt(0).toUpperCase() + s.slice(1); };

  // Coloured status pill. Unknown words get the grey pill.
  var TONE = {
    pending: 'warn', approved: 'ok', rejected: 'danger', suspended: 'danger',
    active: 'ok', inactive: '', open: 'warn', dismissed: '', item_hidden: 'info', item_removed: 'danger',
    received: 'dark', preparing: 'warn', ready: 'ok', completed: 'ok', cancelled: 'danger',
    confirmed: 'info', no_show: 'danger'
  };
  var LABEL = { item_hidden: 'Product hidden', item_removed: 'Product removed', no_show: 'No-show' };
  A.badge = function (status, text) {
    return el('span', { class: 'badge ' + (TONE[status] || ''), text: text || LABEL[status] || A.cap(status) });
  };

  // ---- 4. Header ----
  var NAV = [
    { key: 'home',       href: 'index.html',      label: 'Overview',   icon: 'chart' },
    { key: 'vendors',    href: 'vendors.html',    label: 'Vendors',    icon: 'store',   count: 'pending_vendors' },
    { key: 'users',      href: 'users.html',      label: 'Users',      icon: 'user' },
    { key: 'reports',    href: 'reports.html',    label: 'Reports',    icon: 'alert',   count: 'open_reports' },
    { key: 'categories', href: 'categories.html', label: 'Categories', icon: 'tag' },
    { key: 'services',   href: 'services.html',   label: 'Resources',  icon: 'clock' },
    { key: 'activity',   href: 'activity.html',   label: 'Activity',   icon: 'receipt' }
  ];

  // One menu link; adds the red count (e.g. pending vendors) when there is one
  function navLink(n, page, me) {
    var a = el('a', { href: ROOT + 'admin/' + n.href, 'aria-current': n.key === page ? 'page' : null },
      A.icon(n.icon), el('span', { text: n.label }));
    var c = n.count && me ? me[n.count] : 0;
    if (c > 0) a.appendChild(el('span', { class: 'count', text: c > 99 ? '99+' : String(c), 'aria-label': c + ' waiting' }));
    return a;
  }

  // Draw the admin header and the phone menu strip
  function header(page, me) {
    var h = el('header', { class: 'site-header a-header' },
      el('div', { class: 'bar' },
        el('a', { class: 'logo', href: ROOT + 'admin/index.html' },
          el('img', { src: ROOT + 'assets/images/ashesi-logo.png', alt: '' }),
          el('span', null, 'Campus ', el('b', { text: 'Admin' }))),
        el('nav', { class: 'nav-links', 'aria-label': 'Admin' }, NAV.map(function (n) { return navLink(n, page, me); })),
        el('span', { class: 'nav-spacer' }),
        me ? el('span', { class: 'a-avatar', title: me.user.name, text: me.user.initials || '?' }) : null,
        me ? el('button', { class: 'icon-btn', type: 'button', title: 'Log out', 'aria-label': 'Log out', on: { click: logout } }, A.icon('logout')) : null
      ),
      // phones: the same links in a strip you can swipe sideways
      me ? el('nav', { class: 'a-subnav', 'aria-label': 'Admin (mobile)' }, NAV.map(function (n) { return navLink(n, page, me); })) : null
    );
    document.body.insertBefore(h, document.body.firstChild);
    // phones: slide the strip so the current page's link is visible
    var cur = h.querySelector('.a-subnav [aria-current="page"]');
    if (cur) cur.parentNode.scrollLeft = cur.offsetLeft - 12;
  }

  // POST /auth/logout, then go to the login page
  function logout() {
    API.post('/auth/logout', {}, { silent: true, noRedirect: true }).catch(function () {}).then(function () {
      location.href = API.config.loginUrl;
    });
  }

  // ---- 5. Start a page ----
  // A.boot('vendors', function (app, me) { ... })
  A.boot = function (page, run) {
    var app = document.getElementById('app');
    UI.loading(app);
    API.get('/admin/me', null, { silent: true, noRedirect: true }).then(function (me) {   // the server checks the admin role; this page only reacts to its answer
      A.me = me;
      var meta = document.querySelector('meta[name="csrf-token"]');
      if (!meta) { meta = el('meta', { name: 'csrf-token' }); document.head.appendChild(meta); }
      meta.setAttribute('content', me.csrf_token || '');
      header(page, me);
      A.clear(app);
      return run(app, me);
    }, function (err) {
      if (err.status === 401) {   // not logged in
        location.href = API.config.loginUrl + '?next=' + encodeURIComponent(location.pathname + location.search);
        return;
      }
      header(page, null);
      if (err.status === 403) {   // logged in but not an admin
        UI.empty(app, 'Admin access only', 'This area is for campus platform admins. Your account does not have admin rights.',
          { href: ROOT + 'shop/index.html', label: 'Go to the shop' });
      } else {
        UI.empty(app, 'Could not load this page', err.message || 'Please check your connection and try again.');
      }
    });
  };

  // Ask /admin/me again and refresh the red counts in the header (after approving etc.)
  A.refreshCounts = function () {
    return API.get('/admin/me', null, { silent: true, noRedirect: true }).then(function (me) {
      A.me = me;
      NAV.forEach(function (n) {
        if (!n.count) return;
        document.querySelectorAll('a[href$="admin/' + n.href + '"]').forEach(function (a) {
          var old = a.querySelector('.count'); if (old) old.remove();
          var c = me[n.count];
          if (c > 0) a.appendChild(el('span', { class: 'count', text: c > 99 ? '99+' : String(c) }));
        });
      });
    }, function () {});
  };

  // ---- 6. Page title block ----
  A.head = function (title, text, right) {
    return el('div', { class: 'page-head' },
      el('div', null, el('h1', { text: title }), text ? el('p', { text: text }) : null),
      right || null);
  };

  // ---- 7. Filter tabs with counts ----
  // A.tabs([{key:'pending', label:'Pending', count:3}], 'pending', function (key) {...})
  A.tabs = function (items, current, onPick) {
    var wrap = el('div', { class: 'tabs a-tabs', role: 'tablist' });
    items.forEach(function (t) {
      wrap.appendChild(el('button', {
        class: 'tab', type: 'button', role: 'tab',
        'aria-current': t.key === current ? 'true' : null,
        'aria-selected': t.key === current ? 'true' : 'false',
        on: { click: function () { onPick(t.key); } }
      }, t.label, t.count !== undefined ? el('span', { class: 'a-tab-n', text: String(t.count) }) : null));
    });
    return wrap;
  };

  // ---- 8. Table that turns into cards on phones ----
  // cols: [{label:'Name', cell: function (row) { return text or node }, cls:'num'}]
  A.table = function (cols, rows) {
    var thead = el('thead', null, el('tr', null, cols.map(function (c) { return el('th', { scope: 'col', class: c.cls, text: c.label }); })));
    var tbody = el('tbody', null, rows.map(function (r) {
      return el('tr', null, cols.map(function (c) {
        var v = c.cell(r);
        return el('td', { class: c.cls, 'data-label': c.label }, v === '' || v === null || v === undefined ? '—' : v);
      }));
    }));
    return el('div', { class: 'a-table-wrap card-box' }, el('table', { class: 'a-table' }, thead, tbody));
  };

  // ---- 9. Page buttons (uses meta.page / meta.total_pages from the API) ----
  A.pager = function (meta, onPage) {
    if (!meta || !meta.total_pages || meta.total_pages <= 1) return null;
    return el('div', { class: 'a-pager' },
      el('button', { class: 'btn ghost sm', type: 'button', disabled: meta.page <= 1, on: { click: function () { onPage(meta.page - 1); } } }, 'Previous'),
      el('span', { class: 'muted small', text: 'Page ' + meta.page + ' of ' + meta.total_pages + ' · ' + meta.total + ' total' }),
      el('button', { class: 'btn ghost sm', type: 'button', disabled: meta.page >= meta.total_pages, on: { click: function () { onPage(meta.page + 1); } } }, 'Next')
    );
  };

  // ---- 10. Pop-up boxes ----
  // Show a pop-up; Escape or clicking outside closes it, then focus goes back where it was (accessibility)
  function openModal(box) {
    var last = document.activeElement;
    var back = el('div', { class: 'modal-backdrop' }, box);
    function close() { back.remove(); document.removeEventListener('keydown', onKey); if (last && last.focus) last.focus(); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    back.addEventListener('click', function (e) { if (e.target === back) close(); });
    document.addEventListener('keydown', onKey);
    document.body.appendChild(back);
    var first = box.querySelector('input, select, textarea, button.primary, button.danger');
    if (first) first.focus();
    return close;
  }

  // A.confirm({title, text, ok:'Approve', danger:true}) -> Promise<true|false>
  A.confirm = function (o) {
    return new Promise(function (resolve) {   // resolves true (OK) or false (Cancel)
      var close;
      var okBtn = el('button', { class: 'btn ' + (o.danger ? 'danger' : 'primary'), type: 'button', text: o.ok || 'Yes',
        on: { click: function () { close(); resolve(true); } } });
      var box = el('div', { class: 'modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': o.title },
        el('h3', { text: o.title }),
        o.text ? el('p', { class: 'muted', text: o.text }) : null,
        el('div', { class: 'actions' },
          el('button', { class: 'btn ghost', type: 'button', text: 'Cancel', on: { click: function () { close(); resolve(false); } } }),
          okBtn));
      close = openModal(box);
      okBtn.focus();
    });
  };

  // A.formBox({title, ok:'Save', fields:[{name,label,type,value,hint,options:[[value,label]],max}], save: function (data) { return promise }})
  // Shows the server's field errors under the right box. Closes when save() works.
  A.formBox = function (o) {
    var form = el('form', { class: 'modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': o.title, novalidate: true },
      el('h3', { text: o.title }));
    o.fields.forEach(function (f) {
      var id = 'f-' + f.name, input;
      if (f.type === 'select') {
        input = el('select', { class: 'select', id: id, name: f.name },
          f.options.map(function (op) { return el('option', { value: op[0], text: op[1], selected: String(op[0]) === String(f.value) }); }));
      } else if (f.type === 'textarea') {
        input = el('textarea', { class: 'textarea', id: id, name: f.name, rows: 3, maxlength: f.max });
        input.value = f.value || '';
      } else {
        input = el('input', { class: 'input', id: id, name: f.name, type: f.type || 'text', maxlength: f.max, min: f.min, max: f.type === 'number' ? f.maxNum : null, placeholder: f.placeholder });
        input.value = f.value === undefined || f.value === null ? '' : f.value;
      }
      form.appendChild(el('div', { class: 'field' },
        el('label', { for: id, text: f.label }), input,
        f.hint ? el('span', { class: 'hint', text: f.hint }) : null,
        el('span', { class: 'error' })));
    });
    var okBtn = el('button', { class: 'btn primary', type: 'submit', text: o.ok || 'Save' });
    var close;
    form.appendChild(el('div', { class: 'actions' },
      el('button', { class: 'btn ghost', type: 'button', text: 'Cancel', on: { click: function () { close(); } } }), okBtn));
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      UI.fieldErrors(form, null);
      UI.run(okBtn, function () { return o.save(API.formToJson(form)); }, 'Saving…').then(function () {   // save() sends the form; field errors from the server appear under the boxes
        close();
      }, function (err) {
        if (err && err.fields) UI.fieldErrors(form, err.fields);
      });
    });
    close = openModal(form);
  };

  // Field errors come back as a 422 toast too; on forms we show them under the boxes instead.
  A.quiet = { silent: true };
  A.toastUnlessFields = function (err) {
    if (!err || !err.fields) UI.error((err && err.message) || 'Something went wrong.');
    throw err;
  };

  global.A = A;
})(window);
