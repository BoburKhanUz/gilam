import { NextResponse, type NextRequest } from "next/server";
import { clearedSessionCookie } from "@/lib/session";

/**
 * GET /auth/expired — the API answered 401 (token expired or revoked):
 * drop the dead cookie and go to login. A cross-site request only gets
 * the redirect, so another site cannot sign the admin out.
 */
export async function GET(req: NextRequest) {
  const res = new NextResponse(null, { status: 303, headers: { Location: "/login?expired=1", "Cache-Control": "no-store" } });
  if (req.headers.get("sec-fetch-site") !== "cross-site") res.cookies.set(clearedSessionCookie());
  return res;
}
