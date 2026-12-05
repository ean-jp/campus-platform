/* admin/categories.js: admin/categories.html. Product categories for the shop.
   API: GET   /admin/categories
        POST  /admin/categories        { name, sort_order? }
        PATCH /admin/categories/{id}   { name?, sort_order?, is_active? }
   Categories are switched off, never deleted, because products point at them. */
A.boot('categories', function (app) {
  'use strict';
  var el = A.el;

  app.appendChild(A.head('Categories', 'The groups buyers browse by. Switch one off to hide it from the shop menus.',
    el('button', { class: 'btn primary', type: 'button', on: { click: function () { edit(null); } } }, A.icon('plus'), 'Add category')));
  var out = el('div');
  app.appendChild(out);

  // Get all categories and draw the table
  function load() {
    UI.loading(out);
    API.get('/admin/categories').then(function (rows) {
      A.clear(out);
      if (!rows.length) { UI.empty(out, 'No categories yet', 'Add the first one with the button above.'); return; }
      var t = A.table([
        { label: 'Order', cls: 'num', cell: function (c) { return String(c.sort_order); } },
        { label: 'Name', cell: function (c) { return el('div', null, el('strong', { text: c.name }), el('span', { class: 'muted', text: '/' + c.slug })); } },
        { label: 'Products', cls: 'num', cell: function (c) { return String(c.item_count); } },
        { label: 'Showing', cell: function (c) { return toggle(c); } },
        { label: 'Edit', cls: 'act', cell: function (c) {
          return el('button', { class: 'btn ghost sm', type: 'button', on: { click: function () { edit(c); } } }, A.icon('edit'), 'Edit');
        } }
      ], rows);
      rows.forEach(function (c, i) { if (!c.is_active) t.querySelectorAll('tbody tr')[i].classList.add('a-off'); });
      out.appendChild(t);
    }, function (err) { UI.empty(out, 'Could not load categories', err.message); });
  }

  // On/off switch: PATCH is_active straight away; if it fails, flip the switch back
  function toggle(c) {
    var box = el('input', { type: 'checkbox', checked: c.is_active, 'aria-label': 'Show ' + c.name + ' in the shop' });
    box.addEventListener('change', function () {
      box.disabled = true;
      API.patch('/admin/categories/' + c.id, { is_active: box.checked }).then(function () {
        UI.success(c.name + (box.checked ? ' is showing again.' : ' is hidden from the shop.'));
        load();
      }, function () { box.checked = !box.checked; box.disabled = false; });
    });
    return el('label', { class: 'a-switch' }, box, el('span', { text: c.is_active ? 'On' : 'Off' }));
  }

  // Pop-up form to add (c = null) or rename/reorder a category
  function edit(c) {
    A.formBox({
      title: c ? 'Edit ' + c.name : 'Add a category',
      ok: c ? 'Save' : 'Add',
      fields: [
        { name: 'name', label: 'Name', value: c ? c.name : '', max: 80, hint: c ? 'The web address (/' + c.slug + ') stays the same.' : 'For example: Electronics' },
        { name: 'sort_order', label: 'Position in the menu', type: 'number', min: 0, maxNum: 999, value: c ? c.sort_order : '', hint: 'Smaller numbers show first. Leave empty to put it last.' }
      ],
      save: function (d) {
        if (d.sort_order === '') delete d.sort_order; else d.sort_order = Number(d.sort_order);
        var call = c ? API.patch('/admin/categories/' + c.id, d, A.quiet) : API.post('/admin/categories', d, A.quiet);   // PATCH to change, POST to add
        return call.then(function () { UI.success(c ? 'Category saved.' : 'Category added.'); load(); }, A.toastUnlessFields);
      }
    });
  }

  load();
});
