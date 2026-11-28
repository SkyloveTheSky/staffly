import { Head, router, useForm, usePage } from "@inertiajs/react";
import BrandMark from "@/Components/BrandMark";
import HeaderTools from "@/Components/HeaderTools";
import Sidebar from "../../../Components/Admin/Sidebar";
import { colors } from "@/config/colors";
import { useSidebar } from "@/hooks/useSidebar";
import { useT } from "@/i18n";

const DEFAULT_THEME = {
    primary: "#261FB3",
    secondary: "#161179",
    tertiary: "#0C0950",
    background: "#FFFFFF",
};

export default function Account({ admin }) {
    const t = useT();
    const { isOpen, setIsOpen, offset } = useSidebar();
    const { flash, theme } = usePage().props;
    const passwordForm = useForm({
        current_password: "",
        password: "",
        password_confirmation: "",
    });
    const themeForm = useForm({
        primary: theme?.primary || DEFAULT_THEME.primary,
        secondary: theme?.secondary || DEFAULT_THEME.secondary,
        tertiary: theme?.tertiary || DEFAULT_THEME.tertiary,
        background: theme?.background || DEFAULT_THEME.background,
    });

    const submitPassword = (e) => {
        e.preventDefault();
        passwordForm.patch(route("admin.settings.password"), {
            preserveScroll: true,
            onSuccess: () => passwordForm.reset(),
        });
    };

    const submitTheme = (e) => {
        e.preventDefault();
        themeForm.patch(route("admin.settings.theme"), {
            preserveScroll: true,
        });
    };

    const resetTheme = () => {
        themeForm.setData(DEFAULT_THEME);
        router.patch(route("admin.settings.theme"), DEFAULT_THEME, {
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title={t("admin.settings.title")} />
            <Sidebar admin={admin} currentPage="admin.settings.edit" isOpen={isOpen} setIsOpen={setIsOpen} />
            <div className="app-page" style={{ ...styles.page, marginLeft: offset }}>
                <div className="app-header" style={styles.header}>
                    <BrandMark />
                    <div>
                        <h1 style={styles.title}>{t("admin.settings.title")}</h1>
                        <p style={styles.subtitle}>{t("admin.settings.subtitle")}</p>
                    </div>
                    <HeaderTools />
                </div>

                {flash?.success && <p style={styles.success}>{flash.success}</p>}

                <div style={styles.card}>
                    <h2 style={styles.sectionTitle}>{t("admin.settings.account")}</h2>
                    <p style={styles.meta}>
                        {admin.email_admin}
                        {admin.number_phone_admin ? ` · ${admin.number_phone_admin}` : ""}
                    </p>
                    <form onSubmit={submitPassword}>
                        <div style={styles.formGroup}>
                            <label style={styles.label}>{t("profile.currentPassword")}</label>
                            <input
                                type="password"
                                value={passwordForm.data.current_password}
                                onChange={(e) => passwordForm.setData("current_password", e.target.value)}
                                style={styles.input}
                            />
                            {passwordForm.errors.current_password && (
                                <p style={styles.error}>{passwordForm.errors.current_password}</p>
                            )}
                        </div>
                        <div style={styles.formGroup}>
                            <label style={styles.label}>{t("profile.newPassword")}</label>
                            <input
                                type="password"
                                value={passwordForm.data.password}
                                onChange={(e) => passwordForm.setData("password", e.target.value)}
                                style={styles.input}
                            />
                            {passwordForm.errors.password && <p style={styles.error}>{passwordForm.errors.password}</p>}
                        </div>
                        <div style={styles.formGroup}>
                            <label style={styles.label}>{t("profile.confirmPassword")}</label>
                            <input
                                type="password"
                                value={passwordForm.data.password_confirmation}
                                onChange={(e) => passwordForm.setData("password_confirmation", e.target.value)}
                                style={styles.input}
                            />
                        </div>
                        <button type="submit" disabled={passwordForm.processing} style={styles.button}>
                            {passwordForm.processing ? t("common.saving") : t("admin.settings.updatePassword")}
                        </button>
                    </form>
                </div>

                <div style={styles.card}>
                    <h2 style={styles.sectionTitle}>{t("admin.settings.appearance")}</h2>
                    <p style={styles.meta}>{t("admin.settings.appearanceHelp")}</p>
                    <form onSubmit={submitTheme}>
                        <ColorField
                            label={t("admin.settings.primary")}
                            hint={t("admin.settings.primaryHint")}
                            value={themeForm.data.primary}
                            onChange={(v) => themeForm.setData("primary", v)}
                            error={themeForm.errors.primary}
                        />
                        <ColorField
                            label={t("admin.settings.secondary")}
                            hint={t("admin.settings.secondaryHint")}
                            value={themeForm.data.secondary}
                            onChange={(v) => themeForm.setData("secondary", v)}
                            error={themeForm.errors.secondary}
                        />
                        <ColorField
                            label={t("admin.settings.tertiary")}
                            hint={t("admin.settings.tertiaryHint")}
                            value={themeForm.data.tertiary}
                            onChange={(v) => themeForm.setData("tertiary", v)}
                            error={themeForm.errors.tertiary}
                        />
                        <ColorField
                            label={t("admin.settings.background")}
                            hint={t("admin.settings.backgroundHint")}
                            value={themeForm.data.background}
                            onChange={(v) => themeForm.setData("background", v)}
                            error={themeForm.errors.background}
                        />
                        <div style={styles.previewRow}>
                            <span style={{ ...styles.swatch, background: themeForm.data.primary }} />
                            <span style={{ ...styles.swatch, background: themeForm.data.secondary }} />
                            <span style={{ ...styles.swatch, background: themeForm.data.tertiary }} />
                            <span style={{ ...styles.swatch, background: themeForm.data.background, border: "1px solid #edf0f4" }} />
                        </div>
                        <div style={styles.actions}>
                            <button type="submit" disabled={themeForm.processing} style={styles.button}>
                                {themeForm.processing ? t("common.saving") : t("admin.settings.saveAppearance")}
                            </button>
                            <button type="button" onClick={resetTheme} style={styles.secondaryButton}>
                                {t("admin.settings.reset")}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

function ColorField({ label, hint, value, onChange, error }) {
    return (
        <div style={styles.formGroup}>
            <label style={styles.label}>{label}</label>
            {hint && <p style={styles.hint}>{hint}</p>}
            <div style={styles.colorRow}>
                <input type="color" value={value} onChange={(e) => onChange(e.target.value.toUpperCase())} style={styles.colorInput} />
                <input
                    type="text"
                    value={value}
                    onChange={(e) => onChange(e.target.value)}
                    style={styles.input}
                />
            </div>
            {error && <p style={styles.error}>{error}</p>}
        </div>
    );
}

const styles = {
    page: { minHeight: "100vh", background: colors.background, fontFamily: "system-ui, sans-serif", padding: "24px", transition: "margin-left 0.3s ease" },
    header: { display: "flex", alignItems: "center", gap: "16px", background: "white", padding: "20px 24px", borderRadius: "var(--radius-surface)", marginBottom: "24px", border: "1px solid #edf0f4" },
    logo: { width: "44px", height: "44px", background: colors.primary, borderRadius: "var(--radius-control)", display: "flex", alignItems: "center", justifyContent: "center", color: "white", fontWeight: "700", fontSize: "16px", flexShrink: 0 },
    title: { fontSize: "18px", fontWeight: "600", color: "#1a202c", margin: 0 },
    subtitle: { fontSize: "13px", color: "#718096", margin: 0 },
    card: { background: "white", borderRadius: "var(--radius-surface)", padding: "24px", border: "1px solid #edf0f4", maxWidth: "720px", marginBottom: "24px" },
    sectionTitle: { fontSize: "16px", fontWeight: 600, color: "#1a202c", margin: "0 0 12px" },
    meta: { fontSize: "13px", color: "#718096", margin: "0 0 16px" },
    hint: { fontSize: "12px", color: "#718096", margin: "0 0 8px" },
    success: { background: "#c6f6d5", color: "#276749", padding: "10px 14px", borderRadius: "var(--radius-control)", marginBottom: "16px", maxWidth: "720px" },
    formGroup: { marginBottom: "16px" },
    label: { display: "block", fontSize: "13px", fontWeight: "600", color: "#1a202c", marginBottom: "4px" },
    input: { flex: 1, width: "100%", padding: "10px 12px", fontSize: "14px", border: "1px solid #edf0f4", borderRadius: "var(--radius-control)", boxSizing: "border-box", fontFamily: "system-ui, sans-serif" },
    colorRow: { display: "flex", gap: "10px", alignItems: "center" },
    colorInput: { width: "48px", height: "40px", padding: 0, border: "1px solid #edf0f4", borderRadius: "var(--radius-control)", background: "white", cursor: "pointer" },
    error: { fontSize: "12px", color: "#dc3545", margin: "4px 0 0" },
    previewRow: { display: "flex", gap: "8px", marginBottom: "16px" },
    swatch: { width: "36px", height: "36px", borderRadius: "var(--radius-control)" },
    actions: { display: "flex", gap: "10px", flexWrap: "wrap" },
    button: { padding: "10px 16px", background: "#0d6efd", color: "white", border: "none", borderRadius: "var(--radius-control)", fontSize: "13px", fontWeight: "600", cursor: "pointer" },
    secondaryButton: { padding: "10px 16px", background: "white", color: "#4a5568", border: "1px solid #edf0f4", borderRadius: "var(--radius-control)", fontSize: "13px", fontWeight: "600", cursor: "pointer" },
};
