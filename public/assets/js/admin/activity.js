/* admin/activity.js: admin/activity.html. Read-only list of orders and bookings.
   API: GET /admin/orders?status=received|preparing|ready|completed|cancelled|all&page=
        GET /admin/bookings?status=confirmed|cancelled|completed|no_show|all&page=
   Privacy: buyers and students come back as short names ("Kofi O.") and the
   server never sends counselling notes. Nothing here can be changed. */
A.boot('activity', function (app) {
  'use strict';
  var el = A.el;
  var p = A.params();
  var view = p.view === 'bookings' ? 'bookings' : 'orders';
  var status = p.status || 'all';
  var page = +p.page || 1;

  app.appendChild(A.head('Orders and bookings', 'A read-only view of what is happening across the marketplace and campus resources.'));
  var switchBox = el('div', { class: 'row wrap', style: 'margin-bottom:16px' });
  var tabsBox = el('div'), out = el('div');
  app.appendChild(switchBox);
  app.appendChild(tabsBox);
  app.appendChild(out);

  var STATUSES = {
    orders: [['all', 'All'], ['received', 'Received'], ['preparing', 'Preparing'], ['ready', 'Ready'], ['completed', 'Completed'], ['cancelled', 'Cancelled']],
    bookings: [['all', 'All'], ['confirmed', 'Confirmed'], ['completed', 'Completed'], ['cancelled', 'Cancelled'], ['no_show', 'No-show']]
  };

  // Two buttons: Marketplace orders / Resource bookings
  function drawSwitch() {
    A.clear(switchBox);
    [['orders', 'Marketplace orders', 'bag'], ['bookings', 'Resource bookings', 'clock']].forEach(function (v) {
      switchBox.appendChild(el('button', {
        class: 'btn sm ' + (v[0] === view ? 'primary' : 'ghost'), type: 'button', 'aria-pressed': v[0] === view ? 'true' : 'false',
        on: { click: function () { if (view !== v[0]) { view = v[0]; status = 'all'; page = 1; load(); } } }
      }, A.icon(v[2]), v[1]));
    });
  }

  var COLS = {
    orders: [
      { label: 'Order', cell: function (o) { return el('div', null, el('strong', { text: '#' + o.id }), el('span', { class: 'muted', text: A.date(o.placed_at, true) })); } },
      { label: 'Items', cell: function (o) { return el('div', null, el('strong', { text: o.summary || '—' }), o.item_count > 1 ? el('span', { class: 'muted', text: '+ ' + (o.item_count - 1) + ' more' }) : null); } },
      { label: 'Vendor', cell: function (o) { return o.vendor; } },
      { label: 'Buyer', cell: function (o) { return el('div', null, el('strong', { text: o.buyer }), el('span', { class: 'muted', text: o.buyer_type === 'ashesi' ? 'Ashesi' : 'Guest' })); } },
      { label: 'Type', cell: function (o) { return A.cap(o.fulfilment); } },
      { label: 'Total', cls: 'num', cell: function (o) { return A.money(o.total); } },
      { label: 'Status', cell: function (o) { return A.badge(o.status); } }
    ],
    bookings: [
      { label: 'When', cell: function (b) { return el('div', null, el('strong', { text: A.date(b.date) }), el('span', { class: 'muted', text: b.start + '–' + b.end })); } },
      { label: 'Service', cell: function (b) { return b.service; } },
      { label: 'Provider', cell: function (b) { return b.provider; } },
      { label: 'Student', cell: function (b) { return b.student; } },
      { label: 'Booked on', cell: function (b) { return A.date(b.booked_at, true); } },
      { label: 'Status', cell: function (b) { return A.badge(b.status); } }
    ]
  };

  // Get one page of orders or bookings (read-only) and draw the table
  function load() {
    A.setParams({ view: view === 'orders' ? '' : view, status: status === 'all' ? '' : status, page: page > 1 ? page : '' });
    drawSwitch();
    UI.loading(out);
    API.get('/admin/' + view, { status: status, page: page }, { full: true }).then(function (res) {   // view is 'orders' or 'bookings'
      var n = (res.meta && res.meta.counts) || {};
      A.clear(tabsBox).appendChild(A.tabs(STATUSES[view].map(function (s) {
        return { key: s[0], label: s[1], count: n[s[0]] || 0 };
      }), status, function (k) { status = k; page = 1; load(); }));

      A.clear(out);
      if (!res.data.length) { UI.empty(out, view === 'orders' ? 'No orders here' : 'No bookings here', 'Try another tab.'); return; }
      out.appendChild(A.table(COLS[view], res.data));
      var pg = A.pager(res.meta, function (x) { page = x; load(); window.scrollTo(0, 0); });
      if (pg) out.appendChild(pg);
    }, function (err) { UI.empty(out, 'Could not load ' + view, err.message); });
  }

  load();
});
