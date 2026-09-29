"use client";

import { createContext, useActionState, useContext, useEffect, useId, useRef, useState } from "react";
import { useFormStatus } from "react-dom";
import { IDLE, type FormState } from "@/lib/errors";
import { formValues, validate, type Errors } from "@/lib/validation";
import type { Schema } from "@/lib/schemas";
import { Alert } from "./Alert";
import { useT } from "./I18nProvider";

type Ctx = { errors: Errors; values: Record<string, string> | undefined; describedBy: (name: string) => string | undefined; idFor: (name: string) => string };
const FormCtx = createContext<Ctx | null>(null);

function useFormCtx(): Ctx {
  const ctx = useContext(FormCtx);
  if (!ctx) throw new Error("form field outside <ActionForm>");
  return ctx;
}

export type Action = (state: FormState, formData: FormData) => Promise<FormState>;

/**
 * A Server Action form: validates with the shared schema before sending
 * (the action validates again, the API is the authority), shows the
 * API's field errors, keeps the input on failure and cannot be sent twice
 * while pending.
 */
export function ActionForm({
  action,
  schema,
  children,
  onSuccess,
  successMessage,
  className = "form",
  id,
}: {
  action: Action;
  schema?: Schema;
  children: React.ReactNode;
  onSuccess?: (state: FormState) => void;
  successMessage?: string;
  className?: string;
  id?: string;
}) {
  const { t } = useT();
  const [state, formAction, pending] = useActionState(action, IDLE);
  const [clientErrors, setClientErrors] = useState<Errors | null>(null);
  const baseId = useId();
  const summaryRef = useRef<HTMLDivElement>(null);
  const handled = useRef<number | undefined>(undefined);

  useEffect(() => {
    if (state.at === undefined || handled.current === state.at) return;
    handled.current = state.at;
    if (state.status === "success") onSuccess?.(state);
    if (state.status === "error") summaryRef.current?.focus();
  }, [state, onSuccess]);

  const errors: Errors = clientErrors ?? state.fieldErrors ?? {};
  const ctx: Ctx = {
    errors,
    values: state.status === "error" ? state.values : undefined,
    idFor: (name) => `${baseId}-${name.replace(/[^\w-]/g, "_")}`,
    describedBy: (name) => (errors[name] ? `${baseId}-${name.replace(/[^\w-]/g, "_")}-error` : undefined),
  };

  function onSubmit(event: React.FormEvent<HTMLFormElement>) {
    if (pending) {
      event.preventDefault();
      return;
    }
    if (!schema) return setClientErrors(null);
    const found = validate(formValues(new FormData(event.currentTarget)), schema, t);
    if (Object.keys(found).length > 0) {
      event.preventDefault();
      setClientErrors(found);
      const first = Object.keys(found)[0];
      requestAnimationFrame(() => document.getElementById(ctx.idFor(first))?.focus());
      return;
    }
    setClientErrors(null);
  }

  const showSummary = state.status === "error" && !clientErrors;
  return (
    <FormCtx.Provider value={ctx}>
      <form action={formAction} onSubmit={onSubmit} className={className} noValidate id={id} aria-busy={pending || undefined}>
        <div ref={summaryRef} tabIndex={-1}>
          {showSummary && (
            <Alert kind="error" detail={state.detail ? `${t.errors.serverSaid}: ${state.detail}` : null}>
              {state.message}
            </Alert>
          )}
          {clientErrors && <Alert kind="error">{t.errors.validation}</Alert>}
          {state.status === "success" && successMessage && <Alert kind="success">{successMessage}</Alert>}
        </div>
        {children}
      </form>
    </FormCtx.Provider>
  );
}

function FieldShell({ name, label, hint, required, wide, children }: { name: string; label: string; hint?: string; required?: boolean; wide?: boolean; children: React.ReactNode }) {
  const { t } = useT();
  const { errors, idFor } = useFormCtx();
  const id = idFor(name);
  return (
    <div className={`field${wide ? " field-wide" : ""}`}>
      <label htmlFor={id}>
        {label}
        {required ? (
          <span className="req" aria-hidden="true">
            {" "}
            *
          </span>
        ) : (
          <span className="muted"> ({t.common.optional})</span>
        )}
      </label>
      {children}
      {hint && (
        <span className="hint" id={`${id}-hint`}>
          {hint}
        </span>
      )}
      {errors[name]?.map((message) => (
        <span key={message} className="error" id={`${id}-error`}>
          {message}
        </span>
      ))}
    </div>
  );
}

