#!/usr/bin/env python3
"""Screenshots + WCAG contrast audit for the SnapShare admin mock."""

from __future__ import annotations

import json
import os
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = os.environ.get("ADMIN_MOCK_URL", "http://127.0.0.1:5174")
OUT = Path(os.environ.get("ADMIN_SHOTS_DIR", "/workspace/snapshare/phase1-shots/admin-mock"))
OUT.mkdir(parents=True, exist_ok=True)

CONTRAST_JS = r"""
() => {
  function parse(c) {
    if (!c || c === "transparent") return null;
    const m = c.match(/rgba?\(([^)]+)\)/);
    if (!m) return null;
    const p = m[1].split(",").map((x) => parseFloat(x.trim()));
    return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 };
  }
  function lum(c) {
    const f = (v) => {
      v /= 255;
      return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
    };
    return 0.2126 * f(c.r) + 0.7152 * f(c.g) + 0.0722 * f(c.b);
  }
  function blend(top, bot) {
    const a = Math.max(0, Math.min(1, top.a));
    return {
      r: top.r * a + bot.r * (1 - a),
      g: top.g * a + bot.g * (1 - a),
      b: top.b * a + bot.b * (1 - a),
      a: 1,
    };
  }
  function visible(el) {
    const cs = getComputedStyle(el);
    if (cs.display === "none" || cs.visibility === "hidden" || Number(cs.opacity) === 0) return false;
    const r = el.getBoundingClientRect();
    if (r.width < 1 || r.height < 1) return false;
    if (!el.offsetParent && cs.position !== "fixed" && cs.position !== "sticky") {
      // dialog / toast / banner may be fixed; already handled
      if (cs.position !== "absolute") return false;
    }
    return true;
  }
  function bgOf(el) {
    const stack = [];
    let e = el;
    let hasImg = false;
    while (e && e !== document.documentElement) {
      const cs = getComputedStyle(e);
      if (cs.backgroundImage && cs.backgroundImage !== "none" && cs.backgroundImage.includes("gradient")) {
        hasImg = true;
      }
      const c = parse(cs.backgroundColor);
      if (c && c.a > 0) {
        stack.push(c);
        if (c.a >= 0.99) break;
      }
      e = e.parentElement;
    }
    let base = { r: 243, g: 238, b: 230, a: 1 }; // ivory fallback
    for (let i = stack.length - 1; i >= 0; i--) base = blend(stack[i], base);
    return { c: base, img: hasImg };
  }
  function ratio(fg, bg) {
    const L1 = lum(fg), L2 = lum(bg);
    return (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
  }
  function hex(c) {
    const n = (v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, "0");
    return `#${n(c.r)}${n(c.g)}${n(c.b)}`;
  }
  function add(out, el, fg, bg, kind, text, need) {
    const r = ratio(fg, bg);
    if (r + 1e-9 >= need) return;
    const cls = (el.className && typeof el.className === "string") ? el.className.slice(0, 80) : el.tagName;
    out.push({
      ratio: Number(r.toFixed(2)),
      need,
      kind,
      text: (text || "").slice(0, 60),
      el: `${el.tagName.toLowerCase()}${el.id ? "#" + el.id : ""} .${cls}`.trim(),
      fg: hex(fg),
      bg: hex(bg),
    });
  }

  const out = [];
  const seen = new Set();

  document.querySelectorAll("body *").forEach((el) => {
    if (!visible(el)) return;
    const cs = getComputedStyle(el);
    const { c: bg } = bgOf(el);

    let text = "";
    el.childNodes.forEach((n) => {
      if (n.nodeType === 3) text += n.textContent;
    });
    text = text.replace(/\s+/g, " ").trim();
    if (text) {
      let fg = parse(cs.color);
      if (fg) {
        fg = blend(fg, bg);
        const size = parseFloat(cs.fontSize);
        const bold = parseInt(cs.fontWeight, 10) >= 700;
        const large = size >= 24 || (size >= 18.66 && bold);
        add(out, el, fg, bg, "text", text, large ? 3 : 4.5);
      }
    }

    if (el.tagName === "SVG" || el.tagName === "PATH" || el.tagName === "CIRCLE" || el.tagName === "RECT" || el.tagName === "LINE") {
      const svgCs = getComputedStyle(el);
      const candidates = [svgCs.color, svgCs.fill, svgCs.stroke];
      for (const raw of candidates) {
        if (!raw || raw === "none" || raw === "transparent") continue;
        let fg = parse(raw);
        if (!fg || fg.a < 0.15) continue;
        fg = blend(fg, bg);
        const key = `${el.tagName}-${hex(fg)}-${hex(bg)}-${el.getBoundingClientRect().x.toFixed(0)}`;
        if (seen.has(key)) continue;
        seen.add(key);
        add(out, el, fg, bg, "icon", "svg", 3);
      }
    }
  });

  return out;
}
"""

