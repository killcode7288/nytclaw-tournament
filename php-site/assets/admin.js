(function () {
  'use strict';
  var table = document.getElementById('score-table');
  if (table) scorePage(table);
  var refresh = document.getElementById('refresh');
  if (!refresh) return;
  var flash = document.getElementById('flash');
  var search = document.getElementById('search');
  search.hidden = false;

  function say(text, kind) { flash.className = 'flash ' + kind; flash.textContent = text; }

  function applySearch() {
    var words = search.value.trim().toLowerCase();
    var rows = document.querySelectorAll('#records tbody tr');
    var shown = 0;
    rows.forEach(function (row) {
      row.hidden = row.dataset.search.indexOf(words) < 0;
      if (!row.hidden) shown++;
    });
    var none = document.getElementById('no-match');
    if (none) none.hidden = shown > 0;
  }
  search.addEventListener('input', applySearch);

  // Every admin request: a 401 means the login has expired.
  function ask(url, options) {
    options = options || {};
    options.headers = { Accept: 'application/json' };
    return fetch(url, options).catch(function () {
      throw new Error('No connection. Check your internet and try again.');
    }).then(function (response) {
      if (response.status === 401) { location.href = 'login.php'; return new Promise(function () {}); }
      return response;
    });
  }

  function load() {
    var url = new URL(location.href);
    url.searchParams.set('partial', '1');
    return ask(url).then(function (response) {
      if (!response.ok) throw new Error('The list could not be loaded. Try again in a minute.');
      return response.text();
    }).then(function (html) {
      var page = new DOMParser().parseFromString(html, 'text/html');
      document.getElementById('records').replaceWith(page.getElementById('records'));
      applySearch();
    });
  }

  refresh.addEventListener('click', function (event) {
    event.preventDefault();
    refresh.textContent = 'Refreshing…';
    load().then(function () {
      say('List updated at ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' }) + '.', 'good');
    }).catch(function (problem) { say(problem.message, 'bad'); })
      .then(function () { refresh.textContent = 'Refresh'; });
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.closest('.actions') || !event.submitter) return;
    event.preventDefault();
    var question = event.submitter.dataset.confirm;
    if (question && !window.confirm(question)) return;
    var body = new FormData(form);
    body.set('status', event.submitter.value);
    form.querySelectorAll('button').forEach(function (button) { button.disabled = true; });
    ask(form.action, { method: 'POST', body: body }).then(function (response) {
      return response.json().catch(function () { return { error: 'That change was not saved. Try again.' }; });
    }).then(function (data) {
      return load().then(function () { say(data.error || data.message, data.error ? 'bad' : 'good'); });
    }).catch(function (problem) {
      say(problem.message, 'bad');
      form.querySelectorAll('button').forEach(function (button) { button.disabled = false; });
    });
  });

  // Scores page: each box saves itself as soon as it changes.
  function scorePage(table) {
    document.documentElement.classList.add('js');
    var search = document.getElementById('search');
    search.hidden = false;
    search.addEventListener('input', function () {
      var words = search.value.trim().toLowerCase();
      var shown = 0;
      table.querySelectorAll('tbody tr').forEach(function (row) {
        row.hidden = row.dataset.search.indexOf(words) < 0;
        if (!row.hidden) shown++;
      });
      document.getElementById('no-match').hidden = shown > 0;
    });

    var queue = Promise.resolve(); // one save at a time, in the order typed
    table.addEventListener('change', function (event) {
      var input = event.target;
      var row = input.closest('tr');
      var state = row.querySelector('.row-state');
      var body = new FormData();
      ['csrf', 'do', 'match', 'id'].forEach(function (name) { body.set(name, input.form.elements[name].value); });
      body.set(input.name, input.validity.badInput ? 'x' : input.value);
      state.className = 'row-state';
      state.textContent = 'Saving…';
      queue = queue.then(function () {
        return fetch('scores.php', { method: 'POST', headers: { Accept: 'application/json' }, body: body });
      }).then(function (response) {
        if (response.status === 401) { location.href = 'login.php'; return new Promise(function () {}); }
        return response.json();
      }).then(function (data) {
        if (data.error) throw new Error(data.error);
        Object.keys(data.players).forEach(function (id) {
          var other = table.querySelector('tr[data-id="' + id + '"]');
          if (!other) return;
          ['points', 'total', 'rank'].forEach(function (cell) {
            var value = data.players[id][cell];
            other.querySelector('[data-cell=' + cell + ']').textContent = value === null ? '–' : value;
          });
        });
        input.removeAttribute('aria-invalid');
        state.textContent = 'Saved';
      }).catch(function (problem) {
        input.setAttribute('aria-invalid', 'true');
        state.className = 'row-state bad';
        state.textContent = problem instanceof TypeError || problem instanceof SyntaxError ? 'Not saved. Check your connection and enter it again.' : 'Not saved. ' + problem.message;
      });
    });
    // Enter moves down to the next player instead of reloading the page.
    table.addEventListener('keydown', function (event) {
      if (event.key !== 'Enter' || event.target.type !== 'number') return;
      event.preventDefault();
      var row = event.target.closest('tr').nextElementSibling;
      while (row && row.hidden) row = row.nextElementSibling;
      var next = row && row.querySelector('[name=' + event.target.name + ']');
      if (next) next.focus(); else event.target.blur();
    });
  }
})();
