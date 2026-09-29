import { readFileSync } from "node:fs";

/** Credentials from the environment or files — never from the repository. */
function secret(name: string): string | undefined {
  if (process.env[name]) return process.env[name];
  const file = process.env[`${name}_FILE`];
  return file ? readFileSync(file, "utf8").trim() : undefined;
}

export const admin = { login: process.env.E2E_ADMIN_LOGIN ?? "", password: secret("E2E_ADMIN_PASSWORD") ?? "" };
export const owner = { login: process.env.E2E_OWNER_LOGIN ?? "", password: secret("E2E_OWNER_PASSWORD") ?? "" };