PAGES = [
    ("local-dashboard", "/", "local"),
    ("local-users", "/users", "local"),
    ("local-user-detail", "/users/11", "local"),
    ("local-events", "/events", "local"),
    ("local-event-detail", "/events/101", "local"),
    ("prod-dashboard", "/", "prod"),
    ("prod-users", "/users", "prod"),
    ("prod-user-detail", "/users/11", "prod"),
    ("prod-events", "/events", "prod"),
    ("prod-event-detail", "/events/101", "prod"),
]


def wait_ready(page):
    page.wait_for_load_state("networkidle")
    page.evaluate("() => document.fonts && document.fonts.ready")
    page.wait_for_timeout(250)


def ensure_env(page, env: str):
    current = page.get_attribute(".admin-shell", "data-env")
    if current == env:
        return
    if env == "prod":
        page.click('.env-switch-btn[data-env="prod"]')
        page.wait_for_selector(".dialog-card.is-prod-confirm")
        page.click(".dialog-card.is-prod-confirm .action-button-danger")
        page.wait_for_selector('.admin-shell[data-env="prod"]')
    else:
        page.click('.env-switch-btn[data-env="local"]')
        page.wait_for_selector('.admin-shell[data-env="local"]')
    page.wait_for_timeout(200)


def shot(page, name: str):
    path = OUT / f"{name}.png"
    page.screenshot(path=str(path), full_page=True)
    print(f"wrote {path}")
    return path


def audit(page, label: str, findings: list):
    fails = page.evaluate(CONTRAST_JS)
    print(f"contrast {label}: {len(fails)} fail(s)")
    for item in fails:
        item["screen"] = label
        findings.append(item)
        print(f"  {item['ratio']:.2f} need {item['need']} {item['kind']} {item['fg']} on {item['bg']} :: {item['text']} :: {item['el']}")
    return fails


def hover_audit(page, selector: str, label: str, findings: list):
    loc = page.locator(selector).first
    if loc.count() == 0:
        return
    loc.hover()
    page.wait_for_timeout(150)
    audit(page, label, findings)


