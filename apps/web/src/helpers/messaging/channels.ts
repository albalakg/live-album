/** Guest-message send channels. SMS / phone is hidden until a provider is wired. */
import type { Channel } from "./types";

/**
 * When false, the guest-messages UI hides SMS / phone as a send channel
 * (pickers, previews, toggles, and copy). Types, API payloads, and backend
 * code stay in place so the channel can be turned back on later.
 */
export const SMS_CHANNEL_ENABLED = false;

export function smsChannelEnabled(): boolean {
  return SMS_CHANNEL_ENABLED;
}

/** Channel shown in the UI. SMS is treated as WhatsApp while the flag is off. */
export function visibleChannel(channel: Channel | null | undefined): Channel {
  if (!SMS_CHANNEL_ENABLED) return "whatsapp";
  return channel === "sms" ? "sms" : "whatsapp";
}
