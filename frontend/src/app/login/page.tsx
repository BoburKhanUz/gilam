import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { LocaleSwitcher } from "@/components/LocaleSwitcher";
import { getDictionary } from "@/lib/i18n/server";
import { LOGIN_ERRORS, type LoginError } from "@/lib/login";
import { safeNext } from "@/lib/origin";
import { getPendingChallenge, getSession } from "@/lib/session";
import { LoginForm } from "./LoginForm";
import styles from "./login.module.css";

export async function generateMetadata(): Promise<Metadata> {
  const { t } = await getDictionary();
  return { title: t.login.submit };
}

type Search = Promise<Record<string, string | string[] | undefined>>;

export default async function LoginPage({ searchParams }: { searchParams: Search }) {
  const params = await searchParams;
  const next = safeNext(typeof params.next === "string" ? params.next : "/");
  if (await getSession()) redirect(next);

  const { t } = await getDictionary();
  const error = LOGIN_ERRORS.find((e) => e === params.error) as LoginError | undefined;
  const seconds = typeof params.seconds === "string" ? Number(params.seconds) || null : null;
  const notice = params.expired ? t.login.expired : params.loggedOut ? t.login.loggedOut : null;
  // Phase 16b: a password step that is waiting for its two-factor code.
  const step = (await getPendingChallenge()) ? "code" : "password";

  return (
    <main className={styles.page}>
      <div className={styles.panel}>
        <div className={styles.brand}>
          <span className={styles.logo} aria-hidden="true">CP</span>
          <div>
            <p className={styles.product}>{t.app.name}</p>
            <h1 className={styles.title}>{t.login.title}</h1>
          </div>
        </div>
        <p className="muted">{t.login.subtitle}</p>
        <LoginForm next={next} step={step} initialError={error ?? null} initialSeconds={seconds} notice={notice} />
        <div className={styles.footer}>
          <LocaleSwitcher />
        </div>
      </div>
    </main>
  );
}
