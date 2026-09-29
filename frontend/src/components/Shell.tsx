import { LogOut, UserRound } from "lucide-react";
import type { Dictionary } from "@/lib/i18n";
import { LocaleSwitcher } from "./LocaleSwitcher";
import { NavLinks } from "./NavLinks";
import styles from "./Shell.module.css";

/** Authenticated layout: skip link, sidebar navigation, account bar, main. */
export function Shell({ t, userName, children }: { t: Dictionary; userName: string; children: React.ReactNode }) {
  return (
    <div className={styles.shell}>
      <a href="#main" className={styles.skip}>
        {t.app.skipToContent}
      </a>
      <aside className={styles.sidebar}>
        <div className={styles.brand}>
          <span className={styles.logo} aria-hidden="true">
            CP
          </span>
          <span>
            <span className={styles.brandName}>{t.app.name}</span>
            <span className={styles.brandPanel}>{t.app.panel}</span>
          </span>
        </div>
        <nav aria-label={t.app.primaryNav}>
          <NavLinks />
        </nav>
      </aside>
      <div className={styles.body}>
        <header className={styles.topbar}>
          <LocaleSwitcher />
          <div className={styles.account}>
            <span className={styles.user}>
              <UserRound size={16} aria-hidden="true" />
              <span className="visually-hidden">{t.app.signedInAs}: </span>
              {userName}
            </span>
            <form method="post" action="/auth/logout">
              <button type="submit" className="btn btn-sm">
                <LogOut size={16} aria-hidden="true" />
                {t.nav.logout}
              </button>
            </form>
          </div>
        </header>
        <main id="main" tabIndex={-1} className={styles.main}>
          {children}
        </main>
      </div>
    </div>
  );
}
