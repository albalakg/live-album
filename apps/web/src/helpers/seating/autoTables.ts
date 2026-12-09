/**
 * "Add tables for the guest count": pure maths + placement, no Vue and no API.
 * The dialog shows the numbers, SeatingBoard.addTables() applies them as ONE undoable step,
 * and the normal autosave persists the result.
 */
import { applySize, Box, clamp, contentBounds, GRID, isSeatable, MAX_SEATS, MIN_SEATS, newTable, PAD, party, snap } from "./engine";
import { CrmGuest, SeatTable, TableShape, Fixture } from "./types";

/** Same ceiling as the API (config/seating.php max_tables, SaveSeatingPlanRequest). */
export const MAX_TABLES = 200;
/** Empty space kept around every new table (on top of the chair ring that is part of the table box). */
export const TABLE_GAP = 48;
/** Spare seats when the host ticks the buffer option. */
export const BUFFER_RATE = 0.05;

export interface TableSpec {
  shape: TableShape;
  seats: number;
  /** Long rectangle ("שולחן אבירים"): same shape as a rect table, only longer than it is wide. */
  knight: boolean;
}

export interface TablePreset extends TableSpec {
  id: string;
  title: string;
}

export const TABLE_PRESETS: TablePreset[] = [
  { id: "round10", title: "עגול", shape: "round", seats: 10, knight: false },
  { id: "round12", title: "עגול", shape: "round", seats: 12, knight: false },
  { id: "rect8", title: "מלבני", shape: "rect", seats: 8, knight: false },
  { id: "knight16", title: "שולחן אבירים", shape: "rect", seats: 16, knight: true },
];

export const DEFAULT_SPEC: TableSpec = { shape: "round", seats: 10, knight: false };

/** Long rectangle: fixed depth, length grows with the seat count (16 seats = 320 x 130). */
export const KNIGHT_H = 130;

export function isKnightBox(t: Pick<SeatTable, "shape" | "w" | "h">): boolean {
  return t.shape === "rect" && t.w >= t.h * 2;
}

export function specKey(s: TableSpec): string {
  return `${s.shape}:${s.seats}:${s.knight ? "k" : ""}`;
}

export function sameSpec(a: TableSpec, b: TableSpec): boolean {
  return specKey(a) === specKey(b);
}

/** The table type that already appears most on the map (ties go to the one used first); round 10 for an empty map. */
export function mostCommonSpec(tables: Pick<SeatTable, "shape" | "seats" | "w" | "h">[]): TableSpec {
  if (!tables.length) return { ...DEFAULT_SPEC };
  const tally = new Map<string, { spec: TableSpec; n: number }>();
  tables.forEach((t) => {
    const spec: TableSpec = { shape: t.shape, seats: clamp(MIN_SEATS, MAX_SEATS, t.seats), knight: isKnightBox(t) };
    const k = specKey(spec);
    const row = tally.get(k);
    if (row) row.n += 1;
    else tally.set(k, { spec, n: 1 });
  });
  let best: { spec: TableSpec; n: number } | undefined;
  tally.forEach((row) => {
    if (!best || row.n > best.n) best = row;
  });
  const winner = best as { spec: TableSpec; n: number } | undefined;
  return winner ? { ...winner.spec } : { ...DEFAULT_SPEC };
}

/* ───────── who counts ───────── */

export interface GuestCounts {
  /** status 1: confirmed */
  confirmed: number;
  /** status 3: maybe */
  maybe: number;
  /** status 0: invited, not answered yet */
  pending: number;
  /** declined / cancelled are never counted */
  total: number;
  /** biggest single invitation among the counted ones (a party never splits across tables) */
  biggestParty: number;
}

export interface CountOptions {
  /** status 3 ("maybe"). Default: counted. */
  includeMaybe?: boolean;
  /** status 0 (invited, no answer yet). Default: counted. */
  includePending?: boolean;
}

/**
 * People (sum of party_size) per status. Confirmed guests are always counted; "maybe" and "not answered yet" are
 * counted by default and can be switched off (both off = confirmed only). Declined and cancelled never count.
 */
export function countGuests(guests: CrmGuest[], opts: CountOptions = {}): GuestCounts {
  const includeMaybe = opts.includeMaybe !== false;
  const includePending = opts.includePending !== false;
  const out: GuestCounts = { confirmed: 0, maybe: 0, pending: 0, total: 0, biggestParty: 0 };
  guests.forEach((g) => {
    if (!isSeatable(g)) return;
    const p = party(g);
    let counted = true;
    if (g.status === 1) out.confirmed += p;
    else if (g.status === 3) {
      out.maybe += p;
      counted = includeMaybe;
    } else {
      out.pending += p;
      counted = includePending;
    }
    if (!counted) return;
    out.total += p;
    out.biggestParty = Math.max(out.biggestParty, p);
  });
  return out;
}

/* ───────── how many tables ───────── */

