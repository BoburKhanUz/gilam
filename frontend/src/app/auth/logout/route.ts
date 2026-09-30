import { NextResponse, type NextRequest } from "next/server";
import { cookies } from "next/headers";
import { clientAddress } from "@/lib/client-address";
import { apiBaseUrl, sessionSecret } from "@/lib/config";
import { request } from "@/lib/http";
import { sameOrigin } from "@/lib/origin";
import { unseal } from "@/lib/seal";
import { clearedSessionCookie, SESSION_COOKIE } from "@/lib/session";

/** POST /auth/logout — revokes the API token, then clears the cookie. */
export async function POST(req: NextRequest) {
  if (!sameOrigin(req.headers)) return NextResponse.json({ error: "forbidden" }, { status: 403 });
  const session = unseal((await cookies()).get(SESSION_COOKIE)?.value, sessionSecret());
  if (session) await request(apiBaseUrl(), "POST", "/auth/logout", { token: session.token, forwardedFor: await clientAddress() });
  const res = new NextResponse(null, { status: 303, headers: { Location: "/login?loggedOut=1", "Cache-Control": "no-store" } });
  res.cookies.set(clearedSessionCookie());
  return res;
}
