(function () {
  const $ = (sel) => document.querySelector(sel);
  let activePersonId = null;
  let sheetMode = null;

  function renderPeople() {
    const region = $("#peopleRegion");
    const meta = FaceMock.faceRecognitionMeta();

    if (!meta.enabled) {
      region.innerHTML = `
        <div class="people-locked">
          <strong>אנשים באלבום</strong>
          <p>חיפוש לפי סלפי ופרופילים זמינים בפרימיום. בקשו מהמארגנים לשדרג.</p>
          <button type="button" class="btn btn-ghost" disabled>מצא אותי · נעול</button>
        </div>`;
      $("#findMeBtn").disabled = true;
      return;
    }

    $("#findMeBtn").disabled = meta.status !== "ready";

    if (meta.status === "indexing") {
      region.innerHTML = `
        <div class="people-strip-wrap">
          <div class="people-strip-label">
            <span>אנשים</span>
            <span class="badge">מזהים פנים…</span>
          </div>
          <p class="empty" style="padding:12px 16px">עוד רגע — מזהים פנים באלבום.</p>
        </div>`;
      return;
    }

    if (meta.status === "failed") {
      region.innerHTML = `
        <div class="people-strip-wrap">
          <div class="people-strip-label">
            <span>אנשים</span>
            <span class="badge badge-warn">שגיאה</span>
          </div>
          <p class="empty" style="padding:12px 16px">לא הצלחנו לזהות פנים כרגע.</p>
        </div>`;
      return;
    }

    const people = FaceMock.getPeople(false);
    region.innerHTML = `
      <div class="people-strip-wrap">
        <div class="people-strip-label">
          <span>אנשים</span>
          <span class="badge badge-ok">${people.length}</span>
        </div>
        <div class="people-strip" role="list">
          ${people
            .map(
              (p) => `
            <button type="button" class="person-chip ${
              activePersonId === p.id ? "is-active" : ""
            }" data-person="${p.id}" role="listitem" aria-pressed="${
                activePersonId === p.id
              }">
              <img class="person-chip__avatar" src="${p.avatar}" alt="" />
              <div class="person-chip__name">${escapeHtml(p.name)}</div>
            </button>`
            )
            .join("")}
        </div>
      </div>`;

    region.querySelectorAll("[data-person]").forEach((btn) => {
      btn.addEventListener("click", () => {
        const id = Number(btn.getAttribute("data-person"));
        activePersonId = activePersonId === id ? null : id;
        render();
      });
    });
  }

  function renderFilter() {
    const bar = $("#filterBar");
    if (!activePersonId) {
      bar.hidden = true;
      bar.innerHTML = "";
      return;
    }
    const person = FaceMock.getPerson(activePersonId);
    bar.hidden = false;
    bar.className = "filter-bar";
    bar.innerHTML = `
      <span>תמונות של ${escapeHtml(person?.name || "")}</span>
      <button type="button" id="clearFilter">הצג הכל</button>`;
    $("#clearFilter").onclick = () => {
      activePersonId = null;
      render();
    };
  }

  function renderMasonry() {
    const list = activePersonId
      ? FaceMock.getPersonAssets(activePersonId)
      : FaceMock.getAssets();
    const masonry = $("#masonry");
    const empty = $("#empty");
    $("#countLabel").textContent = activePersonId
      ? `${list.length} תמונות לאדם זה`
      : `${FaceMock.getAssets().length} תמונות באלבום`;

    if (!list.length) {
      masonry.innerHTML = "";
      empty.hidden = false;
      return;
    }
    empty.hidden = true;
    masonry.innerHTML = list
      .map(
        (a) => `
      <button type="button" class="tile" aria-label="תמונה ${a.id}">
        <img src="${a.fullPath}" alt="" loading="lazy" />
      </button>`
      )
      .join("");
  }

  function openSheet(html) {
    $("#sheet").hidden = false;
    $("#sheetBody").innerHTML = html;
  }

  function closeSheet() {
    $("#sheet").hidden = true;
    sheetMode = null;
  }

  function openFindMe() {
    const meta = FaceMock.faceRecognitionMeta();
    if (!meta.enabled) return;
    sheetMode = "capture";
    openSheet(`
      <h2 id="sheetTitle">מצא אותי באלבום</h2>
      <p class="hint">מעלים סלפי — נזהה את <strong>הפרופיל</strong> שלכם באלבום, ואז נציג את התמונות שלכם.</p>
      <div class="sheet-actions">
        <button type="button" class="btn btn-primary" id="doSelfie">העלאת סלפי (סימולציה)</button>
        <button type="button" class="btn btn-ghost" id="pickPeople">בחירה מרשימת אנשים</button>
        <button type="button" class="btn btn-ghost" id="cancelSheet">ביטול</button>
      </div>
      <p class="privacy">הווקטור של הפנים נשמר רק לאירוע זה ונמחק עם האלבום. לא נשמרת תמונת הסלפי.</p>
    `);
    $("#doSelfie").onclick = runSelfie;
    $("#pickPeople").onclick = () => {
      closeSheet();
      window.scrollTo({ top: 0, behavior: "smooth" });
    };
    $("#cancelSheet").onclick = closeSheet;
  }

  function runSelfie() {
    sheetMode = "loading";
    openSheet(`
      <h2 id="sheetTitle">מזהים…</h2>
      <p class="hint">מחפשים התאמה מול פרופילי האנשים (לא מול כל תמונה).</p>
      <div class="selfie-preview" aria-hidden="true"></div>
    `);
    setTimeout(() => {
      const result = FaceMock.searchSelfie();
      if (!result.ok) {
        openSheet(`
          <h2 id="sheetTitle">לא מצאנו התאמה</h2>
          <p class="hint">נסו סלפי ברור יותר מלפנים, או בחרו מרשימת האנשים.</p>
          <div class="sheet-actions">
            <button type="button" class="btn btn-primary" id="retrySelfie">נסו שוב</button>
            <button type="button" class="btn btn-ghost" id="cancelSheet">סגירה</button>
          </div>
        `);
        $("#retrySelfie").onclick = openFindMe;
        $("#cancelSheet").onclick = closeSheet;
        return;
      }
      openSheet(`
        <h2 id="sheetTitle">מצאנו אותך</h2>
        <div class="match-card">
          <img src="${result.person.avatar}" alt="" />
          <div>
            <strong>${escapeHtml(result.person.name)}</strong>
            <span>${result.person.photoCount} תמונות · דמיון ${result.similarity}%</span>
          </div>
        </div>
        <div class="sheet-actions">
          <button type="button" class="btn btn-primary" id="showPerson">הצגת התמונות שלי</button>
          <button type="button" class="btn btn-ghost" id="cancelSheet">סגירה</button>
        </div>
      `);
      $("#showPerson").onclick = () => {
        activePersonId = result.person.id;
        closeSheet();
        render();
      };
      $("#cancelSheet").onclick = closeSheet;
    }, 700);
  }

  function render() {
    renderPeople();
    renderFilter();
    renderMasonry();
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  $("#findMeBtn").addEventListener("click", openFindMe);
  $("#sheet").addEventListener("click", (e) => {
    if (e.target.id === "sheet") closeSheet();
  });

  document.querySelectorAll("#devToggles [data-plan]").forEach((btn) => {
    btn.addEventListener("click", () => {
      FaceMock.setPlan(btn.getAttribute("data-plan"));
      activePersonId = null;
      render();
    });
  });
  document.querySelectorAll("#devToggles [data-status]").forEach((btn) => {
    btn.addEventListener("click", () => {
      FaceMock.setIndexStatus(btn.getAttribute("data-status"));
      render();
    });
  });

  render();
})();
