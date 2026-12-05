
/* Campus Platform homepage with role-aware navigation. */

Shop.boot('home', function (app) {   // draw the shared header, then run this function to fill the page

  var el = Shop.el;
  var user = Shop.user;

  var first = user && user.full_name   // first name for 'Hi Ama'
    ? user.full_name.split(' ')[0]
    : null;

  // which buttons and tiles to show, from the role the SERVER gave us (the server still protects every page)
  var isProvider = Shop.isProvider();
  var canBookResources = Shop.canBookResources();

  var isAdmin = !!user && user.role === 'admin';
  var isVendor = !!user && user.role === 'vendor';

  // two requests at the same time: recent orders and (for students) upcoming bookings
  return Promise.all([

    user
      ? API.get('/orders', { per_page: 3 }, {
          silent: true,
          noRedirect: true
        }).catch(function () {   // if it fails, carry on with an empty list
          return [];
        })
      : [],

    canBookResources
      ? API.get('/resources/bookings', null, {
          silent: true,
          noRedirect: true
        }).catch(function () {
          return null;
        })
      : null

  ]).then(function (r) {   // r[0] = orders, r[1] = bookings

    var orders = Array.isArray(r[0]) ? r[0] : [];
    var bookingData = r[1];

    var upcoming = bookingData &&
      Array.isArray(bookingData.upcoming)
        ? bookingData.upcoming
        : [];

    var next = upcoming[0];   // the soonest booking

    Shop.clear(app);   // remove the loading spinner

    // ==========================================
    // HOMEPAGE HERO
    // ==========================================

    app.appendChild(
      el('section', { class: 'hero shop-hero' },

        el('span', { class: 'pill' },
          Shop.icon('shield'),
          user ? 'Welcome back' : 'Ashesi Campus Platform'
        ),

        el('h1', { class: 'display' },

          first
            ? 'Hi ' + first + '. '
            : 'Everything on campus. ',

          el('span', {
            class: 'text-red',
            text: first
              ? 'Where would you like to go?'
              : 'One place.'
          })
        ),

        el('p', {
          class: 'lead',
          text: 'Shop from student and local vendors, or access campus support services from one place.'
        }),

        el('div', { class: 'hero-actions' },

          el('a', {
            class: 'btn primary',
            href: Shop.url('browse.html')
          },
            Shop.icon('bag'),
            'Open Marketplace'
          ),

          isAdmin
            ? el('a', {
                class: 'btn soft',
                href: Shop.root + 'admin/index.html'
              },
                Shop.icon('shield'),
                'Admin Portal'
              )
            : null,

          isProvider
            ? el('a', {
                class: 'btn soft',
                href: Shop.providerDashboardUrl
              },
                Shop.icon('clock'),
                'Provider Dashboard'
              )
            : null,

          isVendor
            ? el('a', {
                class: 'btn soft',
                href: Shop.root + 'vendor/index.html'
              },
                Shop.icon('store'),
                'Vendor Portal'
              )
            : null,

          canBookResources
            ? el('a', {
                class: 'btn soft',
                href: Shop.resourcesUrl
              },
                Shop.icon('clock'),
                'Campus Resources'
              )
            : null,

          !user
            ? el('a', {
                class: 'btn ghost',
                href: Shop.root + 'login.html'
              }, 'Sign in')
            : null
        )
      )
    );

    // ==========================================
    // GUEST EMAIL LINKING
    // ==========================================

    if (Shop.isGuest() && !isProvider) {   // guests see a hint to link an Ashesi email

      app.appendChild(
        el('div', {
          class: 'alert info',
          style: 'margin-top:32px'
        },

          Shop.icon('alert'),

          el('span', null,

            'Have an Ashesi email? ',

            el('a', {
              href: Shop.linkEmailUrl,
              text: 'Link it to unlock Campus Resources.'
            })
          )
        )
      );
    }

    // ==========================================
    // MARKETPLACE HUB
    // ==========================================

    var hubCards = [   // tiles for each place this user can go

      el('a', {
        class: 'tile',
        href: Shop.url('browse.html')
      },

        el('span', { class: 'tile-icon' },
          Shop.icon('bag')
        ),

        el('span', { class: 'tile-body' },

          el('span', {
            class: 'tile-value',
            text: 'Marketplace'
          }),

          el('span', {
            class: 'tile-label',
            text: 'Browse food, snacks, books, electronics and track your orders'
          })
        ),

        Shop.icon('arrow-right')
      )
    ];

    // ==========================================
    // ADMIN PORTAL
    // ==========================================

    if (isAdmin) {   // admin-only tile

      hubCards.push(

        el('a', {
          class: 'tile',
          href: Shop.root + 'admin/index.html'
        },

          el('span', { class: 'tile-icon black' },
            Shop.icon('shield')
          ),

          el('span', { class: 'tile-body' },

            el('span', {
              class: 'tile-value',
              text: 'Admin Portal'
            }),

            el('span', {
              class: 'tile-label',
              text: 'Approve vendors, manage users, categories, services and reports'
            })
          ),

          Shop.icon('arrow-right')
        )
      );
    }

    // ==========================================
    // PROVIDER DASHBOARD
    // ==========================================

    if (isProvider) {

      hubCards.push(

        el('a', {
          class: 'tile',
          href: Shop.providerDashboardUrl
        },

          el('span', { class: 'tile-icon' },
            Shop.icon('clock')
          ),

          el('span', { class: 'tile-body' },

            el('span', {
              class: 'tile-value',
              text: 'Provider Dashboard'
            }),

            el('span', {
              class: 'tile-label',
              text: 'Manage your availability slots, appointments and session notes'
            })
          ),

          Shop.icon('arrow-right')
        )
      );
    }

    // ==========================================
    // VENDOR PORTAL
    // ==========================================

    if (isVendor) {

      hubCards.push(

        el('a', {
          class: 'tile',
          href: Shop.root + 'vendor/index.html'
        },

          el('span', { class: 'tile-icon' },
            Shop.icon('store')
          ),

          el('span', { class: 'tile-body' },

            el('span', {
              class: 'tile-value',
              text: 'Vendor Portal'
            }),

            el('span', {
              class: 'tile-label',
              text: 'Manage products, incoming orders and sales performance'
            })
          ),

          Shop.icon('arrow-right')
        )
      );

    } else if (user) {   // logged in but not a vendor: offer 'Become a vendor'

      hubCards.push(

        el('a', {
          class: 'tile',
          href: Shop.root + 'vendor/apply.html'
        },

          el('span', { class: 'tile-icon' },
            Shop.icon('store')
          ),

          el('span', { class: 'tile-body' },

            el('span', {
              class: 'tile-value',
              text: 'Sell on Campus'
            }),

            el('span', {
              class: 'tile-label',
              text: 'Apply to become an approved student or local vendor'
            })
          ),

          Shop.icon('arrow-right')
        )
      );
    }

    // ==========================================
    // STUDENT CAMPUS RESOURCES
    // ==========================================

    if (canBookResources) {   // Ashesi students only

      var nextText = next && next.slot_date

        ? 'Next booking: ' + next.slot_date +   // show the next appointment on the tile
          (next.start_time
            ? ' at ' + String(next.start_time).slice(0, 5)
            : '')

        : 'Book academic advising, counselling, peer tutoring and writing support';

      hubCards.push(

        el('a', {
          class: 'tile',
          href: Shop.resourcesUrl
        },

          el('span', { class: 'tile-icon black' },
            Shop.icon('clock')
          ),

          el('span', { class: 'tile-body' },

            el('span', {
              class: 'tile-value',
              text: 'Campus Resources'
            }),

            el('span', {
              class: 'tile-label',
              text: nextText
            })
          ),

          Shop.icon('arrow-right')
        )
      );
    }

    // ==========================================
    // RENDER HOMEPAGE HUB
    // ==========================================

    app.appendChild(

      el('section', { class: 'section' },

        Shop.sectionHead(
          'Explore',
          'Choose where to go'
        ),

        el('div', {
          class: 'tiles',
          style: 'grid-template-columns:repeat(auto-fit,minmax(280px,1fr))'   // as many 280px+ columns as fit; they wrap on phones
        }, hubCards)
      )
    );

    // ==========================================
    // RECENT ORDERS
    // ==========================================

    if (orders.length) {   // only show this section when there are orders

      app.appendChild(

        el('section', { class: 'section' },

          Shop.sectionHead(
            'Your orders',
            'Recent orders',
            'All orders',
            Shop.url('orders.html')
          ),

          orders.map(function (o) {

            return el('a', {
              class: 'card-box shop-order',
              href: Shop.url('order.html', { id: o.id })
            },

              el('div', null,

                el('div', {
                  class: 'title',
                  text: o.vendor
                    ? o.vendor.shop_name
                    : 'Marketplace order'
                }),

                el('div', {
                  class: 'sub',
                  text: '#' + o.id +
                    ' - ' + Shop.date(o.created_at) +
                    ' - ' + o.item_count +
                    ' item' +
                    (o.item_count === 1 ? '' : 's')
                })
              ),

              el('div', { class: 'end' },

                Shop.statusBadge(o.status),

                el('strong', {
                  text: Shop.money(o.total)
                })
              )
            );
          })
        )
      );
    }

  });
});
