/* Homepage (FR2): intermediary hub routing users to Marketplace, Vendor, Admin, or Campus Resources. */
Shop.boot('home', function (app) {
  var el = Shop.el, user = Shop.user;
  var first = user && user.full_name ? user.full_name.split(' ')[0] : null;

  // Fetch recent orders and upcoming resource bookings in parallel so the hub renders quickly.
  return Promise.all([
    user ? API.get('/orders', { per_page: 3 }, { silent: true, noRedirect: true }).catch(function () { return []; }) : [],
    Shop.isAshesi() ? API.get('/resources/bookings', null, { silent: true, noRedirect: true }).catch(function () { return null; }) : null
  ]).then(function (r) {
    var orders = r[0] || [];
    var bookingData = r[1];
    var upcoming = bookingData && Array.isArray(bookingData.upcoming) ? bookingData.upcoming : [];
    var next = upcoming[0];
    Shop.clear(app);

    // Render personalized greeting hero and primary role-specific quick actions.
    app.appendChild(el('section', { class: 'hero shop-hero' },
      el('span', { class: 'pill' }, Shop.icon('shield'), user ? 'Welcome back' : 'Ashesi Campus Platform'),
      el('h1', { class: 'display' }, first ? 'Hi ' + first + '. ' : 'Everything on campus. ', el('span', { class: 'text-red', text: first ? 'Where would you like to go?' : 'One place.' })),
      el('p', { class: 'lead', text: 'Shop from student and local vendors, or book campus support services from one place.' }),
      el('div', { class: 'hero-actions' },
        el('a', { class: 'btn primary', href: Shop.url('browse.html') }, Shop.icon('bag'), 'Open Marketplace'),
        user && user.role === 'admin' ? el('a', { class: 'btn soft', href: Shop.root + 'admin/index.html' }, Shop.icon('shield'), 'Admin Portal') : null,
        user && user.role === 'provider' ? el('a', { class: 'btn soft', href: Shop.root + 'resources/provider/dashboard' }, Shop.icon('clock'), 'Provider Dashboard') : null,
        user && user.role === 'vendor' ? el('a', { class: 'btn soft', href: Shop.root + 'vendor/index.html' }, Shop.icon('store'), 'Vendor Portal') : null,
        Shop.isAshesi() ? el('a', { class: 'btn soft', href: Shop.resourcesUrl }, Shop.icon('clock'), 'Campus Resources') : null,
        !user ? el('a', { class: 'btn ghost', href: Shop.root + 'login.html' }, 'Sign in') : null))
    );

    // Build destination hub cards dynamically based on the user's role and account type.
    var hubCards = [
      el('a', { class: 'tile', href: Shop.url('browse.html') },
        el('span', { class: 'tile-icon' }, Shop.icon('bag')),
        el('span', { class: 'tile-body' },
          el('span', { class: 'tile-value', text: 'Marketplace' }),
          el('span', { class: 'tile-label', text: 'Browse food, snacks, books, electronics & track your orders' })),
        Shop.icon('arrow-right'))
    ];

    // Add Admin Portal card only for administrators.
    if (user && user.role === 'admin') {
      hubCards.push(
        el('a', { class: 'tile', href: Shop.root + 'admin/index.html' },
          el('span', { class: 'tile-icon black' }, Shop.icon('shield')),
          el('span', { class: 'tile-body' },
            el('span', { class: 'tile-value', text: 'Admin Portal' }),
            el('span', { class: 'tile-label', text: 'Approve vendors, manage users, categories, services & reports' })),
          Shop.icon('arrow-right'))
      );
    }

    // Add Provider Dashboard card for campus resource providers.
    if (user && user.role === 'provider') {
      hubCards.push(
        el('a', { class: 'tile', href: Shop.root + 'resources/provider/dashboard' },
          el('span', { class: 'tile-icon' }, Shop.icon('clock')),
          el('span', { class: 'tile-body' },
            el('span', { class: 'tile-value', text: 'Provider Dashboard' }),
            el('span', { class: 'tile-label', text: 'Manage your availability slots, appointments & session notes' })),
          Shop.icon('arrow-right'))
      );
    }

    // Show Vendor Portal for approved sellers, or Sell on Campus application link for other signed-in users.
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

    // Show Campus Resources card with next upcoming booking preview for Ashesi accounts.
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
