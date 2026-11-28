import { useT } from "@/i18n";
import { colors } from "@/config/colors";

export function formatFileSize(bytes, t) {
    if (!bytes) return `0 ${t("files.bytes")}`;
    const units = [t("files.bytes"), t("files.kb"), t("files.mb"), t("files.gb")];
    let index = 0;
    let value = bytes;
    while (value >= 1024 && index < units.length - 1) {
        value /= 1024;
        index += 1;
    }
    return `${value.toFixed(value >= 10 || index === 0 ? 0 : 1)} ${units[index]}`;
}

function ext(name) {
    const part = String(name || "").split(".").pop();
    return (part || "FILE").slice(0, 4).toUpperCase();
}

export function FileGrid({ files = [], canDelete = false, onPreview, onDelete, emptyLabel }) {
    const t = useT();
    const list = Array.isArray(files) ? files : [];

    if (list.length === 0) {
        return <div style={styles.empty}>{emptyLabel || t("files.empty")}</div>;
    }

    return (
        <div className="app-cards" style={styles.grid}>
            {list.map((file) => (
                <div key={file.path} style={styles.card}>
                    <button
                        type="button"
                        style={styles.cardMain}
                        onClick={() => {
                            if (file.preview) onPreview?.(file);
                            else window.open(file.download);
                        }}
                    >
                        {file.preview_kind === "image" ? (
                            <img src={file.url} alt="" style={styles.thumb} />
                        ) : (
                            <div style={styles.fileBadge}>{ext(file.name)}</div>
                        )}
                        <span style={styles.cardName}>{file.name}</span>
                        <span style={styles.meta}>{formatFileSize(file.size, t)}</span>
                    </button>
                    <div style={styles.cardActions}>
                        <a href={file.download} style={styles.link}>{t("files.download")}</a>
                        {canDelete && (
                            <button type="button" style={styles.delete} onClick={() => onDelete?.(file)}>
                                {t("files.delete")}
                            </button>
                        )}
                    </div>
                </div>
            ))}
        </div>
    );
}

export function FilePreview({ file, onClose }) {
    const t = useT();
    if (!file) return null;

    return (
        <div style={styles.overlay} onClick={onClose}>
            <div style={styles.modal} onClick={(e) => e.stopPropagation()}>
                {file.preview_kind === "pdf" ? (
                    <iframe title={file.name} src={file.url} style={styles.pdfFrame} />
                ) : (
                    <img src={file.url} alt={file.name} style={styles.previewImg} />
                )}
                <p style={styles.cardName}>{file.name}</p>
                <div style={styles.previewActions}>
                    <a href={file.download} style={styles.link}>{t("files.download")}</a>
                    <button type="button" style={styles.secondary} onClick={onClose}>
                        {t("common.close")}
                    </button>
                </div>
            </div>
        </div>
    );
}

const styles = {
    empty: { background: colors.surface, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-surface)", padding: "24px", textAlign: "center", color: colors.muted, fontSize: "13px" },
    grid: { display: "grid", gridTemplateColumns: "repeat(auto-fill, minmax(180px, 1fr))", gap: "12px" },
    card: { background: colors.surface, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-surface)", padding: "12px", display: "flex", flexDirection: "column", gap: "8px" },
    cardMain: { border: "none", background: "transparent", cursor: "pointer", textAlign: "left", display: "flex", flexDirection: "column", gap: "8px", padding: 0 },
    thumb: { width: "100%", height: "88px", objectFit: "cover", borderRadius: "var(--radius-control)", background: "#f7fafc" },
    fileBadge: { width: "48px", height: "48px", borderRadius: "var(--radius-control)", background: "#edf2f7", color: colors.dark, display: "flex", alignItems: "center", justifyContent: "center", fontSize: "11px", fontWeight: 700 },
    cardName: { fontSize: "13px", fontWeight: 600, color: colors.dark, margin: 0, overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" },
    meta: { fontSize: "12px", color: colors.muted },
    cardActions: { display: "flex", justifyContent: "space-between", gap: "8px" },
    link: { fontSize: "12px", color: colors.btnPrimary, textDecoration: "none", fontWeight: 600 },
    delete: { border: "none", background: "transparent", color: colors.error, cursor: "pointer", fontSize: "12px", fontWeight: 600, padding: 0 },
    overlay: { position: "fixed", inset: 0, background: "rgba(15,23,42,0.45)", display: "flex", alignItems: "center", justifyContent: "center", zIndex: 1300, padding: "16px" },
    modal: { background: colors.surface, borderRadius: "var(--radius-surface)", padding: "16px", maxWidth: "min(860px, 100%)", width: "100%", display: "flex", flexDirection: "column", gap: "12px" },
    previewImg: { maxWidth: "100%", maxHeight: "70vh", objectFit: "contain", borderRadius: "var(--radius-control)" },
    pdfFrame: { width: "100%", height: "70vh", border: `1px solid ${colors.border}`, borderRadius: "var(--radius-surface)", background: "#fff" },
    previewActions: { display: "flex", justifyContent: "space-between", alignItems: "center" },
    secondary: { height: "38px", background: colors.surface, color: colors.dark, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-control)", padding: "0 12px", fontSize: "13px", fontWeight: 600, cursor: "pointer" },
};
