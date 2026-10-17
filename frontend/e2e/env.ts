import { readFileSync } from "node:fs";

/** Credentials from the environment or files — never from the repository. */
function secret(name: string): string | undefined {
  if (process.env[name]) return process.env[name];
  const file = process.env[`${name}_FILE`];
  return file ? readFileSync(file, "utf8").trim() : undefined;
}

export const admin = { login: process.env.E2E_ADMIN_LOGIN ?? "", password: secret("E2E_ADMIN_PASSWORD") ?? "" };
export const owner = { login: process.env.E2E_OWNER_LOGIN ?? "", password: secret("E2E_OWNER_PASSWORD") ?? "" };

/** Phase 15 (QF8): a second Super Admin for session tests, and the throwaway database / API container of this run. */
export const admin2 = { login: process.env.E2E_ADMIN2_LOGIN ?? "", password: secret("E2E_ADMIN2_PASSWORD") ?? "" };
/** Phase 16b: a third Super Admin for the two-factor tests (turned on and off there). */
export const admin3 = { login: process.env.E2E_ADMIN3_LOGIN ?? "", password: secret("E2E_ADMIN3_PASSWORD") ?? "" };
export const isolated = {
  db: process.env.E2E_DB ?? "",
  pgUser: process.env.E2E_PG_USER ?? "carpet_platform",
  composeFile: process.env.E2E_COMPOSE_FILE ?? "",
  apiContainer: process.env.E2E_API_CONTAINER ?? "",
};
