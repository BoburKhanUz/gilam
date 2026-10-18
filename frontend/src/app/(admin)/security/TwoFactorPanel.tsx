"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { CircleCheck, CirclePause, Copy, Download, KeyRound, ShieldCheck, ShieldOff } from "lucide-react";
import { confirmTwoFactor, disableTwoFactor, regenerateRecoveryCodes, startTwoFactorSetup } from "@/app/actions/security";
import { Alert } from "@/components/Alert";
import { ConfirmAction } from "@/components/ConfirmAction";
import { ActionForm, SubmitButton, TextField } from "@/components/Form";
import { useT } from "@/components/I18nProvider";
import type { FormState } from "@/lib/errors";
import { dateTime } from "@/lib/format";
import { disableTwoFactorSchema, recoveryCodesSchema, twoFactorCodeSchema, twoFactorPasswordSchema } from "@/lib/schemas";
import type { QrMatrix, TwoFactorStatus } from "@/lib/types";
import styles from "./security.module.css";

/** Fewer than this many unused recovery codes: suggest new ones. */
const LOW_CODES = 3;

type Fresh = { codes: string[]; message: string };

/**
 * Two-factor authentication: set up (password → QR code and key → first
 * code), recovery codes shown once, new recovery codes, turn off (Phase 16b).
 * The page's data comes from the server; this keeps only what is shown once.
 */
export function TwoFactorPanel({ status }: { status: TwoFactorStatus }) {
  const router = useRouter();
  const [fresh, setFresh] = useState<Fresh | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const show = useCallback((next: Fresh) => {
    setNotice(null);
    setFresh(next);
  }, []);
  // The page reloads its status only after the dialog has reported back.
  const disabled = useCallback(
    (message: string) => {
      setNotice(message);
      router.refresh();
    },
    [router],
  );

  return (
    <div className="stack-lg">
      {notice && <Alert kind="success">{notice}</Alert>}
      {fresh ? (
        <RecoveryCodes
          fresh={fresh}
          onDone={() => {
            setFresh(null);
            router.refresh();
          }}
        />
      ) : status.enabled ? (
        <Enabled status={status} onCodes={show} onDisabled={disabled} />
      ) : (
        <Setup onCodes={show} />
      )}
    </div>
  );
}

function StatusBadge({ on }: { on: boolean }) {
  const { t } = useT();
  const Icon = on ? CircleCheck : CirclePause;
  return (
    <span className={`badge ${on ? "badge-success" : "badge-neutral"}`} data-testid="two-factor-status">
      <Icon size={14} aria-hidden="true" />
      {on ? t.security.statusOn : t.security.statusOff}
    </span>
  );
}

/** The key as the app shows it: groups of four. */
const grouped = (secret: string) => secret.match(/.{1,4}/g)?.join(" ") ?? secret;

