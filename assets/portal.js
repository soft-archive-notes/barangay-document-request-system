/* Shared language + text-size preferences (localStorage, no personal data). */
(function () {
  "use strict";

  var LANG_KEY = "bdrs_lang";
  var TS_KEY = "bdrs_textsize";
  var LANGS = ["bilingual", "en", "fil"];
  var TS_LABELS = {
    en: ["Normal", "Large", "Larger"],
    fil: ["Karaniwan", "Malaki", "Mas malaki"],
    bilingual: ["Normal / Karaniwan", "Large / Malaki", "Larger / Mas malaki"]
  };

  function safeGet(key) {
    try { return window.localStorage.getItem(key); } catch (_e) { return null; }
  }
  function safeSet(key, value) {
    try { window.localStorage.setItem(key, value); } catch (_e) {}
  }
  function safeRemove(key) {
    try { window.localStorage.removeItem(key); } catch (_e) {}
  }

  var lang = safeGet(LANG_KEY) || "bilingual";
  if (LANGS.indexOf(lang) === -1) { lang = "bilingual"; }
  var ts = parseInt(safeGet(TS_KEY) || "0", 10);
  if (!(ts >= 0 && ts <= 2)) { ts = 0; }

  function apply() {
    if (!document.body) { return; }
    document.documentElement.lang = lang === "fil" ? "fil" : "en";
    document.body.dataset.lang = lang;
    document.body.dataset.textSize = String(ts);

    document.querySelectorAll("[data-lang-choice]").forEach(function (btn) {
      var on = btn.getAttribute("data-lang-choice") === lang;
      btn.classList.toggle("active", on);
      btn.setAttribute("aria-pressed", on ? "true" : "false");
    });
    document.querySelectorAll("[data-ts-step]").forEach(function (btn) {
      var step = parseInt(btn.getAttribute("data-ts-step"), 10);
      btn.disabled = (step < 0 && ts === 0) || (step > 0 && ts === 2);
    });
    document.querySelectorAll("[data-ts-label]").forEach(function (el) {
      var labels = TS_LABELS[lang] || TS_LABELS.bilingual;
      el.textContent = labels[ts];
    });

    document.dispatchEvent(new CustomEvent("portal:prefs", {
      detail: { lang: lang, ts: ts }
    }));
  }

  function setLang(value) {
    if (LANGS.indexOf(value) === -1) { return; }
    lang = value;
    safeSet(LANG_KEY, lang);
    apply();
  }

  function setTextSize(value) {
    ts = Math.max(0, Math.min(2, value));
    safeSet(TS_KEY, String(ts));
    apply();
  }

  document.addEventListener("click", function (event) {
    var target = event.target;
    if (!(target instanceof Element)) { return; }
    var langBtn = target.closest("[data-lang-choice]");
    if (langBtn) {
      setLang(langBtn.getAttribute("data-lang-choice"));
      return;
    }
    var tsBtn = target.closest("[data-ts-step]");
    if (tsBtn) {
      setTextSize(ts + parseInt(tsBtn.getAttribute("data-ts-step"), 10));
    }
  });

  window.PortalUI = {
    getLang: function () { return lang; },
    setLang: setLang,
    getTextSize: function () { return ts; },
    setTextSize: setTextSize,
    apply: apply,
    storage: { get: safeGet, set: safeSet, remove: safeRemove }
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", apply);
  } else {
    apply();
  }
})();