def main():
    findings: list = []
    with sync_playwright() as p:
        browser = p.chromium.launch(
            executable_path="/usr/bin/google-chrome",
            args=["--no-sandbox", "--font-render-hinting=none"],
        )
        page = browser.new_page(viewport={"width": 1440, "height": 900}, device_scale_factor=1)
        page.goto(BASE + "/", wait_until="networkidle")
        wait_ready(page)

        # --- LOCAL screens ---
        ensure_env(page, "local")
        for name, path, env in PAGES:
            if env != "local":
                continue
            page.goto(BASE + path, wait_until="networkidle")
            wait_ready(page)
            ensure_env(page, "local")
            shot(page, name)
            audit(page, name, findings)

        # edit dialog
        page.goto(BASE + "/users/11", wait_until="networkidle")
        wait_ready(page)
        ensure_env(page, "local")
        page.get_by_role("button", name="עריכת שם ואימייל").click()
        page.wait_for_selector(".dialog-card")
        shot(page, "local-user-edit-dialog")
        audit(page, "local-user-edit-dialog", findings)
        page.keyboard.press("Escape")
        # close by clicking backdrop if still open
        if page.locator(".dialog-card").count():
            page.locator(".dialog-card button:has-text('ביטול')").click()

        # change package dialog
        page.goto(BASE + "/events/101", wait_until="networkidle")
        wait_ready(page)
        page.get_by_role("button", name="שינוי חבילה").click()
        page.wait_for_selector(".dialog-card")
        shot(page, "local-event-package-dialog")
        audit(page, "local-event-package-dialog", findings)
        page.locator(".dialog-card button:has-text('ביטול')").click()

        # hover / selected states on local users
        page.goto(BASE + "/users", wait_until="networkidle")
        wait_ready(page)
        hover_audit(page, ".data-table tbody tr", "local-users-row-hover", findings)
        page.locator(".filter-chip", has_text="פרימיום").click()
        page.wait_for_timeout(100)
        shot(page, "local-users-filtered")
        audit(page, "local-users-filtered-selected", findings)
        hover_audit(page, ".nav-link", "local-nav-hover", findings)
        hover_audit(page, ".action-button-ghost", "local-ghost-btn-hover", findings)

        # prod confirm dialog
        page.goto(BASE + "/", wait_until="networkidle")
        wait_ready(page)
        ensure_env(page, "local")
        page.click('.env-switch-btn[data-env="prod"]')
        page.wait_for_selector(".dialog-card.is-prod-confirm")
        shot(page, "local-prod-confirm-dialog")
        audit(page, "local-prod-confirm-dialog", findings)
        page.click(".dialog-card.is-prod-confirm .action-button-danger")
        page.wait_for_selector('.admin-shell[data-env="prod"]')
        wait_ready(page)

        # --- PROD screens ---
        for name, path, env in PAGES:
            if env != "prod":
                continue
            page.goto(BASE + path, wait_until="networkidle")
            wait_ready(page)
            ensure_env(page, "prod")
            shot(page, name)
            audit(page, name, findings)

        # disabled tooltip on prod user detail
        page.goto(BASE + "/users/11", wait_until="networkidle")
        wait_ready(page)
        ensure_env(page, "prod")
        hover_audit(page, ".has-tooltip", "prod-disabled-tooltip", findings)
        # wait for tooltip visible then screenshot
        page.locator(".has-tooltip").first.hover()
        page.wait_for_timeout(200)
        shot(page, "prod-user-detail-readonly-tooltip")
        audit(page, "prod-user-detail-readonly-tooltip", findings)

        # prod event detail with disabled toggles
        page.goto(BASE + "/events/101", wait_until="networkidle")
        wait_ready(page)
        ensure_env(page, "prod")
        page.locator(".toggle-button").first.hover()
        page.wait_for_timeout(200)
        shot(page, "prod-event-detail-toggle-tooltip")
        audit(page, "prod-event-detail-toggle-tooltip", findings)

        # selected chip in prod
        page.goto(BASE + "/events", wait_until="networkidle")
        wait_ready(page)
        ensure_env(page, "prod")
        page.locator(".filter-chip", has_text="חתונה").click()
        page.wait_for_timeout(100)
        shot(page, "prod-events-filtered")
        audit(page, "prod-events-filtered-selected", findings)

        browser.close()

    report = {
        "fail_count": len(findings),
        "screens_checked": sorted({f["screen"] for f in findings}) if findings else "all passed; see script coverage",
        "failures": findings,
    }
    report_path = OUT / "contrast-report.json"
    report_path.write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"\nTOTAL FAILURES: {len(findings)}")
    print(f"report: {report_path}")
    return len(findings)


if __name__ == "__main__":
    raise SystemExit(main())
