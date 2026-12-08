/**
 * Pure helpers that keep the cached guest list consistent after a local change, mirroring what the server
 * returns (GuestCrmService::stats / groups / bulkUpdate). No framework imports so they are unit-testable.
 */
import type { CrmGuest, GuestGroup, GuestListResponse, GuestStats, Side } from "@/helpers/seating/types";

const DECLINED = 2;
const CANCELLED = 4;

export function computeGuestStats(guests: CrmGuest[]): GuestStats {
  const heads = (list: CrmGuest[]) => list.reduce((sum, g) => sum + (Number(g.party_size) || 0), 0);
  const by = (status: number) => guests.filter((g) => g.status === status);
  const active = guests.filter((g) => g.status !== DECLINED && g.status !== CANCELLED);
  return {
    invitations: guests.length,
    people_invited: heads(guests),
    confirmed: heads(by(1)),
    declined: heads(by(DECLINED)),
    maybe: heads(by(3)),
    pending: heads(by(0)),
    cancelled: heads(by(CANCELLED)),
    seated: heads(active.filter((g) => g.table_id != null)),
    unseated: heads(active.filter((g) => g.table_id == null)),
    without_phone: guests.filter((g) => g.phone == null).length,
  };
}

export function recountGroups(groups: GuestGroup[], guests: CrmGuest[]): GuestGroup[] {
  return groups.map((grp) => {
    const members = guests.filter((g) => g.group_id === grp.id);
    return { ...grp, guests: members.length, people: members.reduce((s, g) => s + (Number(g.party_size) || 0), 0) };
  });
}

/** Recompute everything derived from the guest rows (stats + per-group counts). */
export function refreshDerived(d: GuestListResponse): void {
  d.stats = computeGuestStats(d.guests);
  d.groups = recountGroups(d.groups, d.guests);
}

/** Insert or replace one guest (the server's response to create/update). Returns true when its group is unknown locally. */
export function upsertGuest(d: GuestListResponse, guest: CrmGuest): boolean {
  const i = d.guests.findIndex((g) => g.id === guest.id);
  if (i >= 0) d.guests.splice(i, 1, guest);
  else d.guests.push(guest);
  refreshDerived(d);
  return guest.group_id != null && !d.groups.some((g) => g.id === guest.group_id);
}

export function removeGuests(d: GuestListResponse, ids: number[]): void {
  const gone = new Set(ids);
  d.guests = d.guests.filter((g) => !gone.has(g.id));
  refreshDerived(d);
}

export type BulkChanges = {
  status?: number;
  side?: Side | null;
  group_id?: number | null;
  menu?: "regular" | "vegetarian" | "vegan" | "no_kids";
};

/** Same rules as GuestCrmService::bulkUpdate, including "declined / cancelled guests lose their seat". */
export function applyBulkChanges(d: GuestListResponse, ids: number[], changes: BulkChanges): void {
  const target = new Set(ids);
  d.guests.forEach((g) => {
    if (!target.has(g.id)) return;
    if (changes.status !== undefined) {
      g.status = changes.status as CrmGuest["status"];
      if (g.status === DECLINED || g.status === CANCELLED) {
        g.table_id = null;
        g.table_label = null;
        g.seat = null;
      }
    }
    if (changes.side !== undefined) g.side = changes.side;
    if (changes.group_id !== undefined) g.group_id = changes.group_id;
    if (changes.menu === "regular") {
      g.vegetarian_count = 0;
      g.vegan_count = 0;
    } else if (changes.menu === "vegetarian") {
      g.vegetarian_count = g.party_size;
      g.vegan_count = 0;
    } else if (changes.menu === "vegan") {
      g.vegetarian_count = 0;
      g.vegan_count = g.party_size;
    } else if (changes.menu === "no_kids") {
      g.kids_count = 0;
    }
    if (changes.menu) {
      g.menu_answered = true;
      g.menu_source = "manual";
    }
  });
  refreshDerived(d);
}

export function upsertGroup(d: GuestListResponse, group: GuestGroup): void {
  const i = d.groups.findIndex((g) => g.id === group.id);
  if (i >= 0) d.groups.splice(i, 1, group);
  else d.groups.push(group);
  d.groups = recountGroups(d.groups, d.guests);
}

/** Deleting a group keeps its guests, just without a group (server does the same). */
export function removeGroup(d: GuestListResponse, groupId: number): void {
  d.guests.forEach((g) => {
    if (g.group_id === groupId) g.group_id = null;
  });
  d.groups = d.groups.filter((g) => g.id !== groupId);
  refreshDerived(d);
}
