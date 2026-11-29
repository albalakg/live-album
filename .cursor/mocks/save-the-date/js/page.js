/**
 * Guest page renderer — single viewport, design class on root.
 */
(function () {
  "use strict";
  const M = window.StdModel;
  const C = window.StdCalendar;

  const params = new URLSearchParams(location.search);
  const fromBuilder = params.get("embed") === "1";
  const designParam = params.get("d");

  let state = M.loadState(M.STORAGE_KEY);
  if (designParam && M.designById(designParam)) {
    state.design = designParam;
  }

  const root = document.getElementById("std-root");
  let countdownTimer = null;

  function elOn(id) {
    return !!state.elements[id];
  }

  function rsvpKey() {
    return `${M.RSVP_KEY}:${state.slug}`;
  }

  function getRsvp() {
    try {
      return localStorage.getItem(rsvpKey()) || "";
    } catch {
      return "";
    }
  }

  function setRsvp(value) {
    try {
      localStorage.setItem(rsvpKey(), value);
    } catch {
      /* ignore */
    }
    render();
  }

  function bindCalendarMenu(wrap) {
    const btn = wrap.querySelector("[data-cal-toggle]");
    const menu = wrap.querySelector("[data-cal-menu]");
    if (!btn || !menu) return;
    btn.addEventListener("click", (e) => {
      e.stopPropagation();
      menu.hidden = !menu.hidden;
    });
    menu.querySelector("[data-cal-google]")?.addEventListener("click", () => {
      window.open(C.googleUrl(state.content), "_blank", "noopener");
      menu.hidden = true;
    });
    menu.querySelector("[data-cal-ics]")?.addEventListener("click", () => {
      C.downloadIcs(state.content);
      menu.hidden = true;
    });
  }

  function renderCountdown() {
    const box = root.querySelector("[data-countdown]");
    if (!box || !elOn("countdown") || !elOn("date")) return;
    const parts = M.countdownParts(state.content.eventDate);
    if (parts.ended) {
      box.innerHTML = `<p class="cd-ended">התאריך הגיע — נתראה שם</p>`;
      return;
    }
    box.innerHTML = `
      <div class="cd-grid" aria-label="ספירה לאחור">
        <div class="cd-cell"><span class="n">${M.pad(parts.days)}</span><span class="l">ימים</span></div>
        <div class="cd-cell"><span class="n">${M.pad(parts.hours)}</span><span class="l">שעות</span></div>
        <div class="cd-cell"><span class="n">${M.pad(parts.mins)}</span><span class="l">דק׳</span></div>
        <div class="cd-cell"><span class="n">${M.pad(parts.secs)}</span><span class="l">שנ׳</span></div>
      </div>`;
  }

  function render() {
    const c = state.content;
    const design = state.design;
    const rsvp = getRsvp();
    const gre = M.formatGregorian(c.eventDate);
    const time = M.formatTime(c.eventDate);
    const venueLine = [c.venue, c.city].filter(Boolean).join(" · ");

    root.dataset.design = design;
    root.className = `std-root d-${design}${fromBuilder ? " is-embed" : ""}`;
    root.setAttribute("dir", "rtl");

    root.innerHTML = `
      <div class="std-bg" aria-hidden="true"></div>
      ${elOn("photo") ? `<div class="std-photo" data-slot="photo"><img src="${c.cover}" alt="" /></div>` : ""}
      <div class="std-sheet">
        <header class="std-head" data-slot="title">
          ${elOn("title") ? `<p class="std-kicker">${escapeHtml(c.kicker)}</p>
          <h1 class="std-title">${escapeHtml(c.title)}</h1>` : ""}
        </header>

        ${
          elOn("date")
            ? `<div class="std-date" data-slot="date">
                <p class="std-date-g">${escapeHtml(gre)}${time ? ` · ${escapeHtml(time)}` : ""}</p>
                ${c.dateHe ? `<p class="std-date-h">${escapeHtml(c.dateHe)}</p>` : ""}
                ${elOn("countdown") ? `<div class="std-countdown" data-countdown></div>` : ""}
              </div>`
            : ""
        }

        ${
          elOn("message") && c.message
            ? `<p class="std-message" data-slot="message">“${escapeHtml(c.message)}”</p>`
            : ""
        }

        ${
          elOn("venue") && venueLine
            ? `<div class="std-venue" data-slot="venue">
                <p class="std-venue-line">${escapeHtml(venueLine)}</p>
                <div class="std-nav-btns">
                  ${c.waze ? `<a class="std-chip" href="${escapeAttr(c.waze)}" target="_blank" rel="noopener">Waze</a>` : ""}
                  ${c.maps ? `<a class="std-chip" href="${escapeAttr(c.maps)}" target="_blank" rel="noopener">מפות</a>` : ""}
                </div>
              </div>`
            : ""
        }

        <div class="std-actions">
          ${
            elOn("calendar")
              ? `<div class="std-cal" data-slot="calendar">
                  <button type="button" class="std-btn std-btn-primary" data-cal-toggle>שמירה ליומן</button>
                  <div class="std-cal-menu" data-cal-menu hidden>
                    <button type="button" data-cal-google>Google Calendar</button>
                    <button type="button" data-cal-ics>הורדת קובץ יומן (.ics)</button>
                  </div>
                </div>`
              : ""
          }

          ${
            elOn("rsvp")
              ? `<div class="std-rsvp" data-slot="rsvp">
                  <p class="std-rsvp-h">${escapeHtml(c.rsvpHeading || "מאשרים הגעה?")}</p>
                  <div class="std-rsvp-row" role="group">
                    <button type="button" class="std-pill${rsvp === "yes" ? " is-on" : ""}" data-rsvp="yes">מגיעים</button>
                    <button type="button" class="std-pill${rsvp === "maybe" ? " is-on" : ""}" data-rsvp="maybe">אולי</button>
                    <button type="button" class="std-pill${rsvp === "no" ? " is-on" : ""}" data-rsvp="no">לא</button>
                  </div>
                  ${rsvp ? `<p class="std-rsvp-ok">נשמר אצלכם במכשיר</p>` : ""}
                </div>`
              : ""
          }

          ${
            elOn("share")
              ? `<div class="std-share" data-slot="share">
                  <a class="std-chip" href="${escapeAttr(M.whatsappShareUrl(state))}" target="_blank" rel="noopener">WhatsApp</a>
                  <button type="button" class="std-chip" data-copy>העתקת קישור</button>
                </div>`
              : ""
          }

          ${
            elOn("teaser")
              ? `<div class="std-teaser" data-slot="teaser">
                  ${
                    c.teaserUrl
                      ? `<a class="std-teaser-link" href="${escapeAttr(c.teaserUrl)}" target="_blank" rel="noopener">${escapeHtml(c.teaserText || "לפרטים נוספים")}</a>`
                      : `<p class="std-teaser-text">${escapeHtml(c.teaserText || "בקרוב תגיע הזמנה מלאה")}</p>`
                  }
                </div>`
              : ""
          }
        </div>

        <footer class="std-foot">
          <span>SnapShare</span>
        </footer>
      </div>
    `;

    if (elOn("countdown") && elOn("date")) {
      renderCountdown();
      clearInterval(countdownTimer);
      countdownTimer = setInterval(renderCountdown, 1000);
    }

    const cal = root.querySelector(".std-cal");
    if (cal) bindCalendarMenu(cal);

    root.querySelectorAll("[data-rsvp]").forEach((btn) => {
      btn.addEventListener("click", () => setRsvp(btn.getAttribute("data-rsvp")));
    });

    root.querySelector("[data-copy]")?.addEventListener("click", async () => {
      const url = M.publicUrl(state.slug);
      try {
        await navigator.clipboard.writeText(url);
        const b = root.querySelector("[data-copy]");
        if (b) {
          const prev = b.textContent;
          b.textContent = "הועתק";
          setTimeout(() => {
            b.textContent = prev;
          }, 1400);
        }
      } catch {
        prompt("העתיקו את הקישור:", url);
      }
    });

    document.addEventListener(
      "click",
      () => {
        const menu = root.querySelector("[data-cal-menu]");
        if (menu) menu.hidden = true;
      },
      { once: true }
    );

    fitViewport();
    notifyParent();
  }

  function fitViewport() {
    root.classList.remove("is-compact", "is-scaled");
    root.style.removeProperty("--std-scale");
    const sheet = root.querySelector(".std-sheet");
    if (!sheet) return;

    const vh = root.clientHeight || window.innerHeight;
    const overflow = () =>
      document.documentElement.scrollHeight > vh + 1 ||
      root.scrollHeight > vh + 1 ||
      sheet.scrollHeight > sheet.clientHeight + 2;

    if (overflow()) root.classList.add("is-compact");

    if (overflow()) {
      const available = Math.max(120, vh - 8);
      const needed = sheet.scrollHeight;
      const scale = Math.min(1, available / needed);
      if (scale < 0.999) {
        root.classList.add("is-scaled");
        root.style.setProperty("--std-scale", String(Math.max(0.72, scale)));
      }
    }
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

  function notifyParent() {
    if (!fromBuilder || !window.parent || window.parent === window) return;
    try {
      window.parent.postMessage(
        {
          type: "std:ready",
          design: state.design,
          scrollOk: document.documentElement.scrollHeight <= window.innerHeight + 1,
        },
        "*"
      );
    } catch {
      /* ignore */
    }
  }

  function applyState(next) {
    state = next;
    M.saveState(M.STORAGE_KEY, state);
    render();
  }

  window.addEventListener("message", (ev) => {
    const data = ev.data;
    if (!data || typeof data !== "object") return;
    if (data.type === "std:set-state" && data.state) {
      applyState(data.state);
    }
  });

  if (!fromBuilder) {
    const bar = document.getElementById("std-devbar");
    if (bar) {
      bar.hidden = false;
      bar.innerHTML = M.DESIGNS.map(
        (d) =>
          `<button type="button" class="dev-d${state.design === d.id ? " is-on" : ""}" data-d="${d.id}">${d.he}</button>`
      ).join("");
      bar.addEventListener("click", (e) => {
        const b = e.target.closest("[data-d]");
        if (!b) return;
        state.design = b.getAttribute("data-d");
        M.saveState(M.STORAGE_KEY, state);
        const url = new URL(location.href);
        url.searchParams.set("d", state.design);
        history.replaceState(null, "", url);
        render();
        bar.querySelectorAll("[data-d]").forEach((x) =>
          x.classList.toggle("is-on", x.getAttribute("data-d") === state.design)
        );
      });
    }
  }

  render();

  window.StdPage = { getState: () => state, setState: applyState, render };
})();
