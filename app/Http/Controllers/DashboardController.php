<?php

namespace App\Http\Controllers;

use App\Models\AttendancePunch;
use App\Models\CompanySetting;
use App\Models\Payroll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $latestPayroll = null;
        $unpaidCount   = 0;

        if (Schema::hasTable('payrolls')) {
            $query = Payroll::query()->where('user_id', $user->id);

            $latestPayroll = (clone $query)
                ->orderByDesc('period_year')
                ->orderByDesc('period_month')
                ->orderByDesc('id')
                ->first();

            $unpaidCount = (clone $query)->where('payment_status', 'unpaid')->count();
        }

        $now = CompanySetting::attendanceNow();

        return Inertia::render('Dashboard', [
            'latestPayroll' => $latestPayroll,
            'unpaidCount'   => $unpaidCount,
            'attendanceChartData' => $this->attendanceChartData($user, $now),
            'payrollChartData' => $this->payrollChartData($user, $now),
        ]);
    }

    /**
     * @return list<array{week_start: string, week_end: string, days_with_punch: int}>
     */
    private function attendanceChartData(User $user, Carbon $now): array
    {
        $firstWeek = $now->copy()->startOfWeek(Carbon::MONDAY)->subWeeks(7);
        $lastDay = $firstWeek->copy()->addWeeks(8)->subDay();
        $daysWithPunches = collect();

        if (Schema::hasTable('attendance_punches')) {
            $daysWithPunches = AttendancePunch::query()
                ->where('user_id', $user->id)
                ->whereBetween('date', [$firstWeek->toDateString(), $lastDay->toDateString()])
                ->distinct()
                ->pluck('date')
                ->map(fn ($date) => Carbon::parse($date)->toDateString())
                ->flip();
        }

        $data = [];
        for ($week = 0; $week < 8; $week++) {
            $weekStart = $firstWeek->copy()->addWeeks($week);
            $daysWithPunch = 0;

            for ($day = 0; $day < 7; $day++) {
                if ($daysWithPunches->has($weekStart->copy()->addDays($day)->toDateString())) {
                    $daysWithPunch++;
                }
            }

            $data[] = [
                'week_start' => $weekStart->toDateString(),
                'week_end' => $weekStart->copy()->addDays(6)->toDateString(),
                'days_with_punch' => $daysWithPunch,
            ];
        }

        return $data;
    }

    /**
     * @return list<array{period: string, net_to_pay: float|null, payment_status: string|null}>
     */
    private function payrollChartData(User $user, Carbon $now): array
    {
        $firstPeriod = $now->copy()->startOfMonth()->subMonths(5);
        $lastPeriod = $now->copy()->startOfMonth();
        $payrolls = collect();

        if (Schema::hasTable('payrolls')) {
            $payrolls = Payroll::query()
                ->where('user_id', $user->id)
                ->whereBetween('period_year', [$firstPeriod->year, $lastPeriod->year])
                ->get(['period_month', 'period_year', 'net_to_pay', 'payment_status'])
                ->keyBy(fn (Payroll $payroll) => sprintf('%04d-%02d', $payroll->period_year, $payroll->period_month));
        }

        $data = [];
        for ($month = 0; $month < 6; $month++) {
            $period = $firstPeriod->copy()->addMonths($month);
            $payroll = $payrolls->get($period->format('Y-m'));

            $data[] = [
                'period' => $period->format('Y-m'),
                'net_to_pay' => $payroll ? (float) $payroll->net_to_pay : null,
                'payment_status' => $payroll?->payment_status,
            ];
        }

        return $data;
    }
}
