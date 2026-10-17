/** Error keys the sign-in route handlers return (mapped to `t.login.*`). */
export type LoginError =
  | "required"
  | "invalid"
  | "notAdmin"
  | "suspended"
  | "tooMany"
  | "network"
  | "server"
  | "forbidden"
  // Phase 16b: the two-factor step.
  | "codeRequired"
  | "invalidCode"
  | "invalidRecoveryCode"
  | "expired";

export const LOGIN_ERRORS: LoginError[] = [
  "required",
  "invalid",
  "notAdmin",
  "suspended",
  "tooMany",
  "network",
  "server",
  "forbidden",
  "codeRequired",
  "invalidCode",
  "invalidRecoveryCode",
  "expired",
];

/**
 * What /auth/login and /auth/two-factor answer the login form's fetch:
 * `ok` — signed in, go to `next`; `twoFactor` — the password was right,
 * the code comes next; `restart` — back to the password.
 */
export type LoginReply = { ok?: boolean; twoFactor?: boolean; restart?: boolean; next?: string; error?: LoginError; seconds?: number };
