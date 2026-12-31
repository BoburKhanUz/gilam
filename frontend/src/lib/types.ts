/**
 * Admin API shapes used by the web app (schema names from
 * docs/api/openapi.yaml). Checked against captured responses in
 * tests/contract.test.ts.
 */
export type SubscriptionStateValue = "trialing" | "active" | "past_due" | "expired" | "cancelled" | "none";
export const SUBSCRIPTION_STATES: SubscriptionStateValue[] = ["trialing", "active", "past_due", "expired", "cancelled", "none"];

export type PaymentMethod = "cash" | "card" | "bank_transfer" | "online";
export const PAYMENT_METHODS: PaymentMethod[] = ["cash", "card", "bank_transfer", "online"];

export type BillingInterval = "month" | "year";
export type FactoryStatus = "active" | "suspended";
export type UserStatus = "active" | "suspended" | string;

export type PlanRef = { id: number; code: string; name: string };

/** SubscriptionSummary — the entitlement summary the API enforces. */
export type SubscriptionSummary = {
  state: SubscriptionStateValue;
  read_only: boolean;
  plan: PlanRef | null;
  features: Record<string, boolean>;
  limits: Record<string, number | null>;
  trial_ends_at: string | null;
  current_period_ends_at: string | null;
  grace_ends_at: string | null;
  cancel_at_period_end: boolean;
};

/** Staff (the owner account). */
export type Staff = {
  id: number;
  first_name: string | null;
  last_name: string | null;
  name: string;
  phone: string | null;
  email: string | null;
  role: string;
  status: UserStatus;
  last_login_at: string | null;
  created_at: string;
};

/** The signed-in Super Admin's two-factor authentication (Phase 16b; GET /auth/two-factor). */
export type TwoFactorStatus = { enabled: boolean; confirmed_at: string | null; recovery_codes_left: number; required: boolean };

/** A QR code drawn on the server: the dark modules as one SVG path (src/lib/qr.ts). */
export type QrMatrix = { side: number; path: string };

/** A customer account as the support lookup shows it (Phase 16b; docs/api/v1/admin-customers.md). */
export type AdminCustomer = {
  id: number;
  name: string;
  phone: string | null;
  email: string | null;
  status: UserStatus;
  created_at: string | null;
  last_login_at: string | null;
};

export type FactorySettings = {
  accepts_orders: boolean;
  accepts_pickup: boolean;
  accepts_delivery: boolean;
  minimum_order_amount: number;
};

/** AdminFactory */
export type AdminFactory = {
  id: number;
  legal_name: string;
  display_name: string;
  phone: string;
  secondary_phone: string | null;
  email: string | null;
  description: string | null;
  address_line: string | null;
  city: string | null;
  district: string | null;
  latitude: number | null;
  longitude: number | null;
  logo_url: string | null;
  status: FactoryStatus;
  settings: FactorySettings;
  created_at: string;
  updated_at: string;
  owner: Staff | null;
  employees_count: number;
  /** The customers' stars; null before the first review. */
  rating: { average: number; count: number } | null;
  subscription: SubscriptionSummary;
};

/** SubscriptionPlan (admin view). */
export type SubscriptionPlan = {
  id: number;
  code: string;
  name: string;
  description: string | null;
  price: number;
  billing_interval: BillingInterval;
  trial_days: number;
  features: Record<string, boolean | number | null>;
  is_active: boolean;
  sort_order: number;
  subscriptions_count: number;
  created_at: string;
  updated_at: string;
};

type LocalizedName = { uz: string; ru: string };

/** Region (docs/api/v1/admin-platform.md); `districts` only for a single one. */
export type Region = {
  id: number;
  code: string;
  name: LocalizedName;
  is_open: boolean;
  opened_at: string | null;
  districts_count: number;
  open_districts_count: number;
  factories_count: number;
  waiting_count: number;
  districts?: District[];
};

export type District = {
  id: number;
  region_id: number;
  code: string;
  name: LocalizedName;
  is_city: boolean;
  is_center: boolean;
  /** Its own switch; customers are served when the region is open too. */
  is_open: boolean;
  opened_at: string | null;
  required_factories: number;
  factories_count: number;
  waiting_count: number;
};

export type FeatureCatalogueEntry = { key: string; type: "flag" | "limit" };

/** SubscriptionPayment (admin view). */
export type SubscriptionPayment = {
  id: number;
  subscription_id: number;
  amount: number;
  method: PaymentMethod;
  reference: string | null;
  paid_at: string;
  period_starts_at: string;
  period_ends_at: string;
  recorded_by: number | null;
  notes: string | null;
  created_at: string;
};

export type SubscriptionTerm = {
  id: number;
  plan: PlanRef | null;
  status: string;
  price: number;
  billing_interval: BillingInterval;
  trial_ends_at: string | null;
  current_period_starts_at: string | null;
  current_period_ends_at: string | null;
  grace_ends_at: string | null;
  cancel_at_period_end: boolean;
  cancelled_at: string | null;
  ended_at: string | null;
  created_at: string;
};

/** SubscriptionOverview (admin view). */
export type SubscriptionOverview = {
  subscription: SubscriptionSummary & { price: number | null; billing_interval: BillingInterval | null; current_period_starts_at: string | null };
  usage: Record<string, { used: number; allowed: number | null }>;
  payments: SubscriptionPayment[];
  history: SubscriptionTerm[];
};

export type ReportPeriod = {
  type: string;
  from: string;
  to: string;
  timezone: string;
  previous: { from: string; to: string } | null;
  next: { from: string; to: string } | null;
};

/** PlatformDashboard */
export type PlatformDashboard = {
  period: ReportPeriod;
  factories: { total: number; active: number; suspended: number };
  subscriptions: Record<SubscriptionStateValue, number>;
  plans: { plan: PlanRef & { is_active: boolean }; factories: number }[];
  employees: { total: number; factories_at_limit: number };
  payments_received: { amount: number; count: number };
  new_subscriptions: number;
  cancellations: number;
  expirations: number;
  payments_by_month: { month: string; amount: number; count: number }[];
};

/** PlatformSubscriptionPayment */
export type PlatformSubscriptionPayment = SubscriptionPayment & {
  factory: { id: number; display_name: string } | null;
  plan: PlanRef | null;
  plan_recorded: boolean;
  recorded_by_name: string | null;
};

export type PaymentTotals = {
  amount: number;
  count: number;
  by_plan: { plan: PlanRef | null; amount: number; count: number }[];
  by_method: { method: PaymentMethod; amount: number; count: number }[];
};

/** PlatformAuditLog */
export type PlatformAuditLog = {
  id: number;
  action: string;
  scope: "platform" | "factory";
  factory: { id: number; display_name: string } | null;
  actor: { id: number; name: string | null; role: string | null } | null;
  subject_type: string | null;
  subject_id: number | null;
  metadata: Record<string, unknown> | null;
  details_withheld: boolean;
  request_id: string | null;
  created_at: string;
};
