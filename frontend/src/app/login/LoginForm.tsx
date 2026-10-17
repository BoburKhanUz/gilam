"use client";

import { useEffect, useRef, useState } from "react";
import { LogIn, ShieldCheck } from "lucide-react";
import { Alert } from "@/components/Alert";
import { useT } from "@/components/I18nProvider";
import { fmt } from "@/lib/i18n";
import type { LoginError, LoginReply } from "@/lib/login";

type Step = "password" | "code";

/**
 * Posts to the /auth/login route handler, then — for an account with
 * two-factor authentication (Phase 16b) — the code to /auth/two-factor.
 * With JavaScript: fetch + inline errors, one request at a time; without:
 * normal form POSTs + redirects (the page shows the step the cookies say).
 */
export function LoginForm({
  next,
  step: initialStep = "password",
  initialError,
  initialSeconds,
  notice,
}: {
  next: string;
  step?: Step;
  initialError: LoginError | null;
  initialSeconds: number | null;
  notice: string | null;
}) {
  const { t } = useT();
  const [step, setStep] = useState<Step>(initialStep);
  const [error, setError] = useState<LoginError | null>(initialError);
  const [seconds, setSeconds] = useState<number | null>(initialSeconds);
  const [missing, setMissing] = useState<{ login?: boolean; password?: boolean; code?: boolean }>({});
  const [pending, setPending] = useState(false);
  const alertRef = useRef<HTMLDivElement>(null);
  const codeRef = useRef<HTMLInputElement>(null);

  useEffect(() => {
    if (step === "code") codeRef.current?.focus();
  }, [step]);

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
      case "codeRequired":
        return t.login.codeRequired;
      case "invalidCode":
        return t.login.invalidCode;
      case "invalidRecoveryCode":
        return t.login.invalidRecoveryCode;
      case "expired":
        return t.login.challengeExpired;
      case "network":
        return t.errors.network;
      case "forbidden":
        return t.errors.forbidden;
      default:
        return t.errors.server;
    }
  };

  async function send(url: string, form: FormData) {
    setPending(true);
    setError(null);
    try {
      const res = await fetch(url, { method: "POST", body: form, headers: { "x-cp-fetch": "1" } });
      const body = (await res.json().catch(() => ({}))) as LoginReply;
      if (res.ok && body.ok) {
        window.location.assign(body.next ?? "/");
        return;
      }
      if (res.ok && (body.twoFactor || body.restart)) {
        setMissing({});
        setStep(body.twoFactor ? "code" : "password");
        setPending(false);
        return;
      }
      // The challenge is gone: start again from the password.
      if (body.error === "expired") setStep("password");
      setSeconds(body.seconds ?? null);
      setError(body.error ?? "server");
    } catch {
      setError("network");
    }
    setPending(false);
    requestAnimationFrame(() => alertRef.current?.focus());
  }

  function onPassword(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending) return;
    const form = new FormData(event.currentTarget);
    const nowMissing = { login: !String(form.get("login") ?? "").trim(), password: !String(form.get("password") ?? "") };
    setMissing(nowMissing);
    if (nowMissing.login || nowMissing.password) {
      event.currentTarget.querySelector<HTMLInputElement>(nowMissing.login ? "#login" : "#password")?.focus();
      return;
    }
    void send("/auth/login", form);
  }

  function onCode(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (pending) return;
    const form = new FormData(event.currentTarget);
    const nothing = !String(form.get("code") ?? "").trim() && !String(form.get("recovery_code") ?? "").trim();
    setMissing({ code: nothing });
    if (nothing) {
      codeRef.current?.focus();
      return;
    }
    void send("/auth/two-factor", form);
  }

  function onStartOver(event: React.FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!pending) void send("/auth/two-factor", new FormData(event.currentTarget));
  }

  const alerts = (
    <>
      {notice && !error && step === "password" && <Alert kind="info">{notice}</Alert>}
      <div ref={alertRef} tabIndex={-1}>
        {error && <Alert kind="error">{message(error)}</Alert>}
      </div>
    </>
  );

  if (step === "code") {
    return (
      <div className="stack">
        <form method="post" action="/auth/two-factor" className="form" onSubmit={onCode} noValidate aria-labelledby="two-factor-title">
          <input type="hidden" name="next" value={next} />
          <div>
            <h2 id="two-factor-title">{t.login.codeTitle}</h2>
            <p className="muted">{t.login.codeIntro}</p>
          </div>
          {alerts}
          <div className="field">
            <label htmlFor="code">{t.login.code}</label>
            <input
              ref={codeRef}
              id="code"
              name="code"
              className="input"
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={7}
              aria-invalid={missing.code || undefined}
              aria-describedby={missing.code ? "code-hint code-error" : "code-hint"}
            />
            <span id="code-hint" className="hint">
              {t.login.codeHint}
            </span>
            {missing.code && (
              <span id="code-error" className="error">
                {t.login.codeRequired}
              </span>
            )}
          </div>
          <details>
            <summary>{t.login.useRecoveryCode}</summary>
            <div className="field">
              <label htmlFor="recovery_code">{t.login.recoveryCode}</label>
              <input id="recovery_code" name="recovery_code" className="input" autoComplete="off" maxLength={32} aria-describedby="recovery-code-hint" />
              <span id="recovery-code-hint" className="hint">
                {t.login.recoveryCodeHint}
              </span>
            </div>
          </details>
          <button type="submit" className="btn btn-primary" disabled={pending} aria-disabled={pending}>
            <ShieldCheck size={18} aria-hidden="true" />
            {pending ? t.login.verifying : t.login.verify}
          </button>
        </form>
        <form method="post" action="/auth/two-factor" onSubmit={onStartOver}>
          <input type="hidden" name="cancel" value="1" />
          <input type="hidden" name="next" value={next} />
          <button type="submit" className="btn btn-ghost btn-sm" disabled={pending}>
            {t.login.startOver}
          </button>
        </form>
      </div>
    );
  }

  return (
    <form method="post" action="/auth/login" className="form" onSubmit={onPassword} noValidate>
      <input type="hidden" name="next" value={next} />
      {alerts}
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
