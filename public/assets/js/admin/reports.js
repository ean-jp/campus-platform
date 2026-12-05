/* admin/reports.js: admin/reports.html. Products that buyers reported.
   API: GET  /admin/reports?status=open|resolved|all
        POST /admin/reports/{id}/action  { action: dismiss | hide | remove | restore }
   Each report says which actions it allows (report.actions), so the buttons
   always match what the server will accept. */
A.boot('reports', function (app) {
  'use strict';
  var el = A.el;
  var status = A.params().status || 'open';

  app.appendChild(A.head('Reported products', 'Buyers can report a product that looks wrong. Decide what happens to it here.'));
  var tabsBox = el('div'), list = el('div', { class: 'a-cards' });
  app.appendChild(tabsBox);
  app.appendChild(list);

  var BTN = {
    dismiss: ['Dismiss', 'ghost', { title: 'Dismiss this report?', text: 'The product stays in the shop. Use this when nothing is wrong.', ok: 'Dismiss' }],
    hide:    ['Hide product', 'primary', { title: 'Hide this product?', text: 'It disappears from the shop. You can bring it back later from the Resolved tab.', ok: 'Hide' }],
    remove:  ['Remove for good', 'danger', { title: 'Remove this product for good?', text: 'It leaves the shop and cannot be brought back. The vendor cannot edit it.', ok: 'Remove', danger: true }],
    restore: ['Put back in shop', 'primary', { title: 'Put this product back?', text: 'It shows in the shop again and the report is marked dismissed.', ok: 'Put back' }]
  };

  // Get the reports for this tab
  function load() {
    A.setParams({ status: status === 'open' ? '' : status });
    UI.loading(list);
    API.get('/admin/reports', { status: status }, { full: true }).then(function (res) {
      var n = (res.meta && res.meta.counts) || {};
      A.clear(tabsBox).appendChild(A.tabs([
        { key: 'open', label: 'Open', count: n.open },
        { key: 'resolved', label: 'Resolved', count: n.resolved },
        { key: 'all', label: 'All', count: n.all }
      ], status, function (k) { status = k; load(); }));

      A.clear(list);
      if (!res.data.length) {
        UI.empty(list, status === 'open' ? 'No open reports' : 'Nothing here', status === 'open' ? 'Nothing needs checking right now.' : '');
        return;
      }
      res.data.forEach(function (r) { list.appendChild(card(r)); });
    }, function (err) { UI.empty(list, 'Could not load reports', err.message); });
  }

  // One report card; buttons come from r.actions (what the SERVER allows)
  function card(r) {
    var acts = el('div', { class: 'acts' });
    (r.actions || []).forEach(function (a) {
      var b = BTN[a]; if (!b) return;
      acts.appendChild(el('button', { class: 'btn sm ' + b[1], type: 'button', text: b[0],
        on: { click: function (e) { act(r, a, e.currentTarget); } } }));
    });
    var done = r.status !== 'open'
      ? 'Resolved ' + A.date(r.resolved_at, true) + (r.resolved_by ? ' by ' + r.resolved_by : '') : null;

    return el('article', { class: 'card-box a-card' },
      el('div', { class: 'a-who' },
        el('img', { class: 'a-thumb', src: A.imgSrc(r.item.image), alt: '', loading: 'lazy' }),
        el('div', { style: 'min-width:0' },
          el('div', { class: 'row wrap' }, el('h3', { text: r.item.name }), A.badge(r.status)),
          el('div', { class: 'meta' },
            el('span', null, A.icon('store'), r.vendor.shop_name),
            el('span', null, A.icon('tag'), A.money(r.item.price)),
            el('span', null, A.icon('eye'), 'Product is ' + (r.item.status === 'removed' ? 'off the shop' : r.item.status)),
            r.open_for_item > 1 ? el('span', { class: 'badge warn', text: r.open_for_item + ' open reports' }) : null),
          el('p', { class: 'quote', text: '“' + r.reason + '”' }),
          el('p', { class: 'a-note', text: 'Reported by ' + r.reporter + ' on ' + A.date(r.reported_at, true) + (done ? ' · ' + done : '') }))),
      acts);
  }

  // dismiss / hide / remove / restore, after "Are you sure?"
  function act(r, action, btn) {
    A.confirm(BTN[action][2]).then(function (yes) {
      if (!yes) return;
      UI.run(btn, function () { return API.post('/admin/reports/' + r.id + '/action', { action: action }); }, 'Saving…')
        .then(function () {
          UI.success({ dismiss: 'Report dismissed.', hide: 'Product hidden.', remove: 'Product removed.', restore: 'Product is back in the shop.' }[action]);
          A.refreshCounts();
          load();
        }, function (err) { if (err.status === 409) load(); });
    });
  }

  load();
});
