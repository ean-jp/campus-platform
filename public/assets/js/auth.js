/* ==========================================================================
   auth.js: the sign-up, verify-email and log-in pages (Person 1).
   Needs ui.js and api.js loaded first. One script, three pages: it looks at
   <body data-page="login|signup|verify"> to decide what to wire up.

   Notes for the team:
   - These pages always call the REAL API, even while api.js has MOCK = true.
   - api.js reads the CSRF token from <input name="csrf_token">. Nothing fills it
     in for static .html pages, so this file fetches GET /auth/csrf on load and
     puts the token into the hidden input (and refreshes it once if the server
     says the token is stale).
   - The server decides the account type (Ashesi or guest) from the verified
     email. The pages never show or send an account type.
   ========================================================================== */
(function () {
  'use strict';

  // Auth pages must hit the real backend (set before any request is made).
  API.config.mock = false;

  // api.js shows a "MOCK DATA" tag when it starts in mock mode; it is wrong here.
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('body > div').forEach(function (d) {
      if (d.textContent === 'MOCK DATA') d.remove();
    });
  });

  var ROOT = API.config.base.replace(/api\/v1$/, '');     // site root, e.g. /campus-platform/public/
  var OPTS = { silent: true, noRedirect: true };          // we show errors ourselves; a 401 here is normal

  var page = document.body.getAttribute('data-page');   // which page we are on: login, signup, verify or forgot
  var form = document.querySelector('form');
  function field(name) { return form.elements[name]; }   // form.elements['x'] works in every browser

  // sessionStorage can be blocked; never let that break the page
  var store = {
    get: function (k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { sessionStorage.setItem(k, v); } catch (e) { /* ignore */ } },
    del: function (k) { try { sessionStorage.removeItem(k); } catch (e) { /* ignore */ } }
  };

  // ---------------------------------------------------------------- helpers
  function go(path) { location.href = ROOT + path; }

  // Where to go after logging in: ?next=/some/path (same site only) or the homepage.
  function nextUrl() {
    var n = new URLSearchParams(location.search).get('next');
    if (n && /^\/(?![\/\\])/.test(n)) return n;           // must start with a single "/"   // stops an 'open redirect' to another site like //evil.com
    return ROOT + 'shop/index.html';
  }

  // Ask the server for a CSRF token and put it in the hidden csrf_token input (api.js sends it on every POST)
  function refreshCsrf() {
    return fetch(API.config.base + '/auth/csrf', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (p) {
        var token = p && p.data && p.data.csrf_token;
        if (!token) throw new Error('No CSRF token');
        document.querySelectorAll('input[name="csrf_token"]').forEach(function (i) { i.value = token; });
        return token;
      });
  }
  var csrfReady = refreshCsrf().catch(function () { /* the first request will retry and report */ });

  // Run an API call once the token is ready; if the server says the token is stale, refresh and retry once.
  function call(fn) {
    return csrfReady.then(fn).catch(function (err) {
      if (err && err.code === 'CSRF') return refreshCsrf().then(fn);
      throw err;
    });
  }

  // Show the server's error: red text under the boxes + a pop-up message
  function fail(err) {
    if (err && err.fields) UI.fieldErrors(form, err.fields);
    UI.error((err && err.message) || 'Something went wrong. Please try again.');
  }

  /**
   * Resolve the post-login destination: honour safe same-site ?next= URLs first,
   * otherwise route admin, vendor, and provider accounts to their dedicated portals.
   */
  function roleNextUrl(user) {
    var n = new URLSearchParams(location.search).get('next');
    if (n && /^\/(?![\/\\])/.test(n)) return n;
    if (user && user.role === 'admin') return ROOT + 'admin/index.html';   // role comes from the SERVER's reply; the server still checks it on every request
    if (user && user.role === 'vendor') return ROOT + 'vendor/index.html';
    if (user && user.role === 'provider') return ROOT + 'resources/provider/dashboard';
    return nextUrl();
  }

  // Already logged in? Skip the login/sign-up forms and route by role.
  function redirectIfLoggedIn() {
    API.get('/auth/me', null, OPTS).then(function (res) {
      location.replace(roleNextUrl(res && res.data && res.data.user));
    }, function () { /* not logged in: stay */ });
  }

  // ------------------------------------------------------------------ login
  // LOGIN PAGE
  function initLogin() {
    redirectIfLoggedIn();
    var btn = form.querySelector('button[type="submit"]');

    form.addEventListener('submit', function (e) {   // runs when the form is sent
      e.preventDefault();   // stop the normal page reload; we send the data with fetch() instead
      var email = field('email').value.trim().toLowerCase();
      var password = field('password').value;

      var errs = {};
      if (!/^\S+@\S+\.\S+$/.test(email)) errs.email = 'Enter your email address.';   // quick check in the browser (the server checks again)
      if (!password) errs.password = 'Enter your password.';
      UI.fieldErrors(form, errs);
      if (Object.keys(errs).length) return;

      var rememberBox = field('remember');
      var remember = !!(rememberBox && rememberBox.checked);

      // Submit credentials + remember flag, then route the user to their role portal.
      UI.run(btn, function () {
        return call(function () { return API.post('/auth/login', { email: email, password: password, remember: remember }, OPTS); });
      }, 'Logging in…').then(function (res) {
        location.href = roleNextUrl(res && res.data && res.data.user);
      }, function (err) {
        if (err && err.code === 'EMAIL_NOT_VERIFIED') {   // signed up but never typed the code: send them to the verify page
          store.set('pendingEmail', email);
          UI.warn('Please verify your email first. We are sending you a new code.');
          go('verify.html?email=' + encodeURIComponent(email) + '&resend=1');
          return;
        }
        fail(err);
      });
    });
  }

  // ----------------------------------------------------------------- signup
  // SIGN-UP PAGE
  function initSignup() {
    redirectIfLoggedIn();
    var btn = form.querySelector('button[type="submit"]');


    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var name = field('name').value.trim();
      var email = field('email').value.trim().toLowerCase();
      var phone = field('phone').value.trim();
      var password = field('password').value;

      var errs = {};
      if (name.length < 2) errs.name = 'Enter your full name.';
      if (!/^\S+@\S+\.\S+$/.test(email)) errs.email = 'Enter a valid email address.';
      if (phone && !/^\+?[0-9 ]{9,15}$/.test(phone)) errs.phone = 'Enter a valid phone number.';
      if (password.length < 8 || password.length > 72) errs.password = 'Use a password of 8 to 72 characters.';
      if (field('password2').value !== password) errs.password2 = 'The passwords do not match.';   // only the browser checks this (the server gets one password)
      UI.fieldErrors(form, errs);
      if (Object.keys(errs).length) return;

      UI.run(btn, function () {
        return call(function () {
          return API.post('/auth/signup', { name: name, email: email, phone: phone, password: password }, OPTS);
        });
      }, 'Creating account…').then(function (data) {
        store.set('pendingEmail', email);
        store.set('resendUntil', String(Date.now() + ((data && data.resend_in) || 60) * 1000));
        go('verify.html?email=' + encodeURIComponent(email));   // next: type the 6-digit code from the email
      }, fail);
    });
  }

  // ----------------------------------------------------------------- verify
  // VERIFY-EMAIL PAGE (type the 6-digit code)
  function initVerify() {
    var params = new URLSearchParams(location.search);
    var email = (params.get('email') || store.get('pendingEmail') || '').trim().toLowerCase();
    if (!email) { go('signup.html'); return; }
    store.set('pendingEmail', email);

    document.getElementById('sent-to').textContent = email;
    var btn = form.querySelector('button[type="submit"]');
    var resendBtn = document.getElementById('resend');
    var codeInput = field('code');
    var timer = null;

    codeInput.focus();
    codeInput.addEventListener('input', function () {
      codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);   // keep digits only, max 6
    });

    // "Send a new code (42s)": the server allows one new code per minute
    function startCooldown(seconds) {
      clearInterval(timer);
      var end = Date.now() + seconds * 1000;
      store.set('resendUntil', String(end));
      function tick() {
        var left = Math.ceil((end - Date.now()) / 1000);
        if (left <= 0) {
          clearInterval(timer);
          resendBtn.disabled = false;
          resendBtn.textContent = 'Send a new code';
          return;
        }
        resendBtn.disabled = true;
        resendBtn.textContent = 'Send a new code (' + left + 's)';
      }
      tick();
      timer = setInterval(tick, 500);   // update the countdown twice a second
    }

    function resend() {
      resendBtn.disabled = true;
      return call(function () { return API.post('/auth/resend', { email: email }, OPTS); }).then(
        function (data) {
          UI.success('If this email is waiting for verification, a new code is on its way.');
          startCooldown((data && data.resend_in) || 60);
        },
        function (err) { fail(err); startCooldown(5); }
      );
    }

    resendBtn.addEventListener('click', resend);

    // Came from the login page with an unverified account: send a fresh code straight away
    if (params.get('resend') === '1') {
      if (window.history && history.replaceState) {
        params.delete('resend');
        history.replaceState(null, '', location.pathname + '?' + params.toString());
      }
      resend();
    } else {
      var left = Math.ceil((Number(store.get('resendUntil') || 0) - Date.now()) / 1000);
      if (left > 0) startCooldown(left);
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var code = codeInput.value.trim();
      var errs = {};
      if (!/^\d{6}$/.test(code)) errs.code = 'Enter the 6-digit code.';
      UI.fieldErrors(form, errs);
      if (Object.keys(errs).length) return;

      UI.run(btn, function () {
        return call(function () { return API.post('/auth/verify', { email: email, code: code }, OPTS); });
      }, 'Checking…').then(function () {
        store.del('pendingEmail');   // verified: clean up
        store.del('resendUntil');
        location.href = nextUrl();          // the server has logged the user in
      }, function (err) {
        fail(err);
        if (err && (err.code === 'CODE_EXPIRED' || err.code === 'TOO_MANY_ATTEMPTS')) codeInput.value = '';
      });
    });
  }

  // ----------------------------------------------------------------- forgot
  // Step 1: email -> we send a code. Step 2: code + new password -> password changed.
  // This page has TWO forms, so it does not use the shared `form`.
  // FORGOT-PASSWORD PAGE: step 1 email, step 2 code + new password
  function initForgot() {
    var emailForm = document.getElementById('forgot-form');
    var resetForm = document.getElementById('reset-form');
    var stepEmail = document.getElementById('step-email');
    var stepReset = document.getElementById('step-reset');
    var emailBtn = emailForm.querySelector('button[type="submit"]');
    var resetBtn = resetForm.querySelector('button[type="submit"]');
    var resendBtn = document.getElementById('resend');
    var codeInput = resetForm.elements['code'];
    var pendingEmail = '';
    var timer = null;

    function failOn(f, err) {
      if (err && err.fields) UI.fieldErrors(f, err.fields);
      UI.error((err && err.message) || 'Something went wrong. Please try again.');
    }

    function show(step) {
      stepEmail.hidden = step !== 'email';   // show one step, hide the other
      stepReset.hidden = step !== 'reset';
    }

    function startCooldown(seconds) {
      clearInterval(timer);
      var end = Date.now() + seconds * 1000;
      function tick() {
        var left = Math.ceil((end - Date.now()) / 1000);
        if (left <= 0) {
          clearInterval(timer);
          resendBtn.disabled = false;
          resendBtn.textContent = 'Send a new code';
          return;
        }
        resendBtn.disabled = true;
        resendBtn.textContent = 'Send a new code (' + left + 's)';
      }
      tick();
      timer = setInterval(tick, 500);
    }

    // Used by "Send code" and "Send a new code". The server answers the same way for every email.
    function sendCode(email) {
      return call(function () { return API.post('/auth/forgot', { email: email }, OPTS); });
    }

    emailForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var email = emailForm.elements['email'].value.trim().toLowerCase();
      var errs = {};
      if (!/^\S+@\S+\.\S+$/.test(email)) errs.email = 'Enter a valid email address.';
      UI.fieldErrors(emailForm, errs);
      if (Object.keys(errs).length) return;

      UI.run(emailBtn, function () { return sendCode(email); }, 'Sending…').then(function (data) {
        pendingEmail = email;
        document.getElementById('sent-to').textContent = email;
        codeInput.value = '';
        show('reset');
        codeInput.focus();
        startCooldown((data && data.resend_in) || 60);
      }, function (err) { failOn(emailForm, err); });
    });

    codeInput.addEventListener('input', function () {
      codeInput.value = codeInput.value.replace(/\D/g, '').slice(0, 6);
    });

    resendBtn.addEventListener('click', function () {
      resendBtn.disabled = true;
      sendCode(pendingEmail).then(function (data) {
        UI.success('If the account exists, a new code is on its way.');
        startCooldown((data && data.resend_in) || 60);
      }, function (err) { failOn(resetForm, err); startCooldown(5); });
    });

    document.getElementById('change-email').addEventListener('click', function (e) {
      e.preventDefault();
      clearInterval(timer);
      show('email');
      emailForm.elements['email'].focus();
    });

    resetForm.addEventListener('submit', function (e) {
      e.preventDefault();
      var code = codeInput.value.trim();
      var password = resetForm.elements['password'].value;
      var errs = {};
      if (!/^\d{6}$/.test(code)) errs.code = 'Enter the 6-digit code.';
      if (password.length < 8 || password.length > 72) errs.password = 'Use a password of 8 to 72 characters.';
      if (resetForm.elements['password2'].value !== password) errs.password2 = 'The passwords do not match.';
      UI.fieldErrors(resetForm, errs);
      if (Object.keys(errs).length) return;

      UI.run(resetBtn, function () {
        return call(function () { return API.post('/auth/reset', { email: pendingEmail, code: code, password: password }, OPTS); });
      }, 'Saving…').then(function () {
        UI.success('Password changed. Please log in.');
        setTimeout(function () { go('login-email.html'); }, 1200);
      }, function (err) {
        failOn(resetForm, err);
        if (err && (err.code === 'CODE_EXPIRED' || err.code === 'TOO_MANY_ATTEMPTS')) codeInput.value = '';
      });
    });

    emailForm.elements['email'].focus();
  }

  // ------------------------------------------------------------------ start
  // START: run the code for this page only
  if (page === 'forgot') { initForgot(); return; }
  if (!form) return;
  if (page === 'login') initLogin();
  else if (page === 'signup') initSignup();
  else if (page === 'verify') initVerify();
})();