function aria(ctx: Ctx, name: string, hint?: string) {
  const id = ctx.idFor(name);
  const described = [ctx.describedBy(name), hint ? `${id}-hint` : undefined].filter(Boolean).join(" ") || undefined;
  return { id, "aria-invalid": ctx.errors[name] ? (true as const) : undefined, "aria-describedby": described };
}

type InputProps = {
  name: string;
  label: string;
  hint?: string;
  required?: boolean;
  wide?: boolean;
  defaultValue?: string | number | null;
} & Omit<React.InputHTMLAttributes<HTMLInputElement>, "name" | "defaultValue" | "required">;

export function TextField({ name, label, hint, required, wide, defaultValue, type = "text", ...rest }: InputProps) {
  const ctx = useFormCtx();
  const echoed = type === "password" ? undefined : ctx.values?.[name];
  return (
    <FieldShell name={name} label={label} hint={hint} required={required} wide={wide}>
      <input
        {...rest}
        {...aria(ctx, name, hint)}
        key={echoed === undefined ? "initial" : `echo-${echoed}`}
        name={name}
        type={type}
        className="input"
        aria-required={required || undefined}
        defaultValue={echoed ?? (defaultValue ?? "").toString()}
      />
    </FieldShell>
  );
}

export function TextArea({ name, label, hint, required, defaultValue, maxLength }: { name: string; label: string; hint?: string; required?: boolean; defaultValue?: string | null; maxLength?: number }) {
  const ctx = useFormCtx();
  const echoed = ctx.values?.[name];
  return (
    <FieldShell name={name} label={label} hint={hint} required={required} wide>
      <textarea
        {...aria(ctx, name, hint)}
        key={echoed === undefined ? "initial" : `echo-${echoed}`}
        name={name}
        className="textarea"
        maxLength={maxLength}
        aria-required={required || undefined}
        defaultValue={echoed ?? defaultValue ?? ""}
      />
    </FieldShell>
  );
}

export function SelectField({
  name,
  label,
  hint,
  required,
  wide,
  defaultValue,
  options,
  placeholder,
  onChange,
}: {
  name: string;
  label: string;
  hint?: string;
  required?: boolean;
  wide?: boolean;
  defaultValue?: string | number | null;
  options: { value: string; label: string; disabled?: boolean }[];
  placeholder?: string;
  onChange?: (value: string) => void;
}) {
  const ctx = useFormCtx();
  const echoed = ctx.values?.[name];
  return (
    <FieldShell name={name} label={label} hint={hint} required={required} wide={wide}>
      <select
        {...aria(ctx, name, hint)}
        key={echoed === undefined ? "initial" : `echo-${echoed}`}
        name={name}
        className="select"
        aria-required={required || undefined}
        defaultValue={echoed ?? (defaultValue ?? "").toString()}
        onChange={onChange ? (e) => onChange(e.currentTarget.value) : undefined}
      >
        {placeholder !== undefined && <option value="">{placeholder}</option>}
        {options.map((o) => (
          <option key={o.value} value={o.value} disabled={o.disabled}>
            {o.label}
          </option>
        ))}
      </select>
    </FieldShell>
  );
}

/** Checkbox posting "1" when checked; the action treats absence as false. */
export function CheckField({ name, label, defaultChecked }: { name: string; label: string; defaultChecked?: boolean }) {
  const ctx = useFormCtx();
  const checked = ctx.values ? ctx.values[name] === "1" : Boolean(defaultChecked);
  return (
    <div className="field">
      <label className="check" htmlFor={ctx.idFor(name)}>
        <input key={ctx.values ? `echo-${checked}` : "initial"} id={ctx.idFor(name)} type="checkbox" name={name} value="1" defaultChecked={checked} />
        {label}
      </label>
    </div>
  );
}

export function SubmitButton({ children, pendingLabel, className = "btn btn-primary", icon }: { children: React.ReactNode; pendingLabel?: string; className?: string; icon?: React.ReactNode }) {
  const { pending } = useFormStatus();
  const { t } = useT();
  return (
    <button type="submit" className={className} disabled={pending} aria-disabled={pending}>
      {icon}
      {pending ? (pendingLabel ?? t.common.processing) : children}
    </button>
  );
}
