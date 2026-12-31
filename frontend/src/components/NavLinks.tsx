"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { CreditCard, Factory, LayoutDashboard, MapPin, Receipt, ScrollText, ShieldCheck, UserSearch } from "lucide-react";
import { useT } from "./I18nProvider";
import styles from "./Shell.module.css";

export function NavLinks() {
  const { t } = useT();
  const pathname = usePathname();
  const items = [
    { href: "/", label: t.nav.dashboard, Icon: LayoutDashboard },
    { href: "/factories", label: t.nav.factories, Icon: Factory },
    { href: "/regions", label: t.nav.regions, Icon: MapPin },
    { href: "/plans", label: t.nav.plans, Icon: CreditCard },
    { href: "/payments", label: t.nav.payments, Icon: Receipt },
    { href: "/customers", label: t.nav.customers, Icon: UserSearch },
    { href: "/audit", label: t.nav.audit, Icon: ScrollText },
    { href: "/security", label: t.nav.security, Icon: ShieldCheck },
  ];
  return (
    <ul className={styles.nav}>
      {items.map(({ href, label, Icon }) => {
        const current = href === "/" ? pathname === "/" : pathname === href || pathname.startsWith(`${href}/`);
        return (
          <li key={href}>
            <Link href={href} className={styles.navLink} aria-current={current ? "page" : undefined}>
              <Icon size={18} aria-hidden="true" />
              <span>{label}</span>
            </Link>
          </li>
        );
      })}
    </ul>
  );
}
