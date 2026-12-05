/* admin/vendors.js: admin/vendors.html. Approve, reject or suspend vendor shops.
   API: GET  /admin/vendors?status=pending|approved|rejected|suspended|all
        POST /admin/vendors/{id}/status  { status: approved | rejected | suspended }
   The server only allows: pending -> approved/rejected, approved -> suspended,
   suspended -> approved, rejected -> approved. The owner gets a notification. */
A.boot('vendors', function (app) {
  'use strict';
  var el = A.el;
  var status = A.params().status || 'pending';   // which tab, from ?status=

  app.appendChild(A.head('Vendor requests', 'Students and staff who want to sell on the marketplace. Approving opens their vendor dashboard.'));
  var tabsBox = el('div'), list = el('div', { class: 'a-cards' });
  app.appendChild(tabsBox);
  app.appendChild(list);

  // The server lists the allowed next steps for each shop (v.next_steps); this is the button for each.
  var BUTTON = {
    approved:  function (v) { return [v.status === 'suspended' ? 'Re-activate' : 'Approve', 'primary']; },
    rejected:  function () { return ['Reject', 'ghost']; },
    suspended: function () { return ['Suspend', 'danger']; }
  };
  var ASK = {
    approved:  ['Approve this shop?', 'The owner can start adding products right away. They will get a notification.', 'Approve', false],
    rejected:  ['Reject this request?', 'The owner will be told the request was not approved. You can still approve it later.', 'Reject', true],
    suspended: ['Suspend this shop?', 'Their products stop showing in the shop until you re-activate them.', 'Suspend', true]
  };

  // Get the shops for this tab (with the counts for every tab)
  function load() {
    A.setParams({ status: status === 'pending' ? '' : status });
    UI.loading(list);
    API.get('/admin/vendors', { status: status }, { full: true }).then(function (res) {
      var n = (res.meta && res.meta.counts) || {};
      A.clear(tabsBox).appendChild(A.tabs([
        { key: 'pending', label: 'Waiting', count: n.pending },
        { key: 'approved', label: 'Approved', count: n.approved },
        { key: 'suspended', label: 'Suspended', count: n.suspended },
        { key: 'rejected', label: 'Rejected', count: n.rejected },
        { key: 'all', label: 'All', count: n.all }
      ], status, function (k) { status = k; load(); }));

      A.clear(list);
      if (!res.data.length) {
        UI.empty(list, status === 'pending' ? 'All caught up' : 'Nothing here',
          status === 'pending' ? 'There are no vendor requests waiting for review.' : 'No shops with this status.');
        return;
      }
      res.data.forEach(function (v) { list.appendChild(card(v)); });
    }, function (err) { UI.empty(list, 'Could not load vendor requests', err.message); });
  }

  // One shop card; buttons come from v.next_steps (what the SERVER allows)
  function card(v) {
    var acts = el('div', { class: 'acts' });
    (v.next_steps || []).forEach(function (to) {
      if (!BUTTON[to]) return;
      var b = BUTTON[to](v);
      acts.appendChild(el('button', { class: 'btn sm ' + b[1], type: 'button', text: b[0],
        on: { click: function (e) { change(v, to, e.currentTarget); } } }));
    });

    return el('article', { class: 'card-box a-card' },
      el('div', null,
        el('div', { class: 'row wrap' }, el('h3', { text: v.shop_name }), A.badge(v.status),
          v.vendor_type ? el('span', { class: 'chip', text: A.cap(v.vendor_type) }) : null),
        el('div', { class: 'meta' },
          el('span', null, A.icon('user'), v.owner.name + ' · ' + v.owner.email),
          el('span', null, A.icon('shield'), v.owner.account_type === 'ashesi' ? 'Ashesi account' : 'Guest account'),
          v.location ? el('span', null, A.icon('pin'), v.location) : null,
          v.phone ? el('span', null, A.icon('phone'), v.phone) : null,
          el('span', null, A.icon('package'), v.item_count + (v.item_count === 1 ? ' product' : ' products'))),
        v.description ? el('p', { class: 'desc', text: v.description }) : null,
        el('p', { class: 'a-note', text: 'Asked on ' + A.date(v.requested_at, true) +
          (v.reviewed_at ? ' · Last reviewed ' + A.date(v.reviewed_at, true) + (v.reviewed_by ? ' by ' + v.reviewed_by : '') : '') })),
      acts);
  }

  // Ask "Are you sure?", then POST the new status
  function change(v, to, btn) {
    var q = ASK[to];
    A.confirm({ title: q[0], text: v.shop_name + ': ' + q[1], ok: q[2], danger: q[3] }).then(function (yes) {
      if (!yes) return;
      UI.run(btn, function () {
        return API.post('/admin/vendors/' + v.id + '/status', { status: to });
      }, 'Saving…').then(function () {
        UI.success(v.shop_name + ' is now ' + A.cap(to).toLowerCase() + '.');
        A.refreshCounts();
        load();
      }, function (err) {
        if (err.status === 409) load();   // someone else already changed it: show the fresh list   // 409 = someone already changed it: reload the list
      });
    });
  }

  load();
});
