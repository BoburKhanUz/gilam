import type { Dictionary } from "@/lib/i18n";
import { Alert } from "./Alert";

/** One-shot success notice after a redirecting mutation (`?flash=<key>`, whitelisted). */
export function Flash({ value, t }: { value: string; t: Dictionary }) {
  const messages: Record<string, string> = {
    factoryCreated: t.factory.created,
    factoryUpdated: t.factory.updated,
    ownerUpdated: t.owner.updated,
    planCreated: t.plans.created,
  };
  const message = messages[value];
  return message ? <Alert kind="success">{message}</Alert> : null;
}
