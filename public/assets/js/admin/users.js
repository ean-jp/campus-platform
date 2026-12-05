/* admin/users.js: admin/users.html. Search users and suspend or re-activate them.
   API: GET  /admin/users?q=&status=active|suspended&type=ashesi|guest&page=
        POST /admin/users/{id}/status  { status: active | suspended }
   A suspended user is logged out on their next click. Admins can't be suspended here. */
A.boot('users', function (app) {
  'use strict';
  var el = A.el;
  var p = A.params();
  var state = { q: p.q || '', status: p.status || '', type: p.type || '', page: +p.page || 1 };

  app.appendChild(A.head('Users', 'Everyone with an account. Suspending someone logs them out straight away.'));

  var search = el('input', { type: 'search', name: 'q', placeholder: 'Search by name or email', 'aria-label': 'Search users', value: state.q });
  var type = el('select', { class: 'select', 'aria-label': 'Account type' },
    [['', 'All accounts'], ['ashesi', 'Ashesi'], ['guest', 'Guest']].map(function (o) {
      return el('option', { value: o[0], text: o[1], selected: o[0] === state.type });
    }));
  var form = el('form', { class: 'a-toolbar', role: 'search' },
    el('label', { class: 'search' }, A.icon('search'), search,
      el('button', { class: 'btn primary sm', type: 'submit', text: 'Search' })),
    type);
  form.addEventListener('submit', function (e) { e.preventDefault(); state.q = search.value.trim(); state.page = 1; load(); });   // search without reloading the page
  type.addEventListener('change', function () { state.type = type.value; state.page = 1; load(); });
  app.appendChild(form);

  var tabsBox = el('div'), out = el('div');
  app.appendChild(tabsBox);
  app.appendChild(out);

  // Get one page of users with the current search and filters
  function load() {
    A.setParams({ q: state.q, status: state.status, type: state.type, page: state.page > 1 ? state.page : '' });
    UI.loading(out);
    API.get('/admin/users', state, { full: true }).then(function (res) {
      var n = (res.meta && res.meta.counts) || {};
      A.clear(tabsBox).appendChild(A.tabs([
        { key: '', label: 'All', count: n.all },
        { key: 'active', label: 'Active', count: n.active },
        { key: 'suspended', label: 'Suspended', count: n.suspended }
      ], state.status, function (k) { state.status = k; state.page = 1; load(); }));

      A.clear(out);
      if (!res.data.length) { UI.empty(out, 'No users found', state.q ? 'Try a different name or email.' : ''); return; }

      out.appendChild(A.table([
        { label: 'Name', cell: function (u) { return el('div', null, el('strong', { text: u.name }), el('span', { class: 'muted', text: u.email })); } },
        { label: 'Account', cell: function (u) {
          return el('div', { class: 'a-tags' },
            el('span', { class: 'badge ' + (u.account_type === 'ashesi' ? 'dark' : ''), text: u.account_type === 'ashesi' ? 'Ashesi' : 'Guest' }),
            u.is_admin ? el('span', { class: 'badge danger', text: 'Admin' }) : null,
            u.vendor_status ? A.badge(u.vendor_status, 'Vendor · ' + A.cap(u.vendor_status).toLowerCase()) : null,
            u.is_provider ? el('span', { class: 'badge info', text: 'Provider' }) : null,
            u.verified ? null : el('span', { class: 'badge warn', text: 'Email not verified' }));
        } },
        { label: 'Joined', cell: function (u) { return A.date(u.joined_at); } },
        { label: 'Status', cell: function (u) { return A.badge(u.status); } },
        { label: 'Action', cls: 'act', cell: function (u) {
          if (u.is_admin || (A.me && A.me.user && u.id === A.me.user.id)) return el('span', { class: 'muted small', text: 'Admin' });
          return u.status === 'suspended'
            ? el('button', { class: 'btn primary sm', type: 'button', text: 'Re-activate', on: { click: function (e) { setStatus(u, 'active', e.currentTarget); } } })
            : el('button', { class: 'btn ghost sm', type: 'button', text: 'Suspend', on: { click: function (e) { setStatus(u, 'suspended', e.currentTarget); } } });
        } }
      ], res.data));
      var pg = A.pager(res.meta, function (n) { state.page = n; load(); window.scrollTo(0, 0); });
      if (pg) out.appendChild(pg);
    }, function (err) { UI.empty(out, 'Could not load users', err.message); });
  }

  // Suspend or re-activate (after "Are you sure?")
  function setStatus(u, to, btn) {
    var ask = to === 'suspended'
      ? { title: 'Suspend ' + u.name + '?', text: 'They will be logged out and can\'t sign in until you re-activate them.', ok: 'Suspend', danger: true }
      : { title: 'Re-activate ' + u.name + '?', text: 'They will be able to sign in again.', ok: 'Re-activate' };
    A.confirm(ask).then(function (yes) {
      if (!yes) return;
      UI.run(btn, function () { return API.post('/admin/users/' + u.id + '/status', { status: to }); }, 'Saving…')
        .then(function () { UI.success(u.name + (to === 'suspended' ? ' is suspended.' : ' can sign in again.')); load(); }, function () {});
    });
  }

  load();
});
