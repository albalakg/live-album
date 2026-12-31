export function isWhatsAppEnabled(): boolean {
  return process.env.VUE_APP_WHATSAPP_ENABLED === "true";
}

/**
 * Seating builder + smart arrange (paid add-on candidate).
 * TODO(pricing): replace with the real per-event entitlement once Gal confirms packaging/price.
 * ON for local/dev builds unless VUE_APP_SEATING_ENABLED=false; other builds need VUE_APP_SEATING_ENABLED=true.
 * The server enforces its own flag (config/seating.php) regardless of this.
 */
export function isSeatingEnabled(): boolean {
  const flag = process.env.VUE_APP_SEATING_ENABLED;
  if (flag === "true") return true;
  if (flag === "false") return false;
  return process.env.NODE_ENV === "development" || process.env.VUE_APP_ENV === "local";
}

/**
 * WhatsApp guest messaging workspace (templates, editable queue, automations, RSVP bot, inbox).
 * TODO(pricing): Pro add-on / top-up checkout not wired yet.
 * ON for local/dev builds unless VUE_APP_WHATSAPP_MESSAGING_ENABLED=false; other builds need =true.
 * The server enforces WHATSAPP_MESSAGING_ENABLED regardless of this.
 */
export function isWhatsAppMessagingEnabled(): boolean {
  const flag = process.env.VUE_APP_WHATSAPP_MESSAGING_ENABLED;
  if (flag === "true") return true;
  if (flag === "false") return false;
  return process.env.NODE_ENV === "development" || process.env.VUE_APP_ENV === "local";
}

/**
 * Smart search (command palette, Ctrl/⌘-K). Runs in the browser over data the dashboard already loads; no AI, no cost.
 * Free in every plan. ON for local/dev builds unless VUE_APP_SEARCH_ENABLED=false; other builds need =true.
 */
export function isSearchEnabled(): boolean {
  const flag = process.env.VUE_APP_SEARCH_ENABLED;
  if (flag === "true") return true;
  if (flag === "false") return false;
  return process.env.NODE_ENV === "development" || process.env.VUE_APP_ENV === "local";
}

/**
 * Event AI assistant (floating "עוזר האירוע" + drawer). Insights and numeric answers are free; open questions use the AI quota.
 * ON for local/dev builds unless VUE_APP_ASSISTANT_ENABLED=false; other builds need =true.
 * The server enforces AI_ASSISTANT_ENABLED regardless of this.
 */
export function isAssistantEnabled(): boolean {
  const flag = process.env.VUE_APP_ASSISTANT_ENABLED;
  if (flag === "true") return true;
  if (flag === "false") return false;
  return process.env.NODE_ENV === "development" || process.env.VUE_APP_ENV === "local";
}

/**
 * Guest gift payments (mock provider only). OFF unless VUE_APP_GIFT_PAYMENTS_ENABLED=true.
 * The server enforces GIFT_PAYMENTS_ENABLED regardless of this flag.
 */
export function isGiftPaymentsEnabled(): boolean {
  return process.env.VUE_APP_GIFT_PAYMENTS_ENABLED === "true";
}
