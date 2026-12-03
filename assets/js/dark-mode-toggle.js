/**
 * GP Dark Mode — toggle behavior (loaded in the footer).
 *
 * The initial theme is already applied by the inline head script, which also
 * exposes its config on window.ogmGpdm. This script wires up the toggle button
 * and, when configured, keeps unsaved visitors in sync with their OS theme.
 * Since 1.15.0 it also wires up the reader text size buttons.
 */
(function () {
  var html = document.documentElement;
  // Bind every toggle on the page (menu bar + any [gp_dark_mode_toggle]
  // shortcodes), not just the first one by id.
  var toggles = document.querySelectorAll('.dm-toggle');

  var cfg = window.ogmGpdm || {};
  var respectSystem = !!cfg.respectSystem;
  var defaultTheme = cfg.defaultTheme === 'dark' ? 'dark' : 'light';

  // ---------- Storage helpers (localStorage + cookie fallback) ----------

  function storageAvailable() {
    try {
      var k = '__theme_test__';
      localStorage.setItem(k, '1');
      localStorage.removeItem(k);
      return true;
    } catch (e) {
      return false;
    }
  }

  var hasLocalStorage = storageAvailable();

  function getCookie(name) {
    try {
      var m = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/[-[\]{}()*+?.,\\^$|#\s]/g, '\\$&') + '=([^;]*)'));
      return m ? decodeURIComponent(m[1]) : null;
    } catch (e) {
      return null;
    }
  }

  function setCookie(name, value, days) {
    try {
      var expires = '';
      if (typeof days === 'number') {
        var d = new Date();
        d.setTime(d.getTime() + days * 864e5);
        expires = '; expires=' + d.toUTCString();
      }
      document.cookie =
        name + '=' + encodeURIComponent(value) +
        expires +
        '; path=/' +
        '; samesite=lax';
    } catch (e) {}
  }

  function deleteCookie(name) {
    setCookie(name, '', -1);
  }

  // The visitor's saved override ('dark' | 'light' | null).
  function getPref() {
    try {
      if (hasLocalStorage) return localStorage.getItem('theme');
    } catch (e) {}
    return getCookie('theme');
  }

  function setPref(valueOrNull) {
    try {
      if (hasLocalStorage) {
        if (valueOrNull === null) localStorage.removeItem('theme');
        else localStorage.setItem('theme', valueOrNull);
        return;
      }
    } catch (e) {}

    if (valueOrNull === null) deleteCookie('theme');
    else setCookie('theme', valueOrNull, 365);
  }

  function hasSavedPref() {
    var p = getPref();
    return p === 'dark' || p === 'light';
  }

  // ---------- Theme logic ----------

  function isDarkNow() {
    return html.getAttribute('data-theme') === 'dark';
  }

  function refreshDisqusIfPresent() {
    if (!document.getElementById('disqus_thread')) return;
    if (window.DISQUS && typeof window.DISQUS.reset === 'function') {
      window.DISQUS.reset({ reload: true });
    }
  }

  function syncToggles(isDark) {
    for (var i = 0; i < toggles.length; i++) {
      toggles[i].setAttribute('aria-checked', isDark ? 'true' : 'false');
    }
  }

  function apply(theme, persist) {
    var isDark = theme === 'dark';

    html.setAttribute('data-theme', isDark ? 'dark' : 'light');
    syncToggles(isDark);

    if (persist) setPref(isDark ? 'dark' : 'light');

    refreshDisqusIfPresent();
  }

  function toggleTheme() {
    apply(isDarkNow() ? 'light' : 'dark', true);
  }

  // Wire each toggle once (the data flag guards against double-binding).
  for (var t = 0; t < toggles.length; t++) {
    (function (btn) {
      if (btn.getAttribute('data-gpdm-bound') === '1') {
        return;
      }
      btn.setAttribute('data-gpdm-bound', '1');
      btn.setAttribute('aria-checked', isDarkNow() ? 'true' : 'false');

      btn.addEventListener('click', toggleTheme);

      btn.addEventListener('keydown', function (e) {
        var key = e.key || e.code;
        if (key === ' ' || key === 'Spacebar' || key === 'Enter') {
          e.preventDefault();
          toggleTheme();
        }
      });
    })(toggles[t]);
  }

  // ---------- Reader text size (1.15.0) ----------
  // The head script already put the saved size on <html> (data-text-size,
  // absent for Normal) when the setting is on; these buttons change it.

  var sizeButtons = document.querySelectorAll('.gpdm-text-size [data-gpdm-size]');

  function currentSize() {
    var s = html.getAttribute('data-text-size');
    return s === 'large' || s === 'larger' ? s : 'normal';
  }

  function setSizePref(size) {
    // Normal is the absence of a choice: clear both stores, so a cookie left
    // from a visit without localStorage can't bring a larger size back.
    if (size === 'normal') {
      try {
        if (hasLocalStorage) localStorage.removeItem('text-size');
      } catch (e) {}
      deleteCookie('text-size');
      return;
    }
    try {
      if (hasLocalStorage) {
        localStorage.setItem('text-size', size);
        return;
      }
    } catch (e) {}
    setCookie('text-size', size, 365);
  }

  function syncSizeButtons(size) {
    for (var i = 0; i < sizeButtons.length; i++) {
      var b = sizeButtons[i];
      b.setAttribute('aria-pressed', b.getAttribute('data-gpdm-size') === size ? 'true' : 'false');
    }
  }

  function applySize(size) {
    if (size === 'large' || size === 'larger') {
      html.setAttribute('data-text-size', size);
    } else {
      size = 'normal';
      html.removeAttribute('data-text-size');
    }
    syncSizeButtons(size);
    setSizePref(size);
  }

  for (var s = 0; s < sizeButtons.length; s++) {
    (function (btn) {
      if (btn.getAttribute('data-gpdm-bound') === '1') {
        return;
      }
      btn.setAttribute('data-gpdm-bound', '1');
      // Native <button>s: Enter and Space already fire click.
      btn.addEventListener('click', function () {
        applySize(btn.getAttribute('data-gpdm-size'));
      });
    })(sizeButtons[s]);
  }
  syncSizeButtons(currentSize());

  // Follow live OS theme changes — but only for visitors who haven't chosen,
  // and only when the site is configured to respect the system preference.
  if (respectSystem && window.matchMedia) {
    var mq = window.matchMedia('(prefers-color-scheme: dark)');
    var onChange = function () {
      if (hasSavedPref()) return;
      // Mirror the head script's three-way resolution: a runtime drop to
      // "no OS preference" falls back to the configured default, not light.
      var theme;
      if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
        theme = 'dark';
      } else if (window.matchMedia('(prefers-color-scheme: light)').matches) {
        theme = 'light';
      } else {
        theme = defaultTheme;
      }
      apply(theme, false);
    };
    if (typeof mq.addEventListener === 'function') {
      mq.addEventListener('change', onChange);
    } else if (typeof mq.addListener === 'function') {
      mq.addListener(onChange); // Older Safari.
    }
  }
})();
