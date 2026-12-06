import type { CrmGuest, GuestGroup } from "@/helpers/seating/types";
import type { BudgetGift, BudgetGroupAvg, BudgetStateResponse, GiftKind, GiftStatus } from "./types";
import { GIFT_PARTIC, KIND_COLORS } from "./constants";

export interface IncomeRow {
  guestId: number;
  name: string;
  heads: number;
  groupId: number | null;
  groupName: string;
  groupColor: string;
  status: GiftStatus | "none";
  amt: number;
  kind: GiftKind | string;
  date: string | null;
  giftId: number | null;
  isExpectedOnly: boolean;
}

export interface IncomeTotals {
  received: number;
  checksPending: number;
  checksN: number;
  expected: number;
  heads: number;
  givers: number;
  total: number;
  rows: IncomeRow[];
}

export function buildIncomeRows(
  state: BudgetStateResponse,
  guests: CrmGuest[],
  groups: GuestGroup[]
): IncomeRow[] {
  const giftByGuest = new Map<number, BudgetGift>();
  for (const g of state.gifts) giftByGuest.set(g.event_guest_id, g);

  const avgByGroup = new Map<number, BudgetGroupAvg>();
  for (const a of state.group_avgs) avgByGroup.set(a.event_guest_group_id, a);

  const groupById = new Map(groups.map((g) => [g.id, g]));

  return guests.map((guest) => {
    const group = guest.group_id != null ? groupById.get(guest.group_id) : undefined;
    const avg = guest.group_id != null ? avgByGroup.get(guest.group_id) : undefined;
    const gift = giftByGuest.get(guest.id);
    const heads = Math.max(1, guest.party_size || 1);
    const groupName = group?.name || avg?.name || "ללא קבוצה";
    const groupColor = group?.color || avg?.color || "#5e564e";

    if (gift) {
      return {
        guestId: guest.id,
        name: gift.guest_name || guest.full_name,
        heads: gift.party_size || heads,
        groupId: gift.group_id ?? guest.group_id,
        groupName,
        groupColor,
        status: gift.status,
        amt: gift.amount,
        kind: gift.kind,
        date: gift.date,
        giftId: gift.id,
        isExpectedOnly: false,
      };
    }

    const coupleAvg = avg?.avg_per_couple || 0;
    const modeled =
      coupleAvg > 0
        ? Math.max(100, Math.round(((coupleAvg / 2) * heads * GIFT_PARTIC) / 50) * 50)
        : 0;

    return {
      guestId: guest.id,
      name: guest.full_name,
      heads,
      groupId: guest.group_id,
      groupName,
      groupColor,
      status: modeled > 0 ? "expected" : "none",
      amt: modeled,
      kind: "transfer",
      date: null,
      giftId: null,
      isExpectedOnly: true,
    };
  });
}

export function incomeTotals(rows: IncomeRow[]): IncomeTotals {
  const t: IncomeTotals = {
    received: 0,
    checksPending: 0,
    checksN: 0,
    expected: 0,
    heads: 0,
    givers: 0,
    total: 0,
    rows,
  };
  for (const r of rows) {
    if (r.status === "received" || r.status === "check_pending") {
      t.received += r.amt;
      t.givers++;
    }
    if (r.status === "check_pending") {
      t.checksPending += r.amt;
      t.checksN++;
    }
    if (r.status === "expected") t.expected += r.amt;
    t.heads += r.heads;
  }
  t.total = t.received + t.expected;
  return t;
}

export function incomeByGroup(rows: IncomeRow[]) {
  const map = new Map<
    string,
    { key: string; name: string; color: string; rec: number; exp: number; n: number; heads: number }
  >();
  for (const r of rows) {
    const key = String(r.groupId ?? "none");
    if (!map.has(key)) {
      map.set(key, {
        key,
        name: r.groupName,
        color: r.groupColor,
        rec: 0,
        exp: 0,
        n: 0,
        heads: 0,
      });
    }
    const g = map.get(key)!;
    g.n++;
    g.heads += r.heads;
    if (r.status === "received" || r.status === "check_pending") g.rec += r.amt;
    if (r.status === "expected") g.exp += r.amt;
  }
  return Array.from(map.values());
}

export function incomeByKind(rows: IncomeRow[]): { kind: string; amount: number; color: string }[] {
  const kinds: Record<string, number> = {};
  for (const r of rows) {
    if (r.status === "received" || r.status === "check_pending") {
      kinds[r.kind] = (kinds[r.kind] || 0) + r.amt;
    }
  }
  return Object.entries(kinds)
    .map(([kind, amount]) => ({
      kind,
      amount,
      color: KIND_COLORS[kind] || "#5e564e",
    }))
    .sort((a, b) => b.amount - a.amount);
}
