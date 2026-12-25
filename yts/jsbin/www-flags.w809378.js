(function () {
  'use strict';

  var COOKIE = 'oldpipe_flags';
  var ALL = 'All flags';
  var flags = window.OLDPIPE_FLAGS || [];
  var values = readCookie();
  var state = { category: ALL, query: '', onlyChanged: false };

  function readCookie() {
    var m = document.cookie.match(new RegExp('(?:^|; )' + COOKIE + '=([^;]*)'));
    if (!m) return {};
    try { return JSON.parse(decodeURIComponent(m[1])) || {}; }
    catch (e) { return {}; }
  }

  function writeCookie() {
    document.cookie = COOKIE + '=' + encodeURIComponent(JSON.stringify(values)) +
      '; path=/; max-age=31536000; SameSite=Lax';
  }

  function find(id) {
    for (var i = 0; i < flags.length; i++) if (flags[i].id === id) return flags[i];
  }

  function get(f) {
    return Object.prototype.hasOwnProperty.call(values, f.id) ? values[f.id] : f['default'];
  }

  function set(f, v) {
    if (v === f['default']) delete values[f.id]; else values[f.id] = v;
    writeCookie();
  }

  function changed(f) { return get(f) !== f['default']; }

  function $(id) { return document.getElementById(id); }

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
  }

  var alertTimer;
  function notify(text) {
    $('flags-alert-text').textContent = text;
    $('flags-alert').classList.remove('hid');
    clearTimeout(alertTimer);
    alertTimer = setTimeout(function () { $('flags-alert').classList.add('hid'); }, 2500);
  }

  function categories() {
    var out = [];
    flags.forEach(function (f) { if (out.indexOf(f.category) < 0) out.push(f.category); });
    return out;
  }

  function defaultText(f) {
    if (f.options) {
      for (var i = 0; i < f.options.length; i++)
        if (f.options[i].value === f['default']) return f.options[i].label;
    }
    return f['default'] ? 'On' : 'Off';
  }

  function drawCategories() {
    var box = $('flags-categories');
    box.innerHTML = '';
    [ALL].concat(categories()).forEach(function (name) {
      var count = name === ALL ? flags.length : flags.filter(function (f) { return f.category === name; }).length;
      var item = el('div', 'yt-lockup2');
      var a = el('a', 'yt-uix-button ' + (name === state.category ? 'yt-uix-button-default yt-uix-button-toggled' : 'yt-uix-button-text'));
      a.appendChild(el('span', 'yt-uix-button-content', name + ' (' + count + ')'));
      a.onclick = function () { state.category = name; draw(); };
      item.appendChild(a);
      box.appendChild(item);
    });
  }

  var openMenu = null; // { menu, button }
  var PIXEL = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';
  var HIGHLIGHT = 'yt-uix-button-menu-item-highlight';

  function closeMenu() {
    if (!openMenu) return;
    openMenu.menu.remove();
    openMenu.button.classList.remove('yt-uix-button-active');
    openMenu.button.setAttribute('aria-expanded', 'false');
    openMenu = null;
  }

  function highlight(index) {
    var rows = openMenu.menu.children;
    index = (index + rows.length) % rows.length;
    for (var i = 0; i < rows.length; i++) rows[i].classList.toggle(HIGHLIGHT, i === index);
    rows[index].firstChild.focus();
  }

  function showMenu(f, button, byKeyboard) {
    var menu = el('ul', 'yt-uix-button-menu yt-uix-button-menu-default');
    var selected = 0;
    menu.setAttribute('role', 'menu');
    f.options.forEach(function (o, i) {
      var on = o.value === get(f);
      if (on) selected = i;
      var li = el('li', on ? 'yt-uix-button-menu-item-selected' : '');
      var item = el('span', 'yt-uix-button-menu-item', o.label);
      item.tabIndex = -1;
      item.setAttribute('role', 'menuitemradio');
      item.setAttribute('aria-checked', String(on));
      item.onclick = function () { closeMenu(); set(f, o.value); saved(f); };
      li.appendChild(item);
      menu.appendChild(li);
    });
    document.body.appendChild(menu);
    var r = button.getBoundingClientRect();
    menu.style.minWidth = (r.width - 2) + 'px';
    menu.style.top = (r.bottom + window.pageYOffset) + 'px';
    menu.style.left = (r.right + window.pageXOffset - menu.offsetWidth) + 'px';
    button.classList.add('yt-uix-button-active');
    button.setAttribute('aria-expanded', 'true');
    openMenu = { menu: menu, button: button, index: selected };
    if (byKeyboard) highlight(selected);
  }

  function drawSelect(f) {
    var current = f.options.filter(function (o) { return o.value === get(f); })[0];
    var button = el('button', 'yt-uix-button yt-uix-button-default');
    button.type = 'button';
    button.setAttribute('aria-haspopup', 'true');
    button.setAttribute('aria-expanded', 'false');
    button.appendChild(el('span', 'yt-uix-button-content', current ? current.label : defaultText(f)));
    var arrow = el('img', 'yt-uix-button-arrow');
    arrow.src = PIXEL;
    arrow.alt = '';
    button.appendChild(arrow);
    button.onclick = function (e) {
      e.stopPropagation();
      var same = openMenu && openMenu.button === button;
      closeMenu();
      if (!same) showMenu(f, button, e.detail === 0);
    };
    return button;
  }

  document.addEventListener('click', function (e) {
    if (openMenu && !openMenu.menu.contains(e.target)) closeMenu();
  });

  document.addEventListener('keydown', function (e) {
    if (!openMenu) return;
    var rows = Array.prototype.slice.call(openMenu.menu.children);
    var at = rows.indexOf(document.activeElement.parentNode);
    if (e.key === 'Escape' || e.key === 'Tab') {
      var button = openMenu.button;
      closeMenu();
      button.focus();
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      var step = e.key === 'ArrowDown' ? 1 : -1;
      highlight(at < 0 ? openMenu.index : at + step);
    } else if ((e.key === 'Enter' || e.key === ' ') && at >= 0) {
      e.preventDefault();
      rows[at].firstChild.click();
    }
  });

  window.addEventListener('resize', closeMenu);

  function drawControl(f) {
    var box = el('div', 'floatR alignR');

    if (f.soon) {
      box.appendChild(el('span', 'grayText smallText', 'Coming soon'));
      return box;
    }

    if (f.options) {
      box.appendChild(drawSelect(f));
    } else {
      var on = get(f);
      var group = el('span', 'yt-uix-button-group');
      var bOn = el('button', 'yt-uix-button start ' + (on ? 'yt-uix-button-primary yt-uix-button-toggled' : 'yt-uix-button-default'));
      var bOff = el('button', 'yt-uix-button end ' + (!on ? 'yt-uix-button-dark yt-uix-button-toggled' : 'yt-uix-button-default'));
      bOn.type = bOff.type = 'button';
      bOn.appendChild(el('span', 'yt-uix-button-content', 'On'));
      bOff.appendChild(el('span', 'yt-uix-button-content', 'Off'));
      bOn.onclick = function () { set(f, true); saved(f); };
      bOff.onclick = function () { set(f, false); saved(f); };
      group.appendChild(bOn);
      group.appendChild(bOff);
      box.appendChild(group);
    }

    if (changed(f)) {
      var line = el('div', 'smallText');
      var link = el('a', null, 'Reset to default');
      link.onclick = function () { set(f, f['default']); saved(f); };
      line.appendChild(link);
      box.appendChild(line);
    }
    return box;
  }

  function drawRow(f, last) {
    var row = el('div', 'feed-item-container' + (last ? ' last' : ''));
    var main = el('div', 'feed-item-main');
    main.appendChild(drawControl(f));

    var title = el('h4', null, f.title);
    if (f.experimental) { title.appendChild(document.createTextNode(' ')); title.appendChild(el('span', 'yt-badge-live', 'Experimental')); }
    if (f['new']) { title.appendChild(document.createTextNode(' ')); title.appendChild(el('span', 'yt-badge-new', 'New')); }
    main.appendChild(title);

    main.appendChild(el('p', 'grayText', f.desc));

    var meta = el('div', 'smallText grayText');
    meta.appendChild(el('code', null, f.id));
    meta.appendChild(document.createTextNode(' · Default: ' + defaultText(f)));
    main.appendChild(meta);

    row.appendChild(main);
    return row;
  }

  function matches(f) {
    if (state.category !== ALL && f.category !== state.category) return false;
    if (state.onlyChanged && !changed(f)) return false;
    if (state.query) {
      var text = (f.title + ' ' + f.desc + ' ' + f.id).toLowerCase();
      if (text.indexOf(state.query) < 0) return false;
    }
    return true;
  }

  function draw() {
    closeMenu();
    drawCategories();
    var list = $('flags-list');
    list.innerHTML = '';
    var shown = flags.filter(matches);
    var group = null;

    shown.forEach(function (f, i) {
      if (state.category === ALL && f.category !== group) {
        group = f.category;
        list.appendChild(el('div', 'context-item-label bold', group));
      }
      list.appendChild(drawRow(f, i === shown.length - 1));
    });

    list.classList.toggle('hid', !shown.length);
    $('flags-empty').classList.toggle('hid', shown.length > 0);
    $('flags-count').textContent = shown.length + ' of ' + flags.length + ' flags';
  }

  function saved(f) {
    notify('Saved: ' + f.title);
    draw();
  }

  function allValues() {
    var out = {};
    flags.forEach(function (f) { out[f.id] = get(f); });
    return out;
  }

  function validFor(f, v) {
    if (f.options) return f.options.some(function (o) { return o.value === v; });
    return typeof v === 'boolean';
  }

  function doExport() {
    var blob = new Blob([JSON.stringify(allValues(), null, 2)], { type: 'application/json' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'oldpipe-flags.json';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
  }

  function doImport(file) {
    var reader = new FileReader();
    reader.onload = function () {
      try {
        var data = JSON.parse(reader.result);
        var n = 0;
        Object.keys(data).forEach(function (id) {
          var f = find(id);
          if (f && !f.soon && validFor(f, data[id])) { set(f, data[id]); n++; }
        });
        draw();
        notify('Imported ' + n + ' flag' + (n === 1 ? '' : 's') + '.');
      } catch (e) {
        notify('Could not read that file.');
      }
    };
    reader.readAsText(file);
  }

  $('flags-search').addEventListener('input', function (e) {
    state.query = e.target.value.trim().toLowerCase();
    draw();
  });

  $('flags-only-changed').addEventListener('change', function (e) {
    state.onlyChanged = e.target.checked;
    draw();
  });

  $('flags-reset').onclick = function () {
    if (!confirm('Reset all flags to their defaults?')) return;
    values = {};
    writeCookie();
    draw();
    notify('All flags were reset.');
  };

  $('flags-export').onclick = doExport;
  $('flags-import').onclick = function () { $('flags-file').click(); };
  $('flags-file').onchange = function (e) {
    if (e.target.files[0]) doImport(e.target.files[0]);
    e.target.value = '';
  };

  draw();
})();