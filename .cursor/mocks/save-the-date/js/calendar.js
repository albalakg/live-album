/**
 * Add to calendar — Google URL + .ics download (product contract for later port).
 */
(function (global) {
  "use strict";

  function toUtcStamp(date) {
    const y = date.getUTCFullYear();
    const m = String(date.getUTCMonth() + 1).padStart(2, "0");
    const d = String(date.getUTCDate()).padStart(2, "0");
    const h = String(date.getUTCHours()).padStart(2, "0");
    const min = String(date.getUTCMinutes()).padStart(2, "0");
    const s = String(date.getUTCSeconds()).padStart(2, "0");
    return `${y}${m}${d}T${h}${min}${s}Z`;
  }

  function parseRange(content) {
    const start = new Date(content.eventDate);
    if (Number.isNaN(start.getTime())) return null;
    let end;
    if (content.endDate) {
      end = new Date(content.endDate);
      if (Number.isNaN(end.getTime())) end = new Date(start.getTime() + 3 * 3600000);
    } else {
      end = new Date(start.getTime() + 3 * 3600000);
    }
    return { start, end };
  }

  function locationLine(content) {
    return [content.venue, content.city].filter(Boolean).join(", ");
  }

  function googleUrl(content) {
    const range = parseRange(content);
    if (!range) return "#";
    const params = new URLSearchParams({
      action: "TEMPLATE",
      text: content.title || "Save the Date",
      dates: `${toUtcStamp(range.start)}/${toUtcStamp(range.end)}`,
      details: content.calendarNote || content.message || "",
      location: locationLine(content),
    });
    return `https://calendar.google.com/calendar/render?${params.toString()}`;
  }

  function icsEscape(str) {
    return String(str || "")
      .replace(/\\/g, "\\\\")
      .replace(/\n/g, "\\n")
      .replace(/,/g, "\\,")
      .replace(/;/g, "\\;");
  }

  function buildIcs(content) {
    const range = parseRange(content);
    if (!range) return "";
    const uid = `std-${Date.now()}@snapshare.app`;
    const lines = [
      "BEGIN:VCALENDAR",
      "VERSION:2.0",
      "PRODID:-//SnapShare//SaveTheDate//HE",
      "CALSCALE:GREGORIAN",
      "METHOD:PUBLISH",
      "BEGIN:VEVENT",
      `UID:${uid}`,
      `DTSTAMP:${toUtcStamp(new Date())}`,
      `DTSTART:${toUtcStamp(range.start)}`,
      `DTEND:${toUtcStamp(range.end)}`,
      `SUMMARY:${icsEscape(content.title || "Save the Date")}`,
      `DESCRIPTION:${icsEscape(content.calendarNote || content.message || "")}`,
      `LOCATION:${icsEscape(locationLine(content))}`,
      "END:VEVENT",
      "END:VCALENDAR",
    ];
    return lines.join("\r\n");
  }

  function downloadIcs(content) {
    const body = buildIcs(content);
    if (!body) return;
    const blob = new Blob([body], { type: "text/calendar;charset=utf-8" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    const safe = (content.title || "save-the-date").replace(/[^\w\u0590-\u05FF-]+/g, "-");
    a.href = url;
    a.download = `${safe}.ics`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
  }

  global.StdCalendar = {
    googleUrl,
    buildIcs,
    downloadIcs,
    parseRange,
  };
})(window);
