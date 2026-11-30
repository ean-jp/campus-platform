/* Homepage (FR2): intermediary hub routing users to Marketplace or Campus Resources. */
Shop.boot('home', function (app) {
  var el = Shop.el, user = Shop.user;
  var first = user && user.full_name ? user.full_name.split(' ')[0] : null;

  return Promise.all([
    user ? API.get('/orders', { per_page: 3 }, { silent: true, noRedirect: true }).catch(function () { return []; }) : [],
    Shop.isAshesi() ? API.get('/resources/bookings', null, { silent: true, noRedirect: true }).catch(function () { return null; }) : null
  ]).then(function (r) {
    var orders = r[0] || [];
    var bookingData = r[1];
    var upcoming = bookingData && Array.isArray(bookingData.upcoming) ? bookingData.upcoming : [];
    var next = upcoming[0];
    Shop.clear(app);

    // hero
    app.appendChild(el('section', { class: 'hero shop-hero' },
      el('span', { class: 'pill' }, Shop.icon('shield'), user ? 'Welcome back' : 'Ashesi Campus Platform'),
      el('h1', { class: 'display' }, first ? 'Hi ' + first + '. ' : 'Everything on campus. ', el('span', { class: 'text-red', text: first ? 'Where would you like to go?' : 'One place.' })),
      el('p', { class: 'lead', text: 'Shop from student and local vendors, or book campus support services from one place.' }),
      el('div', { class: 'hero-actions' },
        el('a', { class: 'btn primary', href: Shop.url('browse.html') }, Shop.icon('bag'), 'Open Marketplace'),
        user && user.role === 'vendor' ? el('a', { class: 'btn soft', href: Shop.root + 'vendor/index.html' }, Shop.icon('store'), 'Vendor Portal') : null,
        Shop.isAshesi() ? el('a', { class: 'btn soft', href: Shop.resourcesUrl }, Shop.icon('clock'), 'Campus Resources') : null,
        !user ? el('a', { class: 'btn ghost', href: Shop.root + 'login.html' }, 'Sign in') : null))
    );

    // guest prompt (FR2.2)
    if (Shop.isGuest()) {
      app.appendChild(el('div', { class: 'alert info', style: 'margin-top:32px' }, Shop.icon('alert'),
        el('span', null, 'Have an Ashesi email? ', el('a', { href: Shop.linkEmailUrl, text: 'Link it to unlock Campus Resources.' }))));
    }

    // destination hub cards: Marketplace + Campus Resources + Vendor Portal
    var hubCards = [
      el('a', { class: 'tile', href: Shop.url('browse.html') },
        el('span', { class: 'tile-icon' }, Shop.icon('bag')),
        el('span', { class: 'tile-body' },
          el('span', { class: 'tile-value', text: 'Marketplace' }),
          el('span', { class: 'tile-label', text: 'Browse food, snacks, books, electronics & track your orders' })),
        Shop.icon('arrow-right'))
    ];

    if (user && user.role === 'vendor') {
      hubCards.push(
        el('a', { class: 'tile', href: Shop.root + 'vendor/index.html' },
          el('span', { class: 'tile-icon' }, Shop.icon('store')),
          el('span', { class: 'tile-body' },
            el('span', { class: 'tile-value', text: 'Vendor Portal' }),
            el('span', { class: 'tile-label', text: 'Manage products, incoming orders, and view sales performance' })),
          Shop.icon('arrow-right'))
      );
    } else if (user) {
      hubCards.push(
        el('a', { class: 'tile', href: Shop.root + 'vendor/apply.html' },
          el('span', { class: 'tile-icon' }, Shop.icon('store')),
          el('span', { class: 'tile-body' },
            el('span', { class: 'tile-value', text: 'Sell on Campus' }),
            el('span', { class: 'tile-label', text: 'Apply to become an approved student or local vendor' })),
          Shop.icon('arrow-right'))
      );
    }

    if (Shop.isAshesi()) {
      var nextText = next && next.slot_date
        ? 'Next booking: ' + next.slot_date + (next.start_time ? ' at ' + String(next.start_time).slice(0, 5) : '')
        : 'Book academic advising, counselling, peer tutoring & career services';
      hubCards.push(
        el('a', { class: 'tile', href: Shop.resourcesUrl },
          el('span', { class: 'tile-icon black' }, Shop.icon('clock')),
          el('span', { class: 'tile-body' },
            el('span', { class: 'tile-value', text: 'Campus Resources' }),
            el('span', { class: 'tile-label', text: nextText })),
          Shop.icon('arrow-right'))
      );
    }

    app.appendChild(el('section', { class: 'section' },
      Shop.sectionHead('Explore', 'Choose where to go'),
      el('div', { class: 'tiles', style: 'grid-template-columns:repeat(auto-fit,minmax(280px,1fr))' }, hubCards)));

    // recent orders quick access (FR2.4)
    if (orders.length) {
      app.appendChild(el('section', { class: 'section' }, Shop.sectionHead('Your orders', 'Recent orders', 'All orders', Shop.url('orders.html')),
        orders.map(function (o) {
          return el('a', { class: 'card-box shop-order', href: Shop.url('order.html', { id: o.id }) },
            el('div', null, el('div', { class: 'title', text: o.vendor.shop_name }), el('div', { class: 'sub', text: '#' + o.id + ' · ' + Shop.date(o.created_at) + ' · ' + o.item_count + ' item' + (o.item_count === 1 ? '' : 's') })),
            el('div', { class: 'end' }, Shop.statusBadge(o.status), el('strong', { text: Shop.money(o.total) })));
        })));
    }
  });
});
