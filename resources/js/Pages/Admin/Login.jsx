import { useForm, Head, Link } from "@inertiajs/react";
import { colors } from "@/config/colors";
import BrandMark from "@/Components/BrandMark";
import SplitAuthLayout from "@/Layouts/SplitAuthLayout";
import { useT } from "@/i18n";

export default function Login() {
    const t = useT();
    const { data, setData, post, processing, errors } = useForm({
        email_admin: "",
        password_admin: "",
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route("admin.login.post"));
    };

    return (
        <SplitAuthLayout imageSrc="/assets/Img/rain-kissed-foliage-close-up-nature-s-embrace.webp">
            <Head title={t("auth.adminTitle")} />
            <BrandMark size={80} layout="banner" />

            <div style={styles.card}>
                <div style={styles.header}>
                    <h1 style={styles.title}>{t("auth.adminHeading")}</h1>
                    <p style={styles.subtitle}>
                        {t("auth.adminSubtitle")}
                    </p>
                </div>

                <form onSubmit={handleSubmit} style={styles.form}>
                    <div style={styles.field}>
                        <label style={styles.label}>{t("auth.email")}</label>
                        <input
                            type="email"
                            value={data.email_admin}
                            onChange={(e) =>
                                setData("email_admin", e.target.value)
                            }
                            placeholder="admin@entreprise.mg"
                            style={{
                                ...styles.input,
                                ...(errors.email_admin
                                    ? styles.inputError
                                    : {}),
                            }}
                        />
                        {errors.email_admin && (
                            <span style={styles.error}>
                                {errors.email_admin}
                            </span>
                        )}
                    </div>

                    <div style={styles.field}>
                        <label style={styles.label}>{t("auth.password")}</label>
                        <input
                            type="password"
                            value={data.password_admin}
                            onChange={(e) =>
                                setData("password_admin", e.target.value)
                            }
                            placeholder="••••••••"
                            style={{
                                ...styles.input,
                                ...(errors.password_admin
                                    ? styles.inputError
                                    : {}),
                            }}
                        />
                        {errors.password_admin && (
                            <span style={styles.error}>
                                {errors.password_admin}
                            </span>
                        )}
                    </div>

                    <button
                        type="submit"
                        disabled={processing}
                        style={{
                            ...styles.button,
                            ...(processing ? styles.buttonDisabled : {}),
                        }}
                    >
                        {processing ? t("auth.connecting") : t("auth.submit")}
                    </button>
                </form>
                <Link href="/" style={styles.homeLink}>
                    {t("auth.backHome")}
                </Link>
            </div>
        </SplitAuthLayout>
    );
}

const styles = {
    card: {
        background: colors.surface,
        borderRadius: "var(--radius-control)",
        padding: "32px",
        width: "100%",
        marginTop: "32px",
        boxShadow: "0 4px 6px -1px rgb(0 0 0 / 0.08)",
    },
    header: {
        textAlign: "center",
        marginBottom: "24px",
    },
    title: {
        fontSize: "20px",
        fontWeight: "600",
        color: colors.dark,
        margin: "0 0 8px",
    },
    subtitle: {
        fontSize: "14px",
        color: colors.muted,
        margin: 0,
    },
    form: {
        display: "flex",
        flexDirection: "column",
        gap: "20px",
    },
    field: {
        display: "flex",
        flexDirection: "column",
        gap: "6px",
    },
    label: {
        fontSize: "13px",
        fontWeight: "500",
        color: colors.dark,
    },
    input: {
        padding: "10px 14px",
        borderRadius: "var(--radius-control)",
        border: "1px solid #edf0f4",
        fontSize: "14px",
        color: "#1a202c",
        outline: "none",
    },
    inputError: {
        borderColor: "#e53e3e",
    },
    error: {
        fontSize: "12px",
        color: "#e53e3e",
    },
    button: {
        padding: "12px",
        background: colors.btnPrimary,
        color: "white",
        border: "none",
        borderRadius: "var(--radius-control)",
        fontSize: "15px",
        fontWeight: "500",
        cursor: "pointer",
        marginTop: "4px",
    },
    buttonDisabled: {
        background: colors.btnSecondary,
        cursor: "not-allowed",
    },
    homeLink: {
        display: "block",
        marginTop: "20px",
        color: colors.muted,
        fontSize: "14px",
        textAlign: "center",
        textDecoration: "underline",
    },
};
