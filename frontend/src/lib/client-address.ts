import "server-only";
import { headers } from "next/headers";
import { forwardableAddress } from "./forwarded";

/** The current request's client address for the API call, or null outside a request. */
export async function clientAddress(): Promise<string | null> {
  try {
    return forwardableAddress((await headers()).get("x-forwarded-for"));
  } catch {
    return null;
  }
}
