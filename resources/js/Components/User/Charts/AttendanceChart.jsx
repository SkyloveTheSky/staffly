import { usePage } from "@inertiajs/react";
import {
    Area,
    AreaChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from "recharts";
import { colors } from "@/config/colors";
import { useDateLocale, useT } from "@/i18n";

export default function AttendanceChart({ data = [] }) {
    const t = useT();
    const dateLocale = useDateLocale();
    const fill = usePage().props.theme?.primary || "#261FB3";
    const shortDate = new Intl.DateTimeFormat(dateLocale, {
        day: "numeric",
        month: "short",
        timeZone: "UTC",
    });
    const longDate = new Intl.DateTimeFormat(dateLocale, {
        day: "numeric",
        month: "long",
        year: "numeric",
        timeZone: "UTC",
    });
    const formattedData = data.map((item) => {
        const start = new Date(`${item.week_start}T12:00:00Z`);
        const end = new Date(`${item.week_end}T12:00:00Z`);

        return {
            ...item,
            label: shortDate.format(start),
            weekLabel: `${longDate.format(start)} – ${longDate.format(end)}`,
        };
    });
    const hasData = formattedData.some((item) => item.days_with_punch > 0);

    return (
        <section style={styles.container}>
            <h2 style={styles.title}>{t("dashboard.chartAttendanceTitle")}</h2>
            <p style={styles.subtitle}>{t("dashboard.chartAttendanceHelp")}</p>

            {hasData ? (
                <div style={styles.chart}>
                    <ResponsiveContainer>
                        <AreaChart data={formattedData} margin={{ top: 8, right: 8, bottom: 0, left: 0 }}>
                            <defs>
                                <linearGradient id="employeeAttendanceGradient" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stopColor={fill} stopOpacity={0.3} />
                                    <stop offset="100%" stopColor={fill} stopOpacity={0.02} />
                                </linearGradient>
                            </defs>
                            <CartesianGrid strokeDasharray="3 3" stroke={colors.border} vertical={false} />
                            <XAxis dataKey="label" tick={{ fontSize: 11, fill: colors.muted }} />
                            <YAxis
                                domain={[0, 7]}
                                allowDecimals={false}
                                tick={{ fontSize: 11, fill: colors.muted }}
                            />
                            <Tooltip
                                formatter={(value) => [
                                    t("common.day", { count: value }),
                                    t("dashboard.chartAttendanceDays"),
                                ]}
                                labelFormatter={(_, payload) => payload?.[0]?.payload?.weekLabel || ""}
                            />
                            <Area
                                type="monotone"
                                dataKey="days_with_punch"
                                name={t("dashboard.chartAttendanceDays")}
                                stroke={fill}
                                strokeWidth={2}
                                fill="url(#employeeAttendanceGradient)"
                                dot={false}
                                activeDot={{ r: 4 }}
                            />
                        </AreaChart>
                    </ResponsiveContainer>
                </div>
            ) : (
                <p style={styles.empty}>{t("dashboard.chartAttendanceEmpty")}</p>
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
