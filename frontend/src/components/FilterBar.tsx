import Form from "next/form";
import Link from "next/link";
import { Search } from "lucide-react";

/**
 * GET filters (next/form: client navigation with JS, a plain GET without).
 * Filters live in the URL, so results are shareable and the back button works.
 */
export function FilterBar({ action, label, children, clearHref, applyLabel, clearLabel, active }: { action: string; label: string; children: React.ReactNode; clearHref: string; applyLabel: string; clearLabel: string; active: boolean }) {
  return (
    <Form action={action} className="filters" aria-label={label} role="search">
      {children}
      <button type="submit" className="btn">
        <Search size={16} aria-hidden="true" />
        {applyLabel}
      </button>
      {active && (
        <Link href={clearHref} className="btn btn-ghost">
          {clearLabel}
        </Link>
      )}
    </Form>
  );
}
