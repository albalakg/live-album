/**
 * Save the Date builder mock — Design / Content / Share + live preview.
 */
(function () {
  "use strict";
  const M = window.StdModel;

  let state = M.loadState(M.STORAGE_KEY);
  const history = [];
  const future = [];
  const MAX_HIST = 40;

  const els = {
    panel: document.getElementById("panel-body"),
    tabs: document.querySelectorAll("[data-tab]"),
    frame: document.getElementById("preview-frame"),
    saveStatus: document.getElementById("save-status"),
    undo: document.getElementById("btn-undo"),
    redo: document.getElementById("btn-redo"),
    device: document.querySelectorAll("[data-device]"),
    stage: document.getElementById("stage"),
  };

  let tab = "design";
  let device = "phone";
  let saveTimer = null;

  function remember() {
    history.push(M.clone(state));
    if (history.length > MAX_HIST) history.shift();
    future.length = 0;
    syncHistoryButtons();
  }

  function undo() {
    if (!history.length) return;
    future.push(M.clone(state));
    state = history.pop();
    persist(false);
    renderPanel();
    pushToPreview();
    syncHistoryButtons();
  }

  function redo() {
    if (!future.length) return;
    history.push(M.clone(state));
    state = future.pop();
    persist(false);
    renderPanel();
    pushToPreview();
    syncHistoryButtons();
  }

  function syncHistoryButtons() {
    els.undo.disabled = !history.length;
    els.redo.disabled = !future.length;
  }

  function persist(markDirty) {
    M.saveState(M.STORAGE_KEY, state);
    if (markDirty !== false) {
      els.saveStatus.textContent = "שומר…";
      clearTimeout(saveTimer);
      saveTimer = setTimeout(() => {
        els.saveStatus.textContent = "נשמר במכשיר";
      }, 400);
    }
  }

  function commit(mutator) {
    remember();
    mutator(state);
    persist();
    renderPanel();
    pushToPreview();
  }

  function pushToPreview() {
    const frame = els.frame;
    if (!frame?.contentWindow) return;
    frame.contentWindow.postMessage({ type: "std:set-state", state: M.clone(state) }, "*");
  }

  function renderPanel() {
    if (tab === "design") renderDesign();
    else if (tab === "content") renderContent();
    else renderShare();
  }

  function renderDesign() {
    els.panel.innerHTML = `
      <p class="panel-lead">בחרו עיצוב. התוכן לא משתנה.</p>
      <div class="design-grid">
        ${M.DESIGNS.map((d) => {
          const on = state.design === d.id;
          return `
            <button type="button" class="design-card${on ? " is-on" : ""}" data-pick-design="${d.id}">
              <div class="design-thumb" style="--s0:${d.swatches[0]};--s1:${d.swatches[1]};--s2:${d.swatches[2]}">
                <span class="dt-swatch"></span>
                <span class="dt-title">עמית וגל</span>
                <span class="dt-sub">10.6.2027</span>
              </div>
              <div class="design-meta">
                <strong>${d.he}</strong>
                <span>${d.desc}</span>
              </div>
            </button>`;
        }).join("")}
      </div>`;
    els.panel.querySelectorAll("[data-pick-design]").forEach((btn) => {
      btn.addEventListener("click", () => {
        const id = btn.getAttribute("data-pick-design");
        if (id === state.design) return;
        commit((s) => {
          s.design = id;
        });
      });
    });
  }

  function field(label, key, type, opts = {}) {
    const v = state.content[key] ?? "";
    if (type === "textarea") {
      return `<label class="field"><span>${label}</span><textarea data-content="${key}" rows="${opts.rows || 3}">${escapeHtml(v)}</textarea></label>`;
    }
    return `<label class="field"><span>${label}</span><input type="${type}" data-content="${key}" value="${escapeAttr(v)}" /></label>`;
  }

  function renderContent() {
    const toggles = M.ELEMENTS.map((el) => {
      const checked = state.elements[el.id] ? "checked" : "";
      const disabled = el.locked ? "disabled" : "";
      return `
        <label class="toggle${el.locked ? " is-locked" : ""}">
          <input type="checkbox" data-el="${el.id}" ${checked} ${disabled} />
          <span>${el.he}${el.locked ? " · חובה" : ""}</span>
        </label>`;
    }).join("");

    els.panel.innerHTML = `
      <section class="block">
        <h3>יסודות</h3>
        ${field("כותרת עליונה", "kicker", "text")}
        ${field("שמות / כותרת", "title", "text")}
        ${field("תאריך ושעה", "eventDate", "datetime-local")}
        ${field("סיום (אופציונלי)", "endDate", "datetime-local")}
        ${field("תאריך עברי", "dateHe", "text")}
        ${field("מקום", "venue", "text")}
        ${field("עיר", "city", "text")}
        ${field("קישור Waze", "waze", "url")}
        ${field("קישור מפות", "maps", "url")}
        ${field("משפט אישי", "message", "textarea", { rows: 2 })}
        ${field("כותרת RSVP", "rsvpHeading", "text")}
        ${field("טקסט טיזר", "teaserText", "text")}
        ${field("קישור טיזר (אופציונלי)", "teaserUrl", "url")}
        ${field("תיאור ליומן", "calendarNote", "text")}
        <label class="field">
          <span>תמונת כיסוי (URL)</span>
          <input type="url" data-content="cover" value="${escapeAttr(state.content.cover)}" />
        </label>
        <button type="button" class="btn-ghost" id="reset-cover">איפוס לתמונת דוגמה</button>
      </section>
      <section class="block">
        <h3>רכיבים בדף</h3>
        <p class="panel-lead">כיבוי מרכיב מצמצם את הפריסה — בלי גלילה.</p>
        <div class="toggle-list">${toggles}</div>
      </section>`;

    els.panel.querySelectorAll("[data-content]").forEach((input) => {
      const apply = () => {
        const key = input.getAttribute("data-content");
        commit((s) => {
          s.content[key] = input.value;
        });
      };
      input.addEventListener("change", apply);
      if (input.tagName === "TEXTAREA" || input.type === "text" || input.type === "url") {
        let t;
        input.addEventListener("input", () => {
          clearTimeout(t);
          t = setTimeout(() => {
            const key = input.getAttribute("data-content");
            state.content[key] = input.value;
            persist();
            pushToPreview();
          }, 180);
        });
      }
    });

    els.panel.querySelectorAll("[data-el]").forEach((input) => {
      input.addEventListener("change", () => {
        const id = input.getAttribute("data-el");
        commit((s) => {
          s.elements[id] = input.checked;
        });
      });
    });

    els.panel.querySelector("#reset-cover")?.addEventListener("click", () => {
      commit((s) => {
        s.content.cover = M.DEFAULT_COVER;
      });
    });
  }

  function renderShare() {
    const url = M.publicUrl(state.slug);
    els.panel.innerHTML = `
      <section class="block">
        <h3>קישור לדף</h3>
        <label class="field">
          <span>Slug</span>
          <div class="slug-row">
            <span class="slug-prefix">/h/</span>
            <input type="text" data-slug value="${escapeAttr(state.slug)}" />
          </div>
        </label>
        <p class="url-preview">${escapeHtml(url)}</p>
        <div class="share-actions">
          <a class="btn-primary" href="${escapeAttr(M.whatsappShareUrl(state))}" target="_blank" rel="noopener">שיתוף ב־WhatsApp</a>
          <button type="button" class="btn-ghost" id="copy-link">העתקת קישור</button>
        </div>
      </section>
      <section class="block">
        <h3>פרסום</h3>
        <label class="toggle">
          <input type="checkbox" id="published" ${state.published ? "checked" : ""} />
          <span>${state.published ? "הדף באוויר (סימולציה)" : "טיוטה — לא פורסם"}</span>
        </label>
        <p class="panel-lead">במוק זה קוסמטי בלבד. במוצר האמיתי: PATCH hub/publish.</p>
      </section>
      <section class="block">
        <h3>תצוגת אורח</h3>
        <a class="btn-ghost" href="./page.html?d=${encodeURIComponent(state.design)}" target="_blank" rel="noopener">פתיחה בחלון מלא</a>
      </section>`;

    els.panel.querySelector("[data-slug]")?.addEventListener("change", (e) => {
      const v = e.target.value.trim().replace(/[^\w\-]+/g, "-") || "demo";
      commit((s) => {
        s.slug = v;
      });
    });

    els.panel.querySelector("#published")?.addEventListener("change", (e) => {
      commit((s) => {
        s.published = e.target.checked;
      });
    });

    els.panel.querySelector("#copy-link")?.addEventListener("click", async () => {
      try {
        await navigator.clipboard.writeText(url);
        els.saveStatus.textContent = "הקישור הועתק";
      } catch {
        prompt("העתיקו:", url);
      }
    });
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function escapeAttr(s) {
    return escapeHtml(s).replace(/'/g, "&#39;");
  }

  function setTab(next) {
    tab = next;
    els.tabs.forEach((t) => t.classList.toggle("is-on", t.getAttribute("data-tab") === tab));
    renderPanel();
  }

  function setDevice(next) {
    device = next;
    els.device.forEach((b) => b.classList.toggle("is-on", b.getAttribute("data-device") === device));
    els.stage.dataset.device = device;
  }

  els.tabs.forEach((t) => t.addEventListener("click", () => setTab(t.getAttribute("data-tab"))));
  els.device.forEach((b) => b.addEventListener("click", () => setDevice(b.getAttribute("data-device"))));
  els.undo.addEventListener("click", undo);
  els.redo.addEventListener("click", redo);

  document.addEventListener("keydown", (e) => {
    const mod = e.metaKey || e.ctrlKey;
    if (mod && e.key.toLowerCase() === "z" && !e.shiftKey) {
      e.preventDefault();
      undo();
    }
    if (mod && (e.key.toLowerCase() === "y" || (e.key.toLowerCase() === "z" && e.shiftKey))) {
      e.preventDefault();
      redo();
    }
  });

  els.frame.addEventListener("load", () => {
    pushToPreview();
  });

  window.addEventListener("message", (ev) => {
    if (ev.data?.type === "std:ready") {
      pushToPreview();
    }
  });

  if (state.content.eventDate) {
    const d = new Date(state.content.eventDate);
    if (!Number.isNaN(d.getTime()) && state.content.eventDate.length > 16) {
      state.content.eventDate = new Date(d.getTime() - d.getTimezoneOffset() * 60000)
        .toISOString()
        .slice(0, 16);
    }
  }

  setDevice("phone");
  setTab("design");
  syncHistoryButtons();
  els.saveStatus.textContent = "מוכן";
  els.frame.src = `./page.html?embed=1&d=${encodeURIComponent(state.design)}`;
})();
