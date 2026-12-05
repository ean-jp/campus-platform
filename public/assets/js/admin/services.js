/* admin/services.js: admin/services.html. Campus resources: services and their providers.
   API: GET   /admin/services                 POST /admin/services   { name, description? }
        PATCH /admin/services/{id}            { name?, description?, is_active? }
        GET   /admin/providers?service_id=    POST /admin/providers  { service_id, name, bio?, login_email? }
        PATCH /admin/providers/{id}           { name?, bio?, service_id?, is_active?, login_email? }
   Nothing is deleted, only switched off. The server refuses to switch off a service or
   provider that still has upcoming bookings (409), and its message is shown as a toast. */
A.boot('services', function (app) {
  'use strict';
  var el = A.el;
  var services = [];
  var filter = A.params().service || '';

  app.appendChild(A.head('Campus resources', 'The services students can book (like counselling or the writing centre) and the people who run them.'));

  // ---------- services ----------
  var svcBox = el('div');
  app.appendChild(el('section', null,
    el('div', { class: 'row between wrap', style: 'margin-bottom:16px' },
      el('h2', { text: 'Services', style: 'font-size:24px;margin:0' }),
      el('button', { class: 'btn primary sm', type: 'button', on: { click: function () { editService(null); } } }, A.icon('plus'), 'Add service')),
    svcBox));

  // ---------- providers ----------
  var provBox = el('div');
  var pick = el('select', { class: 'select', 'aria-label': 'Show providers for' });
  pick.addEventListener('change', function () { filter = pick.value; A.setParams({ service: filter }); loadProviders(); });
  app.appendChild(el('section', { class: 'a-section' },
    el('div', { class: 'row between wrap' },
      el('h2', { text: 'Providers' }),
      el('div', { class: 'row wrap' }, pick,
        el('button', { class: 'btn primary sm', type: 'button', on: { click: function () { editProvider(null); } } }, A.icon('plus'), 'Add provider'))),
    provBox));

  // On/off switch; if the server says no (e.g. upcoming bookings), flip it back
  function switchBox(on, label, save) {
    var box = el('input', { type: 'checkbox', checked: on, 'aria-label': label });
    box.addEventListener('change', function () {
      box.disabled = true;
      save(box.checked).then(null, function () { box.checked = !box.checked; box.disabled = false; });
    });
    return el('label', { class: 'a-switch' }, box, el('span', { text: on ? 'On' : 'Off' }));
  }
  function markOff(table, rows) {
    rows.forEach(function (r, i) { if (!r.is_active) table.querySelectorAll('tbody tr')[i].classList.add('a-off'); });
    return table;
  }

  // Get the services, refill the provider filter, draw the table
  function loadServices() {
    UI.loading(svcBox);
    return API.get('/admin/services').then(function (rows) {
      services = rows;
      // refresh the provider filter list
      A.clear(pick).appendChild(el('option', { value: '', text: 'All services' }));
      rows.forEach(function (s) { pick.appendChild(el('option', { value: s.id, text: s.name, selected: String(s.id) === String(filter) })); });

      A.clear(svcBox);
      if (!rows.length) { UI.empty(svcBox, 'No services yet', 'Add one so students can start booking.'); return; }
      svcBox.appendChild(markOff(A.table([
        { label: 'Service', cell: function (s) { return el('div', null, el('strong', { text: s.name }), s.description ? el('span', { class: 'muted', text: s.description }) : null); } },
        { label: 'Providers', cls: 'num', cell: function (s) { return String(s.provider_count); } },
        { label: 'Upcoming', cls: 'num', cell: function (s) { return String(s.upcoming_bookings); } },
        { label: 'Open for booking', cell: function (s) {
          return switchBox(s.is_active, 'Open ' + s.name + ' for booking', function (on) {
            return API.patch('/admin/services/' + s.id, { is_active: on }).then(function () {
              UI.success(s.name + (on ? ' is open for booking.' : ' is switched off.'));
              loadServices(); loadProviders();
            });
          });
        } },
        { label: 'Edit', cls: 'act', cell: function (s) { return el('button', { class: 'btn ghost sm', type: 'button', on: { click: function () { editService(s); } } }, A.icon('edit'), 'Edit'); } }
      ], rows), rows));
    }, function (err) { UI.empty(svcBox, 'Could not load services', err.message); });
  }

  // Get the providers (optionally for one service) and draw the table
  function loadProviders() {
    UI.loading(provBox);
    return API.get('/admin/providers', { service_id: filter }).then(function (rows) {
      A.clear(provBox);
      if (!rows.length) { UI.empty(provBox, 'No providers yet', 'Add the people who run each service.'); return; }
      provBox.appendChild(markOff(A.table([
        { label: 'Provider', cell: function (p) { return el('div', null, el('strong', { text: p.name }), p.bio ? el('span', { class: 'muted', text: p.bio }) : null); } },
        { label: 'Service', cell: function (p) { return p.service_name; } },
        { label: 'Login', cell: function (p) { return p.login_email ? el('span', { class: 'small', text: p.login_email }) : el('span', { class: 'muted small', text: 'No login' }); } },
        { label: 'Upcoming', cls: 'num', cell: function (p) { return String(p.upcoming_bookings); } },
        { label: 'Taking bookings', cell: function (p) {
          return switchBox(p.is_active, p.name + ' takes bookings', function (on) {
            return API.patch('/admin/providers/' + p.id, { is_active: on }).then(function () {
              UI.success(p.name + (on ? ' is taking bookings.' : ' is switched off.'));
              loadProviders(); loadServices();
            });
          });
        } },
        { label: 'Edit', cls: 'act', cell: function (p) { return el('button', { class: 'btn ghost sm', type: 'button', on: { click: function () { editProvider(p); } } }, A.icon('edit'), 'Edit'); } }
      ], rows), rows));
    }, function (err) { UI.empty(provBox, 'Could not load providers', err.message); });
  }

  // Pop-up form to add or edit a service
  function editService(s) {
    A.formBox({
      title: s ? 'Edit ' + s.name : 'Add a service', ok: s ? 'Save' : 'Add',
      fields: [
        { name: 'name', label: 'Name', value: s ? s.name : '', max: 80, placeholder: 'e.g. Writing Centre' },
        { name: 'description', label: 'Short description', type: 'textarea', value: s ? s.description : '', max: 255, hint: 'Optional. Students see this on the booking page.' }
      ],
      save: function (d) {
        var call = s ? API.patch('/admin/services/' + s.id, d, A.quiet) : API.post('/admin/services', d, A.quiet);
        return call.then(function () { UI.success(s ? 'Service saved.' : 'Service added.'); loadServices(); loadProviders(); }, A.toastUnlessFields);
      }
    });
  }

  // Pop-up form to add or edit a provider (optionally linking a login account)
  function editProvider(p) {
    if (!services.length) { UI.warn('Add a service first.'); return; }
    A.formBox({
      title: p ? 'Edit ' + p.name : 'Add a provider', ok: p ? 'Save' : 'Add',
      fields: [
        { name: 'service_id', label: 'Service', type: 'select', value: p ? p.service_id : (filter || services[0].id),
          options: services.map(function (s) { return [s.id, s.name + (s.is_active ? '' : ' (off)')]; }) },
        { name: 'name', label: 'Name', value: p ? p.name : '', max: 80, placeholder: 'e.g. Ms. Akosua Mensah' },
        { name: 'bio', label: 'Short bio', type: 'textarea', value: p ? p.bio : '', max: 255, hint: 'Optional.' },
        { name: 'login_email', label: 'Account email (optional)', type: 'email', value: p ? p.login_email : '',
          hint: 'If this person has a Campus Platform account, enter its email so they get the provider dashboard. Leave empty for none.' }
      ],
      save: function (d) {
        d.service_id = Number(d.service_id);
        var call = p ? API.patch('/admin/providers/' + p.id, d, A.quiet) : API.post('/admin/providers', d, A.quiet);
        return call.then(function () { UI.success(p ? 'Provider saved.' : 'Provider added.'); loadServices(); loadProviders(); }, A.toastUnlessFields);
      }
    });
  }

  loadServices().then(loadProviders);
});
