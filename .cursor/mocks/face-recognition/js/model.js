/** Shared fake event + people for face-recognition mocks. */
(function (global) {
  const PHOTOS = [
    "https://images.unsplash.com/photo-1519741497674-611481863552?w=600&q=80",
    "https://images.unsplash.com/photo-1465495976277-4387d4b0b4c6?w=600&q=80",
    "https://images.unsplash.com/photo-1520854221256-17451cc331bf?w=600&q=80",
    "https://images.unsplash.com/photo-1511285560929-80b456fea0bc?w=600&q=80",
    "https://images.unsplash.com/photo-1522673607200-164d1b6ce486?w=600&q=80",
    "https://images.unsplash.com/photo-1464366400600-7168b8af9bc3?w=600&q=80",
    "https://images.unsplash.com/photo-1519225421980-715cb0215aed?w=600&q=80",
    "https://images.unsplash.com/photo-1478144592103-25e218a04891?w=600&q=80",
    "https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?w=400&q=80&fit=crop&crop=faces",
    "https://images.unsplash.com/photo-1494790108377-be9c29b29330?w=400&q=80&fit=crop&crop=faces",
    "https://images.unsplash.com/photo-1500648767791-00dcc994a43e?w=400&q=80&fit=crop&crop=faces",
    "https://images.unsplash.com/photo-1438761681033-6461ffad8d80?w=400&q=80&fit=crop&crop=faces",
    "https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?w=400&q=80&fit=crop&crop=faces",
    "https://images.unsplash.com/photo-1544005313-94ddf0286df2?w=400&q=80&fit=crop&crop=faces",
  ];

  const assets = Array.from({ length: 18 }, (_, i) => ({
    id: i + 1,
    fullPath: PHOTOS[i % PHOTOS.length],
    type: "image",
  }));

  /** @type {Array<{id:number,name:string,avatar:string,isHidden:boolean,assetIds:number[]}>} */
  let people = [
    {
      id: 1,
      name: "נועה",
      avatar: PHOTOS[9],
      isHidden: false,
      assetIds: [1, 3, 5, 8, 12],
    },
    {
      id: 2,
      name: "יואב",
      avatar: PHOTOS[8],
      isHidden: false,
      assetIds: [2, 4, 6, 10, 14],
    },
    {
      id: 3,
      name: "אורח 3",
      avatar: PHOTOS[10],
      isHidden: false,
      assetIds: [7, 9, 11],
    },
    {
      id: 4,
      name: "מיכל",
      avatar: PHOTOS[11],
      isHidden: false,
      assetIds: [13, 15, 1, 17],
    },
    {
      id: 5,
      name: "דני",
      avatar: PHOTOS[12],
      isHidden: true,
      assetIds: [16, 18, 2],
    },
    {
      id: 6,
      name: "אורח 6",
      avatar: PHOTOS[13],
      isHidden: false,
      assetIds: [3, 8, 11, 16],
    },
  ];

  let plan = "premium"; // premium | classic
  let indexStatus = "ready"; // indexing | ready | failed

  const api = {
    getPlan() {
      return plan;
    },
    setPlan(p) {
      plan = p;
      persist();
    },
    getIndexStatus() {
      return indexStatus;
    },
    setIndexStatus(s) {
      indexStatus = s;
      persist();
    },
    getAssets() {
      return assets.slice();
    },
    getAsset(id) {
      return assets.find((a) => a.id === id);
    },
    getPeople(includeHidden) {
      return people
        .filter((p) => includeHidden || !p.isHidden)
        .map((p) => ({
          ...p,
          photoCount: p.assetIds.length,
        }));
    },
    getPerson(id) {
      const p = people.find((x) => x.id === Number(id));
      if (!p) return null;
      return { ...p, photoCount: p.assetIds.length };
    },
    getPersonAssets(id) {
      const p = api.getPerson(id);
      if (!p) return [];
      return p.assetIds
        .map((aid) => api.getAsset(aid))
        .filter(Boolean);
    },
    /**
     * Cost-smart path: selfie matches a person profile first.
     * Mock: always maps to person 1 (נועה) when premium+ready.
     */
    searchSelfie() {
      if (plan !== "premium") {
        return { ok: false, code: "not_premium" };
      }
      if (indexStatus !== "ready") {
        return { ok: false, code: "not_ready", status: indexStatus };
      }
      const person = api.getPerson(1);
      if (!person || person.isHidden) {
        return { ok: false, code: "no_match" };
      }
      return {
        ok: true,
        person,
        assets: api.getPersonAssets(person.id),
        similarity: 94.2,
      };
    },
    renamePerson(id, name) {
      const p = people.find((x) => x.id === Number(id));
      if (!p) return false;
      p.name = String(name || "").trim() || p.name;
      persist();
      return true;
    },
    setHidden(id, hidden) {
      const p = people.find((x) => x.id === Number(id));
      if (!p) return false;
      p.isHidden = !!hidden;
      persist();
      return true;
    },
    mergePeople(sourceId, targetId) {
      const src = people.find((x) => x.id === Number(sourceId));
      const tgt = people.find((x) => x.id === Number(targetId));
      if (!src || !tgt || src.id === tgt.id) return false;
      const set = new Set(tgt.assetIds.concat(src.assetIds));
      tgt.assetIds = [...set];
      people = people.filter((x) => x.id !== src.id);
      persist();
      return true;
    },
    faceRecognitionMeta() {
      return {
        enabled: plan === "premium",
        status: plan === "premium" ? indexStatus : "disabled",
      };
    },
  };

  const KEY = "snapshare.faceRecognitionMock.v1";

  function persist() {
    try {
      localStorage.setItem(
        KEY,
        JSON.stringify({
          plan,
          indexStatus,
          people: people.map((p) => ({
            id: p.id,
            name: p.name,
            isHidden: p.isHidden,
            assetIds: p.assetIds,
            avatar: p.avatar,
          })),
        })
      );
    } catch (_) {}
  }

  function hydrate() {
    try {
      const raw = localStorage.getItem(KEY);
      if (!raw) return;
      const data = JSON.parse(raw);
      if (data.plan) plan = data.plan;
      if (data.indexStatus) indexStatus = data.indexStatus;
      if (Array.isArray(data.people) && data.people.length) {
        people = data.people;
      }
    } catch (_) {}
  }

  hydrate();
  global.FaceMock = api;
})(window);
