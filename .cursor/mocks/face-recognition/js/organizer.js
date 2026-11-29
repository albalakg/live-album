(function () {
  const main = document.getElementById("main");
  let selectedId = null;
  let mergeOpen = false;

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");
  }

  function statusBadge() {
    const meta = FaceMock.faceRecognitionMeta();
    if (!meta.enabled) return `<span class="badge badge-warn">Classic</span>`;
    if (meta.status === "indexing") return `<span class="badge">מזהים פנים…</span>`;
    if (meta.status === "failed") return `<span class="badge badge-warn">נכשל</span>`;
    return `<span class="badge badge-ok">מוכן</span>`;
  }

  function render() {
    const meta = FaceMock.faceRecognitionMeta();

    if (!meta.enabled) {
      main.innerHTML = `
        <header class="page-head">
          <p class="kicker" style="margin:0 0 4px;color:var(--faint);font-size:.8rem;font-weight:700">ניהול מדיה</p>
          <h1>אנשים באלבום</h1>
          <p class="lede">זיהוי פנים, פרופילים וחיפוש סלפי לאורחים — במסלול פרימיום.</p>
        </header>
        <div class="locked-panel">
          <h3>זמין בפרימיום</h3>
          <p>שדרוג מאפשר זיהוי אנשים באלבום, חיפוש סלפי לאורחים, וניהול שמות / מיזוג / הסתרה.</p>
          <button type="button" class="btn btn-primary" disabled>שדרוג לחבילה</button>
        </div>`;
      return;
    }

    const people = FaceMock.getPeople(true);
    const selected = selectedId ? FaceMock.getPerson(selectedId) : null;

    main.innerHTML = `
      <header class="page-head">
        <p class="kicker" style="margin:0 0 4px;color:var(--faint);font-size:.8rem;font-weight:700">ניהול מדיה</p>
        <h1>אנשים באלבום</h1>
        <p class="lede">שינוי שם, מיזוג כפילויות והסתרה מאורחים. הסלפי של האורח מזהה אדם ואז טוען תמונות מהמסד.</p>
      </header>
      <div class="status-row">
        ${statusBadge()}
        <span style="font-size:.85rem;color:var(--muted)">${people.length} פרופילים</span>
        ${
          meta.status === "failed"
            ? `<button type="button" class="btn btn-ghost" id="reclusterBtn">ניסיון זיהוי מחדש</button>`
            : ""
        }
      </div>
      ${
        meta.status === "indexing"
          ? `<p class="lede">מזהים פנים בתמונות… אפשר לחזור עוד רגע.</p>`
          : ""
      }
      <div class="people-grid">
        ${people
          .map(
            (p) => `
          <button type="button" class="person-card ${
            selectedId === p.id ? "is-selected" : ""
          }" data-id="${p.id}">
            <img src="${p.avatar}" alt="" />
            <strong>${escapeHtml(p.name)}</strong>
            <div class="meta">${p.photoCount} תמונות${
              p.isHidden ? " · מוסתר מאורחים" : ""
            }</div>
            ${p.isHidden ? `<span class="badge badge-warn" style="margin-top:8px">מוסתר</span>` : ""}
          </button>`
          )
          .join("")}
      </div>
      <div id="detail"></div>
    `;

    main.querySelectorAll("[data-id]").forEach((btn) => {
      btn.addEventListener("click", () => {
        selectedId = Number(btn.getAttribute("data-id"));
        mergeOpen = false;
        render();
      });
    });

    const recluster = document.getElementById("reclusterBtn");
    if (recluster) {
      recluster.onclick = () => {
        FaceMock.setIndexStatus("indexing");
        render();
        setTimeout(() => {
          FaceMock.setIndexStatus("ready");
          render();
        }, 900);
      };
    }

    if (selected) {
      renderDetail(selected, people);
    }
  }

  function renderDetail(person, allPeople) {
    const box = document.getElementById("detail");
    const photos = FaceMock.getPersonAssets(person.id);
    const others = allPeople.filter((p) => p.id !== person.id);

    box.className = "detail";
    box.innerHTML = `
      <div class="detail-head">
        <div>
          <h3>${escapeHtml(person.name)}</h3>
          <div class="meta" style="color:var(--muted);font-size:.85rem">
            ${person.photoCount} תמונות
            ${person.isHidden ? " · מוסתר מאורחים" : ""}
          </div>
        </div>
        <div class="detail-actions">
          <button type="button" class="btn btn-ghost" id="toggleHide">
            ${person.isHidden ? "הצג לאורחים" : "הסתר מאורחים"}
          </button>
          <button type="button" class="btn btn-ghost" id="toggleMerge">מיזוג…</button>
        </div>
      </div>
      <div class="rename-row">
        <input type="text" id="renameInput" value="${escapeHtml(
          person.name
        )}" aria-label="שם" />
        <button type="button" class="btn btn-primary" id="saveName">שמירה</button>
      </div>
      <div id="mergeBox"></div>
      <div class="detail-photos">
        ${photos
          .map((a) => `<img src="${a.fullPath}" alt="תמונה ${a.id}" />`)
          .join("")}
      </div>
    `;

    document.getElementById("saveName").onclick = () => {
      FaceMock.renamePerson(person.id, document.getElementById("renameInput").value);
      render();
    };
    document.getElementById("toggleHide").onclick = () => {
      FaceMock.setHidden(person.id, !person.isHidden);
      render();
    };
    document.getElementById("toggleMerge").onclick = () => {
      mergeOpen = !mergeOpen;
      renderMerge(person, others);
    };

    if (mergeOpen) renderMerge(person, others);
  }

  function renderMerge(person, others) {
    const mergeBox = document.getElementById("mergeBox");
    if (!mergeBox) return;
    if (!mergeOpen) {
      mergeBox.innerHTML = "";
      return;
    }
    mergeBox.innerHTML = `
      <div class="merge-box">
        <strong>מיזוג «${escapeHtml(person.name)}» לתוך</strong>
        <select id="mergeTarget">
          ${others
            .map((p) => `<option value="${p.id}">${escapeHtml(p.name)}</option>`)
            .join("")}
        </select>
        <button type="button" class="btn btn-danger" id="doMerge">מיזוג ומחיקת הכפילות</button>
      </div>
    `;
    document.getElementById("doMerge").onclick = () => {
      const target = Number(document.getElementById("mergeTarget").value);
      FaceMock.mergePeople(person.id, target);
      selectedId = target;
      mergeOpen = false;
      render();
    };
  }

  document.querySelectorAll("#devToggles [data-plan]").forEach((btn) => {
    btn.addEventListener("click", () => {
      FaceMock.setPlan(btn.getAttribute("data-plan"));
      selectedId = null;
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
