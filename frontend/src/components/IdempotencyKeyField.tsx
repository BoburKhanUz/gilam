"use client";

import { useState } from "react";

/**
 * A hidden Idempotency-Key for one write (Phase 15, QF2): created when the
 * form mounts — each opening of a confirmation dialog is a new form — and
 * resent unchanged when the same form is submitted again after a failure,
 * so the API records the write once.
 */
export function IdempotencyKeyField() {
  const [key] = useState(() => crypto.randomUUID());

  return <input type="hidden" name="idempotency_key" value={key} />;
}
