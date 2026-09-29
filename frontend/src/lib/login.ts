/** Error keys the login route handler returns (mapped to `t.login.*`). */
export type LoginError = "required" | "invalid" | "notAdmin" | "suspended" | "tooMany" | "network" | "server" | "forbidden";
export const LOGIN_ERRORS: LoginError[] = ["required", "invalid", "notAdmin", "suspended", "tooMany", "network", "server", "forbidden"];
