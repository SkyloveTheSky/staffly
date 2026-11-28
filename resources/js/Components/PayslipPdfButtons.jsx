import { useT } from "@/i18n";

export function openPayslipPdf(routeName, payrollId, locale) {
    window.open(route(routeName, { id: payrollId, locale }), "_blank");
}

export default function PayslipPdfButtons({ routeName, payrollId, buttonStyle }) {
    const t = useT();

    return (
        <span style={styles.group}>
            <button
                type="button"
                style={buttonStyle}
                onClick={() => openPayslipPdf(routeName, payrollId, "fr")}
            >
                {t("payrolls.pdfFr")}
            </button>
            <button
                type="button"
                style={buttonStyle}
                onClick={() => openPayslipPdf(routeName, payrollId, "en")}
            >
                {t("payrolls.pdfEn")}
            </button>
        </span>
    );
}

const styles = {
    group: { display: "inline-flex", gap: "4px", flexWrap: "wrap" },
};
