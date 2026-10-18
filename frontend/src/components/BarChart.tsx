import { groupDigits } from "@/lib/format";
import styles from "./BarChart.module.css";

export type Bar = { key: string; label: string; value: number; description: string };

/**
 * Bar chart without a chart library (SUPER_ADMIN_WEB.md §5): one column per
 * bar, each a tiny SVG whose rect height is an SVG attribute (no inline
 * styles under the strict CSP). Hidden from screen readers; the same
 * figures are in a table, visually hidden by its wrapper: a table grows to
 * its content whatever its width, so hidden itself it widened narrow pages.
 */
export function BarChart({ bars, caption, valueHeader, labelHeader }: { bars: Bar[]; caption: string; valueHeader: string; labelHeader: string }) {
  const max = Math.max(1, ...bars.map((b) => b.value));
  return (
    <figure className={styles.figure}>
      <div className={styles.plot} aria-hidden="true">
        {bars.map((b) => {
          const h = (b.value / max) * 100;
          return (
            <div key={b.key} className={styles.column} title={b.description}>
              <svg className={styles.svg} viewBox="0 0 10 100" preserveAspectRatio="none" focusable="false">
                <rect x="0" y={100 - h} width="10" height={Math.max(h, b.value > 0 ? 1 : 0)} className={styles.bar} />
              </svg>
              <span className={styles.label}>{b.label}</span>
            </div>
          );
        })}
      </div>
      <figcaption className="visually-hidden">{caption}</figcaption>
      <div className="visually-hidden">
        <table>
          <caption>{caption}</caption>
          <thead>
            <tr>
              <th scope="col">{labelHeader}</th>
              <th scope="col">{valueHeader}</th>
            </tr>
          </thead>
          <tbody>
            {bars.map((b) => (
              <tr key={b.key}>
                <th scope="row">{b.label}</th>
                <td>{b.description || groupDigits(b.value)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </figure>
  );
}
