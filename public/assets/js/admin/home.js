/* admin/home.js: admin/index.html. Counts, things to do, and two small charts.
   API: GET /admin/stats */
A.boot('home', function (app, me) {
  'use strict';
  var el = A.el;

  app.appendChild(A.head('Hello, ' + (me.user.first_name || 'Admin'), 'Here is what is happening on Campus Platform.'));
  var body = el('div');
  app.appendChild(body);
  UI.loading(body);

  API.get('/admin/stats').then(function (s) {   // counts and chart data from the server
    A.clear(body);
    var c = s.counts;

    // One number tile that links to the matching page
    function tile(href, icon, value, label, sub, black) {
      return el('a', { class: 'tile', href: href },
        el('span', { class: 'tile-icon' + (black ? ' black' : '') }, A.icon(icon)),
        el('span', { class: 'tile-body' },
          el('span', { class: 'tile-value', text: String(value) }),
          el('span', { class: 'tile-label', text: label }),
          sub ? el('span', { class: 'tile-sub', text: sub }) : null));
    }
    body.appendChild(el('div', { class: 'a-tiles' },
      tile('users.html', 'user', c.users, 'Users', c.users_suspended + ' suspended', true),
      tile('vendors.html?status=approved', 'store', c.vendors_approved, 'Active vendors', c.vendors_pending + ' waiting for review'),
      tile('activity.html?view=orders', 'bag', c.orders_today, 'Orders today', c.orders_active + ' in progress · ' + c.orders + ' all time', true),
      tile('activity.html?view=bookings', 'clock', c.bookings_upcoming, 'Upcoming bookings', c.bookings + ' all time')
    ));

    // Things that need an admin
    // Red bar when something needs the admin, green when all done
    function todo(href, n, one, many, doneText) {
      return n > 0
        ? el('a', { href: href }, A.icon('alert'), el('span', { text: n + ' ' + (n === 1 ? one : many) }), A.icon('arrow-right'))
        : el('a', { href: href, class: 'a-done' }, A.icon('check-circle'), el('span', { text: doneText }), A.icon('arrow-right'));
    }
    body.appendChild(el('div', { class: 'a-todo' },
      todo('vendors.html?status=pending', c.vendors_pending, 'vendor request to review', 'vendor requests to review', 'No vendor requests waiting'),
      todo('reports.html?status=open', c.open_reports, 'reported product to check', 'reported products to check', 'No open reports')
    ));

    // Orders per day: 14 columns
    var days = s.orders_per_day || [];
    var max = Math.max.apply(null, days.map(function (d) { return d.total; }).concat([1]));   // biggest day (at least 1, so we never divide by 0)
    var cols = el('div', { class: 'a-cols', role: 'img', 'aria-label': 'Orders per day for the last 14 days' });
    days.forEach(function (d, i) {
      var dt = new Date(d.date + 'T00:00:00');
      var isToday = i === days.length - 1;
      var bar = el('div', { class: 'bar', title: d.total + ' orders' });
      bar.style.height = Math.round((d.total / max) * 100) + '%';   // bar height as a % of the biggest day
      cols.appendChild(el('div', { class: 'a-col' + (isToday ? ' today' : '') },
        el('span', { class: 'v', text: d.total ? String(d.total) : '' }), bar,
        el('span', { class: 'd', text: isToday ? 'Today' : dt.toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) })));
    });
    var total14 = days.reduce(function (a, d) { return a + d.total; }, 0);   // reduce adds up all 14 days

    // Bookings per service: sideways bars
    var svc = s.bookings_per_service || [];
    var smax = Math.max.apply(null, svc.map(function (x) { return x.total; }).concat([1]));
    var hbars = el('div', { class: 'a-hbars' });
    if (!svc.length) hbars.appendChild(el('p', { class: 'muted', text: 'No services yet.' }));
    svc.forEach(function (x) {
      var fill = el('div', { class: 'fill' });
      fill.style.width = Math.round((x.total / smax) * 100) + '%';
      hbars.appendChild(el('div', { class: 'a-hbar' },
        el('div', { class: 'top' }, el('span', { text: x.name }), el('span', { text: String(x.total) })),
        el('div', { class: 'track' }, fill)));
    });

    body.appendChild(el('div', { class: 'a-charts' },
      el('div', { class: 'card-box' },
        el('div', { class: 'row between' }, el('h3', { text: 'Orders, last 14 days' }), el('span', { class: 'badge', text: total14 + ' orders' })),
        cols),
      el('div', { class: 'card-box' },
        el('h3', { text: 'Bookings by service' }),
        el('p', { class: 'muted small', text: 'All bookings ever made' }),
        hbars)
    ));
  }, function (err) {
    UI.empty(body, 'Could not load the numbers', err.message);
  });
});
