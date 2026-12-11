import axios from "axios";
import type {
  BudgetExpense,
  BudgetGift,
  BudgetPayment,
  BudgetQuote,
  BudgetStateResponse,
  BudgetTemplatesCatalog,
} from "./types";

function unwrap<T>(res: { data: { data?: T; status?: boolean } }): T {
  return (res.data?.data ?? res.data) as T;
}

const base = (eventId: number) => `events/${eventId}/budget`;

export const budgetApi = {
  state: (eventId: number) =>
    axios.get(base(eventId)).then((r) => unwrap<BudgetStateResponse>(r)),

  /** "Start from scratch": clears expenses, payments, quotes and categories; returns the fresh state. */
  reset: (eventId: number) =>
    axios.post(`${base(eventId)}/reset`).then((r) => unwrap<BudgetStateResponse>(r)),

  update: (eventId: number, payload: Record<string, unknown>) =>
    axios.patch(base(eventId), payload).then((r) => unwrap<BudgetStateResponse>(r)),

  createCategory: (eventId: number, payload: Record<string, unknown>) =>
    axios.post(`${base(eventId)}/categories`, payload).then((r) => unwrap(r)),

  updateCategory: (eventId: number, id: number, payload: Record<string, unknown>) =>
    axios.patch(`${base(eventId)}/categories/${id}`, payload).then((r) => unwrap(r)),

  destroyCategory: (eventId: number, id: number) =>
    axios.delete(`${base(eventId)}/categories/${id}`).then((r) => unwrap(r)),

  createExpense: (eventId: number, payload: Record<string, unknown>) =>
    axios.post(`${base(eventId)}/expenses`, payload).then((r) => unwrap<BudgetExpense>(r)),

  updateExpense: (eventId: number, id: number, payload: Record<string, unknown>) =>
    axios.patch(`${base(eventId)}/expenses/${id}`, payload).then((r) => unwrap<BudgetExpense>(r)),

  destroyExpense: (eventId: number, id: number) =>
    axios.delete(`${base(eventId)}/expenses/${id}`).then((r) => unwrap(r)),

  createQuote: (eventId: number, expenseId: number, payload: Record<string, unknown>) =>
    axios
      .post(`${base(eventId)}/expenses/${expenseId}/quotes`, payload)
      .then((r) => unwrap<BudgetQuote>(r)),

  pickQuote: (eventId: number, expenseId: number, quoteId: number) =>
    axios
      .post(`${base(eventId)}/expenses/${expenseId}/quotes/${quoteId}/pick`)
      .then((r) => unwrap<BudgetExpense>(r)),

  destroyQuote: (eventId: number, expenseId: number, quoteId: number) =>
    axios.delete(`${base(eventId)}/expenses/${expenseId}/quotes/${quoteId}`).then((r) => unwrap(r)),

  createPayment: (eventId: number, expenseId: number, payload: Record<string, unknown>) =>
    axios
      .post(`${base(eventId)}/expenses/${expenseId}/payments`, payload)
      .then((r) => unwrap<BudgetPayment>(r)),

  updatePayment: (
    eventId: number,
    expenseId: number,
    paymentId: number,
    payload: Record<string, unknown>
  ) =>
    axios
      .patch(`${base(eventId)}/expenses/${expenseId}/payments/${paymentId}`, payload)
      .then((r) => unwrap<BudgetPayment>(r)),

  destroyPayment: (eventId: number, expenseId: number, paymentId: number) =>
    axios
      .delete(`${base(eventId)}/expenses/${expenseId}/payments/${paymentId}`)
      .then((r) => unwrap(r)),

  markPaid: (eventId: number, expenseId: number, paymentId: number, paidAt?: string) =>
    axios
      .post(`${base(eventId)}/expenses/${expenseId}/payments/${paymentId}/paid`, {
        paid_at: paidAt,
      })
      .then((r) => unwrap<BudgetPayment>(r)),

  markUnpaid: (eventId: number, expenseId: number, paymentId: number) =>
    axios
      .post(`${base(eventId)}/expenses/${expenseId}/payments/${paymentId}/unpaid`)
      .then((r) => unwrap<BudgetPayment>(r)),

  splitPayments: (eventId: number, expenseId: number, baseDue?: string) =>
    axios
      .post(`${base(eventId)}/expenses/${expenseId}/payments/split`, { base_due: baseDue })
      .then((r) => unwrap<BudgetPayment[]>(r)),

  createGift: (eventId: number, payload: Record<string, unknown>) =>
    axios.post(`${base(eventId)}/gifts`, payload).then((r) => unwrap<BudgetGift>(r)),

  updateGift: (eventId: number, id: number, payload: Record<string, unknown>) =>
    axios.patch(`${base(eventId)}/gifts/${id}`, payload).then((r) => unwrap<BudgetGift>(r)),

  destroyGift: (eventId: number, id: number) =>
    axios.delete(`${base(eventId)}/gifts/${id}`).then((r) => unwrap(r)),

  upsertGroupAvg: (eventId: number, groupId: number, avg: number) =>
    axios
      .put(`${base(eventId)}/group-avgs/${groupId}`, { avg_per_couple: avg })
      .then((r) => unwrap(r)),

  templates: (eventId: number) =>
    axios.get(`${base(eventId)}/templates`).then((r) => unwrap<BudgetTemplatesCatalog>(r)),

  applyTemplate: (eventId: number, payload: Record<string, unknown>) =>
    axios.post(`${base(eventId)}/apply-template`, payload).then((r) => unwrap(r)),
};
