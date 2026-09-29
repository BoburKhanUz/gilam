"use client";

import { useRef, useState } from "react";
import { LogIn } from "lucide-react";
import { Alert } from "@/components/Alert";
import { useT } from "@/components/I18nProvider";
import { fmt } from "@/lib/i18n";
import type { LoginError } from "@/lib/login";

/**
 * Posts to the /auth/login route handler. With JavaScript: fetch + inline
 * errors, one request at a time; without: a normal form POST + redirect.
 */
export function LoginForm({ next, initialError, initialSeconds, notice }: { next: string; initialError: LoginError | null; initialSeconds: number | null; notice: string | null }) {
  const { t } = useT();
  const [error, setError] = useState<LoginError | null>(initialError);
  const [seconds, setSeconds] = useState<number | null>(initialSeconds);
  const [missing, setMissing] = useState<{ login?: boolean; password?: boolean }>({});
  const [pending, setPending] = useState(false);
  const alertRef = useRef<HTMLDivElement>(null);

  const message = (e: LoginError): string => {
    switch (e) {
      case "invalid":
        return t.login.invalid;
      case "notAdmin":
        return t.login.notAdmin;
      case "suspended":
        return t.login.suspended;
      case "tooMany":
        return seconds ? fmt(t.login.tooMany, { seconds }) : t.errors.rateLimited;
      case "required":
        return t.errors.validation;
      case "network":
        return t.errors.network;
      case "forbidden":
        return t.errors.forbidden;
      default:
        return t.errors.server;
    }
  };

  async function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending) return;
    const form = new FormData(event.currentTarget);
    const nowMissing = { login: !String(form.get("login") ?? "").trim(), password: !String(form.get("password") ?? "") };
    setMissing(nowMissing);
    if (nowMissing.login || nowMissing.password) {
      event.currentTarget.querySelector<HTMLInputElement>(nowMissing.login ? "#login" : "#password")?.focus();
      return;
    }
    setPending(true);
    setError(null);
    try {
      const res = await fetch("/auth/login", { method: "POST", body: form, headers: { "x-cp-fetch": "1" } });
      const body = (await res.json().catch(() => ({}))) as { ok?: boolean; next?: string; error?: LoginError; seconds?: number };
      if (res.ok && body.ok) {
        window.location.assign(body.next ?? "/");
        return;
      }
      setSeconds(body.seconds ?? null);
      setError(body.error ?? "server");
    } catch {
      setError("network");
    }
    setPending(false);
    requestAnimationFrame(() => alertRef.current?.focus());
  }

  return (
    <form method="post" action="/auth/login" className="form" onSubmit={onSubmit} noValidate>
      <input type="hidden" name="next" value={next} />
      {notice && !error && <Alert kind="info">{notice}</Alert>}
      <div ref={alertRef} tabIndex={-1}>
        {error && <Alert kind="error">{message(error)}</Alert>}
      </div>
      <div className="field">
        <label htmlFor="login">{t.login.login}</label>
        <input
          id="login"
          name="login"
          className="input"
          autoComplete="username"
          required
          aria-invalid={missing.login || undefined}
          aria-describedby={missing.login ? "login-error" : undefined}
        />
        {missing.login && (
          <span id="login-error" className="error">
            {t.login.required}
          </span>
        )}
      </div>
      <div className="field">
        <label htmlFor="password">{t.login.password}</label>
        <input
          id="password"
          name="password"
          type="password"
          className="input"
          autoComplete="current-password"
          required
          aria-invalid={missing.password || undefined}
          aria-describedby={missing.password ? "password-error" : undefined}
        />
        {missing.password && (
          <span id="password-error" className="error">
            {t.login.required}
          </span>
        )}
      </div>
      <button type="submit" className="btn btn-primary" disabled={pending} aria-disabled={pending}>
        <LogIn size={18} aria-hidden="true" />
        {pending ? t.login.submitting : t.login.submit}
      </button>
    </form>
  );
}
