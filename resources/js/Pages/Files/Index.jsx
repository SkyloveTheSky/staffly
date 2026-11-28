import { Head, Link, router, usePage } from "@inertiajs/react";
import { useRef, useState } from "react";
import BrandMark from "@/Components/BrandMark";
import ConfirmDialog from "@/Components/ConfirmDialog";
import { FileGrid, FilePreview } from "@/Components/FileGrid";
import HeaderTools from "@/Components/HeaderTools";
import Sidebar from "@/Components/User/Sidebar";
import { colors } from "@/config/colors";
import { useSidebar } from "@/hooks/useSidebar";
import { useT } from "@/i18n";

export default function Index({ area = null, boxes = [], files = [], canWrite = false, canDelete = false }) {
    const t = useT();
    const page = usePage().props;
    const user = page.auth?.user;
    const flash = page.flash || {};
    const errors = page.errors || {};
    const { isOpen, setIsOpen, offset } = useSidebar();
    const [preview, setPreview] = useState(null);
    const [pendingDelete, setPendingDelete] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const fileInput = useRef(null);

    const areaUrl = (next) => (next ? route("files.index", { area: next }) : route("files.index"));

    const uploadFile = (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        router.post(route("files.upload"), { file }, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                if (fileInput.current) fileInput.current.value = "";
            },
        });
    };

    const confirmDelete = () => {
        if (!pendingDelete) return;
        setDeleting(true);
        router.delete(route("files.destroy"), {
            data: { path: pendingDelete.path },
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setPendingDelete(null);
            },
        });
    };

    const copy = {
        hr: { title: t("files.fromHr"), help: t("files.fromHrHelp") },
        documents: { title: t("files.justificatifs"), help: t("files.justificatifsHelp") },
        payrolls: { title: t("files.payrolls"), help: t("files.payrollsHelp") },
    };
    const current = area ? copy[area] : null;
    const countByKey = Object.fromEntries((boxes || []).map((box) => [box.key, box.count]));

    return (
        <>
            <Head title={t("files.title")} />
            <Sidebar user={user} currentPage="files.index" isOpen={isOpen} setIsOpen={setIsOpen} />
            <div className="app-page" style={{ ...styles.page, marginLeft: offset }}>
                <div className="app-header" style={styles.header}>
                    <BrandMark />
                    <div>
                        <h1 style={styles.title}>{t("files.title")}</h1>
                        <p style={styles.subtitle}>{t("files.subtitle")}</p>
                    </div>
                    <HeaderTools />
                </div>

                {flash?.success && <p style={styles.success}>{flash.success}</p>}
                {errors?.file && <p style={styles.error}>{errors.file}</p>}

                {!area && (
                    <div style={styles.boxes}>
                        <Box title={copy.hr.title} help={copy.hr.help} count={countByKey.hr || 0} href={areaUrl("hr")} t={t} />
                        <Box title={copy.documents.title} help={copy.documents.help} count={countByKey.documents || 0} href={areaUrl("documents")} t={t} />
                        <Box title={copy.payrolls.title} help={copy.payrolls.help} count={countByKey.payrolls || 0} href={areaUrl("payrolls")} t={t} />
                    </div>
                )}

                {area && current && (
                    <>
                        <Link href={areaUrl(null)} aria-label={t("files.back")} title={t("files.back")} style={styles.back}>
                            <img src="/assets/icon/back.svg" alt="" style={styles.backIcon} />
                        </Link>
                        <div style={styles.sectionHead}>
                            <div>
                                <h2 style={styles.cardTitle}>{current.title}</h2>
                                <p style={styles.help}>{current.help}</p>
                            </div>
                            {canWrite ? (
                                <button type="button" style={styles.secondary} onClick={() => fileInput.current?.click()}>
                                    {t("files.upload")}
                                </button>
                            ) : (
                                <span style={styles.badge}>{t("files.readOnly")}</span>
                            )}
                        </div>
                        <FileGrid
                            files={files}
                            canDelete={canDelete}
                            onPreview={setPreview}
                            onDelete={setPendingDelete}
                        />
                        <input ref={fileInput} type="file" hidden onChange={uploadFile} />
                    </>
                )}
            </div>
            <FilePreview file={preview} onClose={() => setPreview(null)} />
            <ConfirmDialog
                show={!!pendingDelete}
                title={t("files.deleteFileTitle")}
                message={t("files.deleteFileBody", { name: pendingDelete?.name })}
                processing={deleting}
                onConfirm={confirmDelete}
                onClose={() => !deleting && setPendingDelete(null)}
            />
        </>
    );
}

function Box({ title, help, count, href, t }) {
    return (
        <Link href={href} style={styles.box}>
            <span style={styles.cardTitle}>{title}</span>
            <span style={styles.help}>{help}</span>
            <span style={styles.meta}>{t("files.items", { count })}</span>
        </Link>
    );
}

const styles = {
    page: { minHeight: "100vh", background: colors.background, fontFamily: "system-ui, sans-serif", padding: "24px", transition: "margin-left 0.3s ease" },
    header: { display: "flex", alignItems: "center", gap: "16px", background: colors.surface, padding: "20px 24px", borderRadius: "var(--radius-surface)", marginBottom: "24px", border: `1px solid ${colors.border}` },
    title: { fontSize: "18px", fontWeight: "600", color: colors.dark, margin: 0 },
    subtitle: { fontSize: "13px", color: colors.muted, margin: 0 },
    success: { background: colors.successBg, color: "#276749", padding: "10px 14px", borderRadius: "var(--radius-control)", marginBottom: "16px" },
    error: { color: colors.error, fontSize: "13px", margin: "0 0 12px" },
    boxes: { display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(220px, 1fr))", gap: "16px" },
    box: { background: colors.surface, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-surface)", padding: "20px", textAlign: "left", cursor: "pointer", display: "flex", flexDirection: "column", gap: "8px", textDecoration: "none" },
    cardTitle: { fontSize: "16px", fontWeight: 600, color: colors.dark, margin: 0 },
    help: { fontSize: "13px", color: colors.muted, margin: 0 },
    meta: { fontSize: "12px", color: colors.muted, fontWeight: 600 },
    back: {
        display: "inline-flex",
        alignItems: "center",
        justifyContent: "center",
        width: 32,
        height: 32,
        marginBottom: "12px",
        background: colors.surface,
        border: `1px solid ${colors.border}`,
        borderRadius: "var(--radius-control)",
        textDecoration: "none",
    },
    backIcon: { width: 16, height: 16, display: "block" },
    sectionHead: { display: "flex", justifyContent: "space-between", gap: "12px", alignItems: "flex-start", marginBottom: "16px" },
    secondary: { height: "38px", background: colors.surface, color: colors.dark, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-control)", padding: "0 12px", fontSize: "13px", fontWeight: 600, cursor: "pointer" },
    badge: { fontSize: "12px", fontWeight: 600, color: colors.muted, background: "#edf2f7", borderRadius: "999px", padding: "6px 10px" },
};
