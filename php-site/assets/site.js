(function () {
  'use strict';
  var $ = function (id) { return document.getElementById(id); };

  // Countdown. Uses the server's clock, so a wrong phone clock does not matter.
  var box = $('countdown');
  var start = Number(box.dataset.start) * 1000;
  var offset = Number(box.dataset.now) * 1000 - Date.now();
  var timer;
  function tick() {
    var left = Math.floor((start - Date.now() - offset) / 1000);
    if (left <= 0) {
      box.textContent = 'The tournament has started';
      box.classList.add('started');
      clearInterval(timer);
      return;
    }
    var parts = { d: Math.floor(left / 86400), h: Math.floor(left / 3600) % 24, m: Math.floor(left / 60) % 60, s: left % 60 };
    Object.keys(parts).forEach(function (unit) {
      box.querySelector('[data-unit="' + unit + '"]').textContent = String(parts[unit]).padStart(2, '0');
    });
  }
  timer = setInterval(tick, 1000);
  tick();

  // Copy buttons (only shown where the browser allows copying).
  document.querySelectorAll('.copy').forEach(function (button) {
    if (!navigator.clipboard) return;
    button.hidden = false;
    button.addEventListener('click', function () {
      navigator.clipboard.writeText(button.dataset.copy).then(function () {
        button.textContent = 'Copied';
        setTimeout(function () { button.textContent = 'Copy'; }, 2000);
      });
    });
  });

  function post(form) {
    return fetch(form.action, { method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(form) })
      .then(function (response) {
        return response.json().then(function (data) {
          if (!response.ok) { var error = new Error(data.error); error.field = data.field; throw error; }
          return data;
        }, function () { throw new Error('The site did not answer properly. Try again in a minute.'); });
      }, function () { throw new Error('No connection. Check your internet and try again.'); });
  }

  function busy(form, text) {
    var button = form.querySelector('button[type=submit]');
    var label = button.textContent;
    button.disabled = true;
    button.textContent = text;
    return function () { button.disabled = false; button.textContent = label; };
  }

  var form = $('register-form');
  if (form) form.addEventListener('submit', function (event) {
    event.preventDefault();
    var error = $('form-error');
    var ready = busy(form, 'Registering…');
    error.textContent = '';
    form.querySelectorAll('[aria-invalid]').forEach(function (el) { el.removeAttribute('aria-invalid'); });
    post(form).then(function (data) {
      $('done-name').textContent = data.username;
      $('done-link').href = data.whatsapp;
      $('places-left').textContent = data.places_left;
      $('status-username').value = form.username.value;
      $('status-reference').value = form.reference.value;
      form.hidden = true;
      $('done').hidden = false;
      $('done').focus();
    }).catch(function (problem) {
      ready();
      error.textContent = problem.message;
      var field = problem.field && $(problem.field);
      if (field) { field.setAttribute('aria-invalid', 'true'); field.setAttribute('aria-describedby', 'form-error'); field.focus(); }
    });
  });

  var check = $('status-form');
  check.addEventListener('submit', function (event) {
    event.preventDefault();
    var reply = $('status-reply');
    var ready = busy(check, 'Checking…');
    reply.textContent = '';
    post(check).then(function (data) {
      reply.dataset.status = data.status;
      reply.textContent = data.message;
    }).catch(function (problem) {
      reply.dataset.status = 'error';
      reply.textContent = problem.message;
    }).then(ready);
  });

  // Leaderboard: refreshes itself every 30 seconds while a match is live, and
  // every 2 minutes from an hour before the start until the first match.
  // It stays quiet while the page is in the background.
  var last = Date.now();
  function refreshBoard() {
    var board = $('board');
    var live = board.dataset.live === '1';
    var soon = board.dataset.stage === '0' && start - Date.now() - offset < 3600000;
    if (document.hidden || !(live || soon) || Date.now() - last < (live ? 30000 : 120000)) return;
    last = Date.now();
    fetch('leaderboard.php').then(function (response) {
      if (!response.ok) throw new Error();
      return response.text();
    }).then(function (html) {
      var fresh = new DOMParser().parseFromString(html, 'text/html').getElementById('board');
      if (!fresh) return;
      if (fresh.dataset.stage !== board.dataset.stage && board.dataset.stage === '0' && !document.querySelector('#register :focus')) { location.reload(); return; }
      board.replaceWith(document.importNode(fresh, true));
    }).catch(function () { /* keep the last table and try again next time */ });
  }
  setInterval(refreshBoard, 5000);
  document.addEventListener('visibilitychange', refreshBoard);
})();