function Setup({ onCodes }: { onCodes: (fresh: Fresh) => void }) {
  const { t } = useT();
  const [setup, setSetup] = useState<{ secret: string; qr: QrMatrix } | null>(null);
  const started = useCallback((state: FormState) => setSetup((state.result as { secret: string; qr: QrMatrix } | undefined) ?? null), []);
  const confirmed = useCallback(
    (state: FormState) => onCodes({ codes: (state.result?.recoveryCodes as string[] | undefined) ?? [], message: state.message ?? "" }),
    [onCodes],
  );

  return (
    <section className="card stack" aria-labelledby="two-factor-title" data-testid="two-factor-setup">
      <div className="spread">
        <h2 id="two-factor-title">{t.security.twoFactorTitle}</h2>
        <StatusBadge on={false} />
      </div>
      {!setup ? (
        <>
          <p className="muted">{t.security.offBody}</p>
          <ActionForm action={startTwoFactorSetup} schema={twoFactorPasswordSchema} onSuccess={started}>
            <TextField name="password" type="password" label={t.security.password} required autoComplete="current-password" maxLength={255} />
            <div className="form-actions">
              <SubmitButton pendingLabel={t.security.starting} icon={<ShieldCheck size={16} aria-hidden="true" />}>
                {t.security.start}
              </SubmitButton>
            </div>
          </ActionForm>
        </>
      ) : (
        <div className={styles.setup}>
          <svg
            viewBox={`0 0 ${setup.qr.side} ${setup.qr.side}`}
            className={styles.qr}
            role="img"
            aria-label={t.security.qrAlt}
            shapeRendering="crispEdges"
            data-testid="two-factor-qr"
          >
            <rect width={setup.qr.side} height={setup.qr.side} fill="#fff" />
            <path d={setup.qr.path} fill="#000" />
          </svg>
          <div className="stack">
            <div className="stack">
              <h3>{t.security.scanTitle}</h3>
              <p className="muted">{t.security.scanBody}</p>
              <div>
                <span className="label">{t.security.manualKey}</span>
                <code className={styles.key} data-testid="two-factor-secret">
                  {grouped(setup.secret)}
                </code>
              </div>
            </div>
            <div className="stack">
              <h3>{t.security.confirmTitle}</h3>
              <ActionForm action={confirmTwoFactor} schema={twoFactorCodeSchema} onSuccess={confirmed}>
                <TextField name="code" label={t.security.code} required inputMode="numeric" autoComplete="one-time-code" maxLength={7} />
                <div className="form-actions">
                  <button type="button" className="btn" onClick={() => setSetup(null)}>
                    {t.common.cancel}
                  </button>
                  <SubmitButton pendingLabel={t.security.confirming} icon={<ShieldCheck size={16} aria-hidden="true" />}>
                    {t.security.confirm}
                  </SubmitButton>
                </div>
              </ActionForm>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}

function Enabled({ status, onCodes, onDisabled }: { status: TwoFactorStatus; onCodes: (fresh: Fresh) => void; onDisabled: (message: string) => void }) {
  const { t } = useT();
  const regenerated = useCallback(
    (state: FormState) => onCodes({ codes: (state.result?.recoveryCodes as string[] | undefined) ?? [], message: state.message ?? "" }),
    [onCodes],
  );
  const disabled = useCallback((state: FormState) => onDisabled(state.message ?? t.security.disabled), [onDisabled, t.security.disabled]);

  return (
    <section className="card stack" aria-labelledby="two-factor-title" data-testid="two-factor-enabled">
      <div className="spread">
        <h2 id="two-factor-title">{t.security.twoFactorTitle}</h2>
        <StatusBadge on />
      </div>
      <dl className="dl">
        <dt>{t.security.onSince}</dt>
        <dd>{dateTime(status.confirmed_at)}</dd>
        <dt>{t.security.codesLeft}</dt>
        <dd data-testid="recovery-codes-left">{status.recovery_codes_left}</dd>
      </dl>
      {status.recovery_codes_left < LOW_CODES && <Alert kind="warning">{t.security.codesLow}</Alert>}
      <div className="row">
        <ConfirmAction
          testId="two-factor-regenerate"
          label={t.security.regenerate}
          icon={<KeyRound size={16} aria-hidden="true" />}
          title={t.security.regenerateTitle}
          body={t.security.regenerateBody}
          confirmLabel={t.security.regenerate}
          small
          action={regenerateRecoveryCodes}
          schema={recoveryCodesSchema}
          onDone={regenerated}
        >
          <TextField name="password" type="password" label={t.security.password} required autoComplete="current-password" maxLength={255} />
          <TextField name="code" label={t.security.code} required inputMode="numeric" autoComplete="one-time-code" maxLength={7} />
        </ConfirmAction>
        <ConfirmAction
          testId="two-factor-disable"
          tone="danger"
          label={t.security.disable}
          icon={<ShieldOff size={16} aria-hidden="true" />}
          title={t.security.disableTitle}
          body={status.required ? `${t.security.disableBody} ${t.security.disableRequiredBody}` : t.security.disableBody}
          confirmLabel={t.security.disable}
          small
          action={disableTwoFactor}
          schema={disableTwoFactorSchema}
          onDone={disabled}
        >
          <TextField name="password" type="password" label={t.security.password} required autoComplete="current-password" maxLength={255} />
          <TextField name="code" label={t.security.code} inputMode="numeric" autoComplete="one-time-code" maxLength={7} />
          <TextField name="recovery_code" label={t.security.recoveryCode} hint={t.security.recoveryCodeHint} autoComplete="off" maxLength={32} />
        </ConfirmAction>
      </div>
    </section>
  );
}

/** Shown once, right after they are made: copy, download, then confirm they are saved. */
function RecoveryCodes({ fresh, onDone }: { fresh: Fresh; onDone: () => void }) {
  const { t } = useT();
  const [copied, setCopied] = useState(false);
  const headingRef = useRef<HTMLHeadingElement>(null);
  const text = fresh.codes.join("\n");

  useEffect(() => headingRef.current?.focus(), []);

  async function copy() {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
    } catch {
      setCopied(false);
    }
  }

  return (
    <section className="card stack" aria-labelledby="recovery-codes-title" data-testid="recovery-codes">
      {fresh.message && <Alert kind="success">{fresh.message}</Alert>}
      <h2 id="recovery-codes-title" ref={headingRef} tabIndex={-1}>
        {t.security.codesTitle}
      </h2>
      <Alert kind="warning">{t.security.codesBody}</Alert>
      <ol className={styles.codes} data-testid="recovery-code-list">
        {fresh.codes.map((code) => (
          <li key={code}>{code}</li>
        ))}
      </ol>
      <div className="row">
        <button type="button" className="btn" onClick={copy}>
          <Copy size={16} aria-hidden="true" />
          {t.security.copy}
        </button>
        <a className="btn" href={`data:text/plain;charset=utf-8,${encodeURIComponent(`${text}\n`)}`} download="carpet-platform-recovery-codes.txt">
          <Download size={16} aria-hidden="true" />
          {t.security.download}
        </a>
        <button type="button" className="btn btn-primary" onClick={onDone} data-testid="recovery-codes-done">
          {t.security.done}
        </button>
        <span aria-live="polite">{copied ? t.security.copied : ""}</span>
      </div>
    </section>
  );
}
