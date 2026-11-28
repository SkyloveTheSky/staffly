import { Head, router } from "@inertiajs/react";
import Sidebar from "../../../Components/Admin/Sidebar";
import BrandMark from "@/Components/BrandMark";
import HeaderTools from "@/Components/HeaderTools";
import { useState } from "react";
import { useSidebar } from "@/hooks/useSidebar";
import { useT } from "@/i18n";

export default function EditEmployee({ admin, employee, isOpen: initialOpen = true }) {
    const t = useT();
    const { isOpen, setIsOpen, offset } = useSidebar();
    const [formData, setFormData] = useState({
        first_name: employee.first_name || "",
        last_name: employee.last_name || "",
        phone: employee.phone || "",
        email: employee.email || "",
        position: employee.position || "",
        hire_date: employee.hire_date || "",
        salary_base: employee.salary_base || 0,
        password: "",
        password_confirmation: "",
    });
    const [errors, setErrors] = useState({});
    const [loading, setLoading] = useState(false);
    const [photo, setPhoto] = useState(null);
    const [photoPreview, setPhotoPreview] = useState(
        employee.photo_path ? `/storage/${employee.photo_path}` : null
    );

    const handleChange = (e) => {
        const { name, value } = e.target;
        setFormData((prev) => ({ ...prev, [name]: value }));
        if (errors[name]) setErrors((prev) => ({ ...prev, [name]: "" }));
    };

    const handlePhotoChange = (e) => {
        const file = e.target.files?.[0] || null;
        setPhoto(file);
        setPhotoPreview(file ? URL.createObjectURL(file) : (employee.photo_path ? `/storage/${employee.photo_path}` : null));
        if (errors.photo) setErrors((prev) => ({ ...prev, photo: "" }));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        setLoading(true);
        const payload = new FormData();
        Object.entries(formData).forEach(([key, value]) => payload.append(key, value ?? ""));
        payload.append("_method", "PATCH");
        if (photo) payload.append("photo", photo);
        router.post(route("admin.employees.update", employee.id), payload, {
            onError: (validationErrors) => {
                setErrors(validationErrors);
                setLoading(false);
            },
            onSuccess: () => setLoading(false),
        });
    };

    return (
        <>
            <Head title={t("admin.employees.editTitle")} />
            <Sidebar admin={admin} currentPage="admin.employees" isOpen={isOpen} setIsOpen={setIsOpen} />
            <div className="app-page" style={{ ...styles.page, marginLeft: offset }}>
                <div className="app-header" style={styles.header}>
                    <BrandMark />
                    <div>
                        <h1 style={styles.title}>{t("admin.employees.editTitle")}</h1>
                        <p style={styles.subtitle}>{t("admin.employees.editSubtitle")}</p>
                    </div>
                    <HeaderTools />
                </div>

                <div style={styles.formContainer}>
                    <form onSubmit={handleSubmit}>
                        <div style={styles.formGroup}>
                            <label style={styles.label}>{t("common.photo")}</label>
                            {photoPreview && <img src={photoPreview} alt={t("admin.employees.photoAlt")} style={styles.photoPreview} />}
                            <input type="file" accept="image/jpeg,image/png" onChange={handlePhotoChange} />
                            {errors.photo && <p style={styles.error}>{errors.photo}</p>}
                        </div>
                        <Field label={t("common.firstName")} name="first_name" value={formData.first_name} onChange={handleChange} error={errors.first_name} />
                        <Field label={t("common.lastName")} name="last_name" value={formData.last_name} onChange={handleChange} error={errors.last_name} />
                        <Field label={t("admin.employees.phone")} name="phone" value={formData.phone} onChange={handleChange} error={errors.phone} />
                        <Field label={t("admin.employees.emailOptional")} name="email" type="email" value={formData.email} onChange={handleChange} error={errors.email} />
                        <Field label={t("common.position")} name="position" value={formData.position} onChange={handleChange} error={errors.position} />

                        <div style={styles.formGroup}>
                            <label style={styles.label}>{t("common.hireDate")}</label>
                            <input
                                type="date"
                                name="hire_date"
                                value={formData.hire_date}
                                onChange={handleChange}
                                style={{ ...styles.input, borderColor: errors.hire_date ? "#e53e3e" : "#edf0f4" }}
                            />
                            {errors.hire_date && <p style={styles.error}>{errors.hire_date}</p>}
                        </div>

                        <div style={styles.formGroup}>
                            <label style={styles.label}>{t("admin.employees.salary")}</label>
                            <input
                                type="number"
                                min="0"
                                step="1"
                                name="salary_base"
                                value={formData.salary_base}
                                onChange={handleChange}
                                style={{ ...styles.input, borderColor: errors.salary_base ? "#e53e3e" : "#edf0f4" }}
                            />
                            {errors.salary_base && <p style={styles.error}>{errors.salary_base}</p>}
                        </div>

                        <p style={styles.sectionHint}>{t("admin.employees.passwordHint")}</p>
                        <Field label={t("admin.employees.newPassword")} name="password" type="password" value={formData.password} onChange={handleChange} error={errors.password} />
                        <Field label={t("admin.employees.confirmPassword")} name="password_confirmation" type="password" value={formData.password_confirmation} onChange={handleChange} error={errors.password_confirmation} />

                        <div style={styles.formActions}>
                            <button type="button" onClick={() => router.visit(route("admin.employees"))} style={styles.cancelButton} disabled={loading}>
                                {t("common.cancel")}
                            </button>
                            <button type="submit" style={styles.submitButton} disabled={loading}>
                                {loading ? t("common.updating") : t("common.save")}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </>
    );
}