export interface AutoPlan {
  people: number;
  /** people, plus the optional buffer, rounded up */
  target: number;
  existingSeats: number;
  missing: number;
  /** tables that will really be added (after the 200 tables ceiling) */
  add: number;
  /** tables that would be needed, before the ceiling */
  needed: number;
  capped: boolean;
  seatsAdded: number;
  seatsAfter: number;
  /** seats left over after everyone sits */
  spare: number;
}

export function planTables(people: number, existingSeats: number, tableCount: number, seatsPerTable: number, buffer: boolean): AutoPlan {
  const seats = clamp(MIN_SEATS, MAX_SEATS, Math.round(seatsPerTable) || MIN_SEATS);
  const target = Math.ceil(Math.max(0, people) * (buffer ? 1 + BUFFER_RATE : 1));
  const missing = Math.max(0, target - Math.max(0, existingSeats));
  const needed = missing ? Math.ceil(missing / seats) : 0;
  const room = Math.max(0, MAX_TABLES - tableCount);
  const add = Math.min(needed, room);
  const seatsAdded = add * seats;
  const seatsAfter = existingSeats + seatsAdded;
  return { people, target, existingSeats, missing, add, needed, capped: add < needed, seatsAdded, seatsAfter, spare: Math.max(0, seatsAfter - Math.max(0, people)) };
}

/* ───────── table geometry ───────── */

/** A fresh, un-positioned table of this type. Same shapes as the "+ שולחן" buttons, so chairs look identical. */
export function buildTable(spec: TableSpec, label: string): SeatTable {
  const seats = clamp(MIN_SEATS, MAX_SEATS, Math.round(spec.seats));
  const t = newTable(spec.shape, 1, 0, 0);
  t.label = label;
  t.seats = seats;
  t.x = 0;
  t.y = 0;
  applySize(t);
  if (spec.shape === "rect" && spec.knight) {
    t.w = Math.max(KNIGHT_H * 2, PAD * 2 + clamp(100, 560, Math.round(seats * 16.75)));
    t.h = KNIGHT_H;
  }
  return t;
}

function rotatedBox(b: Box & { rot?: number }): Box {
  const r = (((b.rot || 0) % 180) * Math.PI) / 180;
  if (!r) return { x: b.x, y: b.y, w: b.w, h: b.h };
  const c = Math.abs(Math.cos(r));
  const s = Math.abs(Math.sin(r));
  const w = b.w * c + b.h * s;
  const h = b.w * s + b.h * c;
  return { x: b.x + b.w / 2 - w / 2, y: b.y + b.h / 2 - h / 2, w, h };
}

function overlaps(a: Box, b: Box, pad: number): boolean {
  return !(a.x + a.w + pad <= b.x || b.x + b.w + pad <= a.x || a.y + a.h + pad <= b.y || b.y + b.h + pad <= a.y);
}

/**
 * Top-left positions for `count` tables of size w x h, laid out in rows BELOW everything that is already on the map
 * (tables and fixtures), starting at the left edge of the existing layout. Nothing existing moves, and every spot is
 * checked against all existing items (rotation included) and against the spots already handed out.
 * On an empty map the grid starts where starterLayout() starts its tables.
 */
export function placeBelow(count: number, w: number, h: number, tables: SeatTable[], fixtures: Fixture[]): { x: number; y: number }[] {
  if (count <= 0) return [];
  const obstacles = tables.map(rotatedBox).concat(fixtures.map(rotatedBox));
  const empty = !obstacles.length;
  const pitchX = Math.max(w, 168) + TABLE_GAP;
  const pitchY = h + TABLE_GAP;
  const b = empty ? { x: 480, y: 560, w: 0, h: 0 } : contentBounds(obstacles, []);
  const startX = snap(b.x);
  const startY = empty ? b.y : snap(b.y + b.h + TABLE_GAP, GRID);
  const cols = empty
    ? count <= 6 ? 3 : count <= 12 ? 4 : count <= 20 ? 5 : 6
    : clamp(3, 12, Math.floor((b.w + TABLE_GAP) / pitchX) || 3);
  const out: { x: number; y: number }[] = [];
  const placed: Box[] = [];
  let i = 0;
  let guard = 0;
  while (out.length < count && guard++ < 20000) {
    const r = Math.floor(i / cols);
    const c = i % cols;
    i += 1;
    const x = snap(startX + c * pitchX);
    const y = snap(startY + r * pitchY);
    const box: Box = { x, y, w, h };
    if (obstacles.some((o) => overlaps(box, o, TABLE_GAP / 2)) || placed.some((o) => overlaps(box, o, TABLE_GAP / 2))) continue;
    placed.push(box);
    out.push({ x, y });
  }
  return out;
}

/** Everything the board needs: positioned tables with continuing labels ("שולחן 11", "שולחן 12", ...). */
export function buildAutoTables(count: number, spec: TableSpec, firstNumber: number, tables: SeatTable[], fixtures: Fixture[]): SeatTable[] {
  const proto = buildTable(spec, "");
  const spots = placeBelow(count, proto.w, proto.h, tables, fixtures);
  return spots.map((s, i) => {
    const t = buildTable(spec, `שולחן ${firstNumber + i}`);
    t.x = s.x;
    t.y = s.y;
    return t;
  });
}
