import { TriangleAlert, CircleCheck, Info, CircleX } from "lucide-react";

const ICONS = { error: CircleX, success: CircleCheck, warning: TriangleAlert, info: Info };

/** Message box: errors are announced assertively (role=alert), the rest politely (role=status). */
export function Alert({ kind, children, detail, title }: { kind: keyof typeof ICONS; children: React.ReactNode; detail?: string | null; title?: string }) {
  const Icon = ICONS[kind];
  return (
    <div className={`alert alert-${kind}`} role={kind === "error" ? "alert" : "status"}>
      <Icon size={18} aria-hidden="true" />
      <div className="stack">
        {title && <strong>{title}</strong>}
        <div>{children}</div>
        {detail && <div className="detail">{detail}</div>}
      </div>
    </div>
  );
}
