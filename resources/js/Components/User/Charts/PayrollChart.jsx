import { usePage } from "@inertiajs/react";
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from "recharts";
import { colors } from "@/config/colors";
import { useDateLocale, useT } from "@/i18n";

export default function PayrollChart({ data = [] }) {
    const t = useT();
    const dateLocale = useDateLocale();
    const fill = usePage().props.theme?.primary || "#261FB3";
    const shortMonth = new Intl.DateTimeFormat(dateLocale, {
        month: "short",
        timeZone: "UTC",
    });
    const fullMonth = new Intl.DateTimeFormat(dateLocale, {
        month: "long",
        year: "numeric",
        timeZone: "UTC",
    });
    const formattedData = data.map((item) => {
        const date = new Date(`${item.period}-01T12:00:00Z`);

        return {
            ...item,
            label: shortMonth.format(date),
            monthLabel: fullMonth.format(date),
        };
    });
    const hasData = formattedData.some((item) => item.net_to_pay !== null && item.net_to_pay !== undefined);
    const formatAr = (value) =>
        `${Number(value || 0).toLocaleString(dateLocale, { maximumFractionDigits: 0 })} Ar`;

    return (
        <section style={styles.container}>
            <h2 style={styles.title}>{t("dashboard.chartPayrollHistoryTitle")}</h2>
            <p style={styles.subtitle}>{t("dashboard.chartPayrollHistoryHelp")}</p>

            {hasData ? (
                <>
                    <div style={styles.legend}>
                        <span style={styles.legendItem}>
                            <span style={{ ...styles.legendDot, background: fill }} />
                            {t("dashboard.paid")}
                        </span>
                        <span style={styles.legendItem}>
                            <span style={{ ...styles.legendDot, background: "#B7791F" }} />
                            {t("dashboard.unpaid")}
                        </span>
                    </div>
                    <div style={styles.chart}>
                        <ResponsiveContainer>
                            <BarChart data={formattedData} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
                                <CartesianGrid strokeDasharray="3 3" stroke={colors.border} vertical={false} />
                                <XAxis dataKey="label" tick={{ fontSize: 11, fill: colors.muted }} />
                                <YAxis
                                    tick={{ fontSize: 11, fill: colors.muted }}
                                    tickFormatter={(value) =>
                                        Number(value).toLocaleString(dateLocale, {
                                            notation: "compact",
                                            maximumFractionDigits: 1,
                                        })
                                    }
                                />
                                <Tooltip
                                    formatter={(value, _name, item) => [
                                        formatAr(value),
                                        item?.payload?.payment_status === "paid"
                                            ? t("dashboard.paid")
                                            : t("dashboard.unpaid"),
                                    ]}
                                    labelFormatter={(_, payload) => payload?.[0]?.payload?.monthLabel || ""}
                                />
                                <Bar dataKey="net_to_pay" name={t("payrolls.net")} radius={[4, 4, 0, 0]}>
                                    {formattedData.map((item) => (
                                        <Cell
                                            key={item.period}
                                            fill={item.payment_status === "paid" ? fill : "#B7791F"}
                                        />
                                    ))}
                                </Bar>
                            </BarChart>
                        </ResponsiveContainer>
                    </div>
                </>
            ) : (
                <p style={styles.empty}>{t("dashboard.chartPayrollHistoryEmpty")}</p>
            )}
        </section>
    );
}

const styles = {
    container: {
        minWidth: 0,
        background: colors.surface,
        border: `1px solid ${colors.border}`,
        borderRadius: "var(--radius-surface)",
        padding: "20px",
    },
    title: {
        margin: "0 0 4px",
        fontSize: "15px",
        fontWeight: 600,
        color: colors.dark,
    },
    subtitle: {
        margin: "0 0 12px",
        fontSize: "12px",
        lineHeight: 1.5,
        color: colors.muted,
    },
    legend: {
        display: "flex",
        flexWrap: "wrap",
        gap: "12px",
        marginBottom: "4px",
    },
    legendItem: {
        display: "inline-flex",
        alignItems: "center",
        gap: "6px",
        color: colors.muted,
        fontSize: "12px",
    },
    legendDot: {
        width: "8px",
        height: "8px",
        borderRadius: "50%",
    },
    chart: {
        width: "100%",
        height: 260,
    },
    empty: {
        display: "grid",
        minHeight: 180,
        placeItems: "center",
        margin: 0,
        color: colors.muted,
        fontSize: "13px",
        textAlign: "center",
    },
};
