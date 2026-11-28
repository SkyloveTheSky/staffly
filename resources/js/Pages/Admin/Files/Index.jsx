import { Head, Link, router, usePage } from "@inertiajs/react";
import { useRef, useState } from "react";
import BrandMark from "@/Components/BrandMark";
import ConfirmDialog from "@/Components/ConfirmDialog";
import EmployeePicker from "@/Components/EmployeePicker";
import { FileGrid, FilePreview } from "@/Components/FileGrid";
import HeaderTools from "@/Components/HeaderTools";
import Sidebar from "@/Components/Admin/Sidebar";
import { colors } from "@/config/colors";
import { useSidebar } from "@/hooks/useSidebar";
import { useDateLocale, useT } from "@/i18n";

export default function Index({
    admin,
    view = "home",
    employees = [],
    recent = [],
    company_count = 0,
    selected_user = null,
    area = null,
    sections = [],
    counts = null,
}) {
    const t = useT();
    const dateLoc = useDateLocale();
    const page = usePage().props;
    const flash = page.flash || {};
    const errors = page.errors || {};
    const { isOpen, setIsOpen, offset } = useSidebar();
    const [pickedId, setPickedId] = useState(selected_user?.id ? String(selected_user.id) : "");
    const [preview, setPreview] = useState(null);
    const [pendingDelete, setPendingDelete] = useState(null);
    const [deleting, setDeleting] = useState(false);
    const fileInput = useRef(null);
    const [uploadSection, setUploadSection] = useState(null);

    const employeeUrl = (userId, nextArea) => route("admin.files.index", {
        view: "employee",
        user_id: userId,
        ...(nextArea ? { area: nextArea } : {}),
    });

    const uploadFile = (e) => {
        const file = e.target.files?.[0];
        if (!file || !uploadSection) return;
        const payload = { view: view === "company" ? "company" : "employee", section: uploadSection, file };
        if (selected_user?.id) payload.user_id = selected_user.id;
        router.post(route("admin.files.upload"), payload, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                if (fileInput.current) fileInput.current.value = "";
                setUploadSection(null);
            },
        });
    };

    const confirmDelete = () => {
        if (!pendingDelete) return;
        setDeleting(true);
        router.delete(route("admin.files.destroy"), {
            data: {
                path: pendingDelete.path,
                view,
                user_id: selected_user?.id || "",
                area: area || "",
            },
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setPendingDelete(null);
            },
        });
    };

    const formatWhen = (value) => {
        if (!value) return t("common.dash");
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return t("common.dash");
        return new Intl.DateTimeFormat(dateLoc, { day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit" }).format(date);
    };

    const recentPlace = (item) => {
        const areaLabel = t(`admin.files.area_${item.area}`);
        if (item.user_name) return `${item.user_name} · ${areaLabel}`;
        return areaLabel;
    };

    const sectionCopy = {
        company: { title: t("admin.files.company"), help: t("admin.files.companyHelp") },
        hr: { title: t("admin.files.givenToEmployee"), help: t("admin.files.givenHelp") },
        documents: { title: t("admin.files.receivedFromEmployee"), help: t("admin.files.receivedHelp") },
        images: { title: t("admin.files.photos"), help: t("admin.files.photosHelp") },
        payrolls: { title: t("admin.files.payrolls"), help: t("admin.files.payrollsHelp") },
    };

    return (
        <>
            <Head title={t("admin.files.title")} />
            <Sidebar admin={admin} currentPage="admin.files.index" isOpen={isOpen} setIsOpen={setIsOpen} />
            <div className="app-page" style={{ ...styles.page, marginLeft: offset }}>
                <div className="app-header" style={styles.header}>
                    <BrandMark />
                    <div>
                        <h1 style={styles.title}>{t("admin.files.heading")}</h1>
                        <p style={styles.subtitle}>{t("admin.files.subtitle")}</p>
                    </div>
                    <HeaderTools />
                </div>

                {flash?.success && <p style={styles.success}>{flash.success}</p>}
                {errors?.file && <p style={styles.error}>{errors.file}</p>}
                {errors?.name && <p style={styles.error}>{errors.name}</p>}

                {view === "home" && (
                    <div style={styles.homeGrid}>
                        <section style={styles.homeCard}>
                            <h2 style={styles.cardTitle}>{t("admin.files.byEmployee")}</h2>
                            <p style={styles.help}>{t("admin.files.byEmployeeHelp")}</p>
                            <EmployeePicker
                                employees={employees}
                                value={pickedId}
                                onChange={setPickedId}
                                allowEmpty={false}
                            />
                            {pickedId ? (
                                <Link href={employeeUrl(pickedId)} style={styles.primary}>
                                    {t("admin.files.open")}
                                </Link>
                            ) : (
                                <button type="button" style={{ ...styles.primary, opacity: 0.5, cursor: "not-allowed" }} disabled>
                                    {t("admin.files.open")}
                                </button>
                            )}
                        </section>
                        <section style={styles.homeCard}>
                            <h2 style={styles.cardTitle}>{t("admin.files.company")}</h2>
                            <p style={styles.help}>{t("admin.files.companyHelp")}</p>
                            <p style={styles.meta}>{t("admin.files.fileCount", { count: company_count })}</p>
                            <Link href={route("admin.files.index", { view: "company" })} style={styles.primary}>
                                {t("admin.files.open")}
                            </Link>
                        </section>
                        <section style={styles.homeCard}>
                            <h2 style={styles.cardTitle}>{t("admin.files.recent")}</h2>
                            {recent.length === 0 ? (
                                <p style={styles.help}>{t("admin.files.recentEmpty")}</p>
                            ) : (
                                <ul style={styles.recentList}>
                                    {recent.map((item) => (
                                        <li key={item.id} style={styles.recentItem}>
                                            <a href={item.download} style={styles.recentName}>{item.name}</a>
                                            <span style={styles.meta}>
                                                {recentPlace(item)} · {t("admin.files.by", { name: item.actor_name })} · {formatWhen(item.created_at)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </div>
                )}

                {view === "company" && (
                    <>
                        <BackLink href={route("admin.files.index")} label={t("admin.files.back")} />
                        <Section
                            copy={sectionCopy.company}
                            section={sections[0]}
                            onUpload={() => { setUploadSection("company"); fileInput.current?.click(); }}
                            onPreview={setPreview}
                            onDelete={setPendingDelete}
                        />
                    </>
                )}

                {view === "employee" && selected_user && (
                    <>
                        <BackLink
                            href={area ? employeeUrl(selected_user.id) : route("admin.files.index")}
                            label={t("admin.files.back")}
                        />
                        <h2 style={styles.person}>
                            {selected_user.first_name} {selected_user.last_name}
                        </h2>
                        {!area && (
                            <div style={styles.shortcutGrid}>
                                <Shortcut
                                    title={t("admin.files.documents")}
                                    count={counts?.documents || 0}
                                    href={employeeUrl(selected_user.id, "documents")}
                                    t={t}
                                />
                                <Shortcut
                                    title={t("admin.files.photos")}
                                    count={counts?.photos || 0}
                                    href={employeeUrl(selected_user.id, "photos")}
                                    t={t}
                                />
                                <Shortcut
                                    title={t("admin.files.payrolls")}
                                    count={counts?.payrolls || 0}
                                    href={employeeUrl(selected_user.id, "payrolls")}
                                    t={t}
                                />
                            </div>
                        )}
                        {area && sections.map((section) => (
                            <Section
                                key={section.key}
                                copy={sectionCopy[section.key] || { title: section.key, help: "" }}
                                section={section}
                                onUpload={() => { setUploadSection(section.key); fileInput.current?.click(); }}
                                onPreview={setPreview}
                                onDelete={setPendingDelete}
                            />
                        ))}
                    </>
                )}
                <input ref={fileInput} type="file" hidden onChange={uploadFile} />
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

function BackLink({ href, label }) {
    return (
        <Link href={href} aria-label={label} title={label} style={styles.back}>
            <img src="/assets/icon/back.svg" alt="" style={styles.backIcon} />
        </Link>
    );
}

function Shortcut({ title, count, href, t }) {
    return (
        <Link href={href} style={styles.shortcut}>
            <span style={styles.cardTitle}>{title}</span>
            <span style={styles.meta}>{t("admin.files.fileCount", { count })}</span>
        </Link>
    );
}

function Section({ copy, section, onUpload, onPreview, onDelete }) {
    const t = useT();
    if (!section) return null;
    return (
        <section style={styles.section}>
            <div style={styles.sectionHead}>
                <div>
                    <h3 style={styles.cardTitle}>{copy.title}</h3>
                    <p style={styles.help}>{copy.help}</p>
                </div>
                {section.can_upload ? (
                    <button type="button" style={styles.secondary} onClick={onUpload}>{t("files.upload")}</button>
                ) : (
                    <span style={styles.badge}>{t("admin.files.readOnly")}</span>
                )}
            </div>
            <FileGrid
                files={section.files}
                canDelete={section.can_delete}
                onPreview={onPreview}
                onDelete={onDelete}
            />
        </section>
    );
}

const styles = {
    page: { minHeight: "100vh", background: colors.background, fontFamily: "system-ui, sans-serif", padding: "24px", transition: "margin-left 0.3s ease" },
    header: { display: "flex", alignItems: "center", gap: "16px", background: colors.surface, padding: "20px 24px", borderRadius: "var(--radius-surface)", marginBottom: "24px", border: `1px solid ${colors.border}` },
    title: { fontSize: "18px", fontWeight: "600", color: colors.dark, margin: 0 },
    subtitle: { fontSize: "13px", color: colors.muted, margin: 0 },
    success: { background: colors.successBg, color: "#276749", padding: "10px 14px", borderRadius: "var(--radius-control)", marginBottom: "16px" },
    error: { color: colors.error, fontSize: "13px", margin: "0 0 12px" },
    homeGrid: { display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(260px, 1fr))", gap: "16px" },
    homeCard: { background: colors.surface, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-surface)", padding: "18px", display: "flex", flexDirection: "column", gap: "12px" },
    cardTitle: { fontSize: "16px", fontWeight: 600, color: colors.dark, margin: 0 },
    help: { fontSize: "13px", color: colors.muted, margin: 0 },
    meta: { fontSize: "12px", color: colors.muted },
    primary: { height: "38px", background: colors.btnPrimary, color: "white", border: "none", borderRadius: "var(--radius-control)", padding: "0 14px", fontSize: "13px", fontWeight: 600, cursor: "pointer", alignSelf: "flex-start", display: "inline-flex", alignItems: "center", textDecoration: "none" },
    secondary: { height: "38px", background: colors.surface, color: colors.dark, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-control)", padding: "0 12px", fontSize: "13px", fontWeight: 600, cursor: "pointer" },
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
    person: { fontSize: "18px", fontWeight: 600, color: colors.dark, margin: "0 0 16px" },
    shortcutGrid: { display: "grid", gridTemplateColumns: "repeat(auto-fit, minmax(180px, 1fr))", gap: "12px" },
    shortcut: { background: colors.surface, border: `1px solid ${colors.border}`, borderRadius: "var(--radius-surface)", padding: "18px", textAlign: "left", cursor: "pointer", display: "flex", flexDirection: "column", gap: "8px", textDecoration: "none" },
    recentList: { listStyle: "none", margin: 0, padding: 0, display: "flex", flexDirection: "column", gap: "10px" },
    recentItem: { display: "flex", flexDirection: "column", gap: "2px" },
    recentName: { fontSize: "13px", fontWeight: 600, color: colors.btnPrimary, textDecoration: "none" },
    section: { marginBottom: "20px" },
    sectionHead: { display: "flex", justifyContent: "space-between", gap: "12px", alignItems: "flex-start", marginBottom: "12px" },
    badge: { fontSize: "12px", fontWeight: 600, color: colors.muted, background: "#edf2f7", borderRadius: "999px", padding: "6px 10px" },
};
