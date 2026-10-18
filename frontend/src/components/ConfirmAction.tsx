"use client";

import { useCallback, useId, useRef, useState } from "react";
import type { FormState } from "@/lib/errors";
import type { Schema } from "@/lib/schemas";
import { Alert } from "./Alert";
import { ActionForm, SubmitButton, type Action } from "./Form";
import { useT } from "./I18nProvider";
import styles from "./ConfirmAction.module.css";

/**
 * A button that opens a modal confirmation dialog (native <dialog>: focus
 * moves in, Escape closes, the page behind is inert). The dialog states
 * the consequence and may hold fields (reason, payment…); the Server
 * Action runs only on explicit confirmation, once, and its outcome is
 * announced next to the trigger.
 */
export function ConfirmAction({
  label,
  icon,
  tone = "default",
  title,
  body,
  confirmLabel,
  action,
  hidden = {},
  schema,
  children,
  successMessage,
  triggerClassName,
  wide,
  small,
  testId,
  onDone,
}: {
  label: string;
  icon?: React.ReactNode;
  tone?: "default" | "primary" | "danger";
  title: string;
  body: React.ReactNode;
  confirmLabel: string;
  action: Action;
  hidden?: Record<string, string>;
  schema?: Schema;
  children?: React.ReactNode;
  successMessage?: string;
  triggerClassName?: string;
  wide?: boolean;
  /** Compact trigger (inside cards / table rows). */
  small?: boolean;
  testId?: string;
  /** Receives the successful result once the dialog has closed (e.g. codes to show). */
  onDone?: (state: FormState) => void;
}) {
  const { t } = useT();
  const dialogRef = useRef<HTMLDialogElement>(null);
  const [round, setRound] = useState(0);
  const [done, setDone] = useState<string | null>(null);
  const titleId = useId();
  const bodyId = useId();
  const btn = (tone === "danger" ? "btn btn-danger" : tone === "primary" ? "btn btn-primary" : "btn") + (small ? " btn-sm" : "");

  const open = () => {
    setRound((n) => n + 1);
    setDone(null);
    dialogRef.current?.showModal();
  };
  const close = () => dialogRef.current?.close();
  const onSuccess = useCallback(
    (state: FormState) => {
      dialogRef.current?.close();
      setDone(state.message ?? successMessage ?? t.common.done);
      onDone?.(state);
    },
    [successMessage, t.common.done, onDone],
  );

  return (
    <>
      <button type="button" className={triggerClassName ?? btn} onClick={open} data-testid={testId}>
        {icon}
        {label}
      </button>
      <span className={styles.status} aria-live="polite">
        {done && <Alert kind="success">{done}</Alert>}
      </span>
      <dialog ref={dialogRef} className={`${styles.dialog}${wide ? ` ${styles.wide}` : ""}`} aria-labelledby={titleId} aria-describedby={bodyId}>
        <ActionForm key={round} action={action} schema={schema} onSuccess={onSuccess} className={styles.form}>
          <h2 id={titleId}>{title}</h2>
          <div id={bodyId} className={styles.body}>
            {body}
          </div>
          {Object.entries(hidden).map(([name, value]) => (
            <input key={name} type="hidden" name={name} value={value} />
          ))}
          {children && <div className={styles.fields}>{children}</div>}
          <div className="form-actions">
            <button type="button" className="btn" onClick={close}>
              {t.common.cancel}
            </button>
            <SubmitButton className={tone === "danger" ? "btn btn-danger" : "btn btn-primary"}>{confirmLabel}</SubmitButton>
          </div>
        </ActionForm>
      </dialog>
    </>
  );
}