function Field({ label, name, value, onChange, error, type = "text" }) {
    return (
        <div style={styles.formGroup}>
            <label style={styles.label}>{label}</label>
            <input
                type={type}
                name={name}
                value={value}
                onChange={onChange}
                style={{ ...styles.input, borderColor: error ? "#e53e3e" : "#edf0f4" }}
            />
            {error && <p style={styles.error}>{error}</p>}
        </div>
    );
}

const styles = {
    page: { minHeight: "100vh", background: "var(--color-background)", fontFamily: "system-ui, sans-serif", padding: "24px", transition: "margin-left 0.3s ease" },
    header: { display: "flex", alignItems: "center", gap: "16px", background: "white", padding: "20px 24px", borderRadius: "var(--radius-surface)", marginBottom: "24px", border: "1px solid #edf0f4" },
    logo: { width: "44px", height: "44px", background: "var(--color-primary)", borderRadius: "var(--radius-control)", display: "flex", alignItems: "center", justifyContent: "center", color: "white", fontWeight: "700", fontSize: "16px", flexShrink: 0 },
    title: { fontSize: "18px", fontWeight: "600", color: "#1a202c", margin: 0 },
    subtitle: { fontSize: "13px", color: "#718096", margin: 0 },
    formContainer: { background: "white", borderRadius: "var(--radius-surface)", border: "1px solid #edf0f4", padding: "24px", maxWidth: "520px", width: "100%", boxSizing: "border-box" },
    formGroup: { marginBottom: "18px" },
    label: { display: "block", fontSize: "13px", fontWeight: "600", color: "#1a202c", marginBottom: "8px" },
    input: { width: "100%", height: "38px", padding: "0 12px", fontSize: "14px", border: "1px solid #edf0f4", borderRadius: "var(--radius-control)", boxSizing: "border-box", fontFamily: "system-ui, sans-serif" },
    error: { fontSize: "12px", color: "#e53e3e", margin: "4px 0 0" },
    photoPreview: { width: "88px", height: "88px", objectFit: "cover", borderRadius: "var(--radius-control)", display: "block", marginBottom: "8px", border: "1px solid #edf0f4" },
    sectionHint: { fontSize: "13px", fontWeight: "600", color: "#1a202c", margin: "8px 0 14px", paddingTop: "8px", borderTop: "1px solid #edf0f4" },
    formActions: { display: "flex", gap: "12px", marginTop: "18px", alignItems: "center" },
    cancelButton: { flex: 1, height: "38px", padding: "0 16px", background: "white", color: "#718096", border: "1px solid #edf0f4", borderRadius: "var(--radius-control)", fontSize: "13px", fontWeight: "600", cursor: "pointer", boxSizing: "border-box" },
    submitButton: { flex: 1, height: "38px", padding: "0 16px", background: "var(--color-primary)", color: "white", border: "none", borderRadius: "var(--radius-control)", fontSize: "13px", fontWeight: "600", cursor: "pointer", boxSizing: "border-box" },
};

