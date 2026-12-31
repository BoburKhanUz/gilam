import { describe, expect, it } from "vitest";
import dashboard from "../fixtures/dashboard.json";
import factories from "../fixtures/factories.json";
import factory from "../fixtures/factory.json";
import sub from "../fixtures/factory_sub.json";
import plans from "../fixtures/plans.json";
import payments from "../fixtures/payments.json";
import audit from "../fixtures/audit.json";
import owner from "../fixtures/owner.json";
import { SUBSCRIPTION_STATES } from "@/lib/types";

/**
 * Captured admin API responses (dev stack, Phase 12) must carry every field
 * the web app reads — the types in src/lib/types.ts are hand-written.
 */
const keys = (o: object) => Object.keys(o).sort();
const has = (o: object, fields: string[]) => expect(keys(o)).toEqual(expect.arrayContaining(fields));

const SUMMARY = ["state", "read_only", "plan", "features", "limits", "trial_ends_at", "current_period_ends_at", "grace_ends_at", "cancel_at_period_end"];
const FACTORY = ["id", "legal_name", "display_name", "phone", "secondary_phone", "email", "description", "address_line", "city", "district", "latitude", "longitude", "status", "settings", "owner", "employees_count", "rating", "subscription", "created_at"];

describe("admin API contract (captured fixtures)", () => {
  it("envelopes", () => {
    for (const r of [dashboard, factories, factory, sub, plans, payments, audit, owner]) expect(r.success).toBe(true);
    expect(factories.meta.pagination).toMatchObject({ current_page: 1 });
    expect(payments.meta.pagination).toBeDefined();
  });

  it("AdminFactory + SubscriptionSummary + Staff", () => {
    for (const f of [factory.data.factory, ...factories.data.items]) {
      has(f, FACTORY);
      has(f.subscription, SUMMARY);
      expect(SUBSCRIPTION_STATES).toContain(f.subscription.state);
      has(f.settings, ["accepts_orders", "accepts_pickup", "accepts_delivery", "minimum_order_amount"]);
      has(f.owner!, ["id", "first_name", "last_name", "name", "phone", "email", "status", "last_login_at"]);
    }
    has(owner.data, ["owner", "factory"]);
  });

  it("SubscriptionOverview", () => {
    has(sub.data, ["subscription", "usage", "payments", "history"]);
    has(sub.data.subscription, [...SUMMARY, "price", "billing_interval", "current_period_starts_at"]);
    has(sub.data.usage.max_employees, ["used", "allowed"]);
    has(sub.data.payments[0], ["id", "amount", "method", "reference", "paid_at", "period_starts_at", "period_ends_at", "notes"]);
    has(sub.data.history[0], ["id", "plan", "status", "price", "billing_interval", "current_period_starts_at", "current_period_ends_at", "cancel_at_period_end", "cancelled_at", "created_at"]);
  });

  it("plans with the feature catalogue (forms never use plan codes)", () => {
    has(plans.data, ["plans", "features_catalogue"]);
    has(plans.data.plans[0], ["id", "code", "name", "description", "price", "billing_interval", "trial_days", "features", "is_active", "sort_order", "subscriptions_count"]);
    for (const f of plans.data.features_catalogue) expect(["flag", "limit"]).toContain(f.type);
    for (const p of plans.data.plans) expect(keys(p.features)).toEqual(plans.data.features_catalogue.map((f) => f.key).sort());
  });

  it("PlatformDashboard", () => {
    const d = dashboard.data.dashboard;
    has(d, ["period", "factories", "subscriptions", "plans", "employees", "payments_received", "new_subscriptions", "cancellations", "expirations", "payments_by_month"]);
    expect(keys(d.subscriptions)).toEqual([...SUBSCRIPTION_STATES].sort());
    has(d.period, ["type", "from", "to", "timezone", "previous", "next"]);
    expect(d).not.toHaveProperty("revenue");
    expect(d).not.toHaveProperty("mrr");
  });

  it("PlatformSubscriptionPayment + totals", () => {
    has(payments.data, ["items", "totals", "period"]);
    has(payments.data.items[0], ["factory", "plan", "plan_recorded", "recorded_by_name", "amount", "method", "paid_at"]);
    has(payments.data.totals, ["amount", "count", "by_plan", "by_method"]);
    const sum = payments.data.totals.by_plan.reduce((s, r) => s + r.amount, 0);
    expect(sum).toBe(payments.data.totals.amount);
  });

  it("PlatformAuditLog: factory-internal entries withhold details and actor names (D2)", () => {
    has(audit.data, ["items", "actions"]);
    for (const e of audit.data.items) {
      has(e, ["id", "action", "scope", "factory", "actor", "subject_type", "subject_id", "metadata", "details_withheld", "created_at"]);
      if (e.scope === "factory") {
        expect(e.metadata).toBeNull();
        expect(e.details_withheld).toBe(true);
        expect(e.actor?.name ?? null).toBeNull();
      }
    }
  });
});
