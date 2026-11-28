<?php

namespace App\Services\Payroll;

use App\Models\Payroll;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class AnomalyDetector
{
    public function analyzeDraft(
        ?User $employee,
        array $periods,
        float $primeAmount = 0,
        float $overtimeHours = 0,
        float $assuranceRate = 1,
        ?int $ignorePayrollId = null,
        array $overtimeByType = [],
    ): array {
        $anomalies = [];

        if (! $employee) {
            return [[
                'code'     => 'missing_employee',
                'severity' => 'error',
                'message'  => 'Aucun employé sélectionné.',
            ]];
        }

        $periodForAmounts = collect($periods)->first(
            fn ($period) => is_string($period) && preg_match('/^\d{4}-\d{2}$/', $period)
        );

        if (is_string($periodForAmounts)) {
            [$year, $month] = explode('-', $periodForAmounts);
            $amounts = PayrollCalculator::computeForPeriod(
                $employee,
                (int) $year,
                (int) $month,
                $primeAmount,
                $assuranceRate,
            );
        } else {
            $amounts = PayrollCalculator::compute($employee, $primeAmount, 0, $assuranceRate);
        }

        $base = $amounts['base_salary'];

        if ($base <= 0) {
            $anomalies[] = [
                'code'     => 'zero_salary',
                'severity' => 'warning',
                'message'  => 'Le salaire de base de '.$employee->first_name.' '.$employee->last_name.' est à 0 Ar.',
            ];
        }

        $primeRatio = $base > 0 ? $primeAmount / $base : 0;
        if ($primeAmount > 0 && $primeRatio >= (float) config('payroll.prime_high_ratio', 1)) {
            $anomalies[] = [
                'code'     => 'prime_high',
                'severity' => 'warning',
                'message'  => 'Prime de '.$this->formatAr($primeAmount).' supérieure ou égale au salaire de base ('.$this->formatAr($base).').',
            ];
        } elseif ($primeAmount > 0 && $primeRatio >= (float) config('payroll.prime_warning_ratio', 0.5)) {
            $anomalies[] = [
                'code'     => 'prime_elevated',
                'severity' => 'warning',
                'message'  => 'Prime élevée : '.$this->formatAr($primeAmount).' soit '.round($primeRatio * 100).' % du salaire de base.',
            ];
        }

        $rateMin = (float) config('payroll.rate_min', 0.5);
        $rateMax = (float) config('payroll.rate_max', 5);
        if ($assuranceRate < $rateMin || $assuranceRate > $rateMax) {
            $anomalies[] = [
                'code'     => 'assurance_rate',
                'severity' => 'warning',
                'message'  => 'Taux assurance inhabituel ('.$assuranceRate.' %). Plage attendue : '.$rateMin.'–'.$rateMax.' %.',
            ];
        }

        $expectedNet = $amounts['gross_salary'] - $amounts['total_retenu'];
        if (abs($amounts['net_to_pay'] - max(0, $expectedNet)) > 0.5) {
            $anomalies[] = [
                'code'     => 'net_inconsistent',
                'severity' => 'error',
                'message'  => 'Le net à payer ne correspond pas au brut moins les retenues.',
            ];
        }

        if ($amounts['gross_salary'] > 0 && $amounts['net_to_pay'] <= 0) {
            $anomalies[] = [
                'code'     => 'net_zero',
                'severity' => 'warning',
                'message'  => 'Le net à payer est à 0 Ar alors que le brut est de '.$this->formatAr($amounts['gross_salary']).'.',
            ];
        }

        $warningRatio = (float) config('payroll.overtime_warning_ratio', 0.5);
        foreach ($periods as $period) {
            if (! is_string($period) || ! preg_match('/^\d{4}-\d{2}$/', $period)) {
                continue;
            }
            [$year, $month] = explode('-', $period);
            $periodAmounts = ($period === $periodForAmounts)
                ? $amounts
                : PayrollCalculator::computeForPeriod($employee, (int) $year, (int) $month, $primeAmount, $assuranceRate);
            $otAmount = (float) ($periodAmounts['overtime_amount'] ?? 0);
            $otHours = (float) ($periodAmounts['overtime_hours'] ?? 0);
            $otRatio = $base > 0 ? $otAmount / $base : 0;
            if ($otAmount > 0 && $otRatio >= $warningRatio) {
                $anomalies[] = [
                    'code' => 'overtime_high',
                    'severity' => 'warning',
                    'message' => 'Heures supplémentaires élevées en '.$this->periodLabel($period).' : '.$this->formatAr($otAmount).' ('.$otHours.' h) soit '.round($otRatio * 100).' % du salaire de base.',
                ];
            }
        }

        if (Schema::hasTable('payrolls')) {
            foreach ($periods as $period) {
                if (! is_string($period) || ! preg_match('/^\d{4}-\d{2}$/', $period)) {
                    continue;
                }
                [$year, $month] = explode('-', $period);
                $exists = Payroll::query()
                    ->where('user_id', $employee->id)
                    ->where('period_year', (int) $year)
                    ->where('period_month', (int) $month)
                    ->when($ignorePayrollId, fn ($query) => $query->where('id', '!=', $ignorePayrollId))
                    ->exists();

                if ($exists) {
                    $anomalies[] = [
                        'code'     => 'duplicate_period',
                        'severity' => 'warning',
                        'message'  => 'Une fiche existe déjà pour '.$employee->first_name.' '.$employee->last_name.' en '.$this->periodLabel($period).'.',
                    ];
                }
            }
        }

        return $anomalies;
    }

    public function overview(?string $period = null): array
    {
        $period = $period ?: now()->format('Y-m');
        [$year, $month] = explode('-', $period);

        $unpaid = [];
        $missing = [];

        if (Schema::hasTable('payrolls')) {
            $unpaid = Payroll::query()
                ->with('user:id,first_name,last_name')
                ->where('period_year', (int) $year)
                ->where('period_month', (int) $month)
                ->where('payment_status', 'unpaid')
                ->get()
                ->map(fn (Payroll $payroll) => [
                    'id'   => $payroll->id,
                    'name' => trim(($payroll->user->first_name ?? '').' '.($payroll->user->last_name ?? '')),
                    'net'  => $payroll->net_to_pay,
                ])
                ->values()
                ->all();
        }

        $lookback = (int) config('payroll.missing_months', 2);
        $months   = [];
        for ($i = 0; $i < $lookback; $i++) {
            $date     = Carbon::now()->startOfMonth()->subMonths($i);
            $months[] = ['year' => $date->year, 'month' => $date->month, 'label' => $date->locale('fr')->translatedFormat('F Y')];
        }

        foreach (User::query()->select('id', 'first_name', 'last_name')->orderBy('first_name')->get() as $user) {
            $hasRecent = false;
            if (Schema::hasTable('payrolls')) {
                foreach ($months as $slot) {
                    $exists = Payroll::query()
                        ->where('user_id', $user->id)
                        ->where('period_year', $slot['year'])
                        ->where('period_month', $slot['month'])
                        ->exists();
                    if ($exists) {
                        $hasRecent = true;
                        break;
                    }
                }
            }

            if (! $hasRecent) {
                $missing[] = [
                    'id'     => $user->id,
                    'name'   => trim($user->first_name.' '.$user->last_name),
                    'months' => collect($months)->pluck('label')->implode(', '),
                ];
            }
        }

        return [
            'period'  => $period,
            'unpaid'  => $unpaid,
            'missing' => $missing,
        ];
    }

    /**
     * @return array{
     *     slips: int,
     *     paid: int,
     *     unpaid: int,
     *     total_net: float,
     *     unpaid_net: float,
     *     ot_hours: float,
     *     ot_amount: float,
     *     leave_days: float,
     *     leave_amount: float,
     *     cnaps_employer: float,
     *     overtime: list<array{name: string, hours: float, amount: float}>,
     *     unpaid_leave: list<array{name: string, days: float, amount: float}>
     * }
     */
    public function periodTotals(string $period): array
    {
        $empty = [
            'slips' => 0,
            'paid' => 0,
            'unpaid' => 0,
            'total_net' => 0.0,
            'unpaid_net' => 0.0,
            'ot_hours' => 0.0,
            'ot_amount' => 0.0,
            'leave_days' => 0.0,
            'leave_amount' => 0.0,
            'cnaps_employer' => 0.0,
            'overtime' => [],
            'unpaid_leave' => [],
        ];

        if (! Schema::hasTable('payrolls')) {
            return $empty;
        }

        [$year, $month] = explode('-', $period);
        $query = Payroll::query()
            ->where('period_year', (int) $year)
            ->where('period_month', (int) $month);

        $empty['slips'] = (clone $query)->count();
        $empty['paid'] = (clone $query)->where('payment_status', 'paid')->count();
        $empty['unpaid'] = (clone $query)->where('payment_status', 'unpaid')->count();
        $empty['total_net'] = (float) (clone $query)->sum('net_to_pay');
        $empty['unpaid_net'] = (float) (clone $query)->where('payment_status', 'unpaid')->sum('net_to_pay');

        if (Schema::hasColumn('payrolls', 'overtime_hours')) {
            $empty['ot_hours'] = (float) (clone $query)->sum('overtime_hours');
        }
        if (Schema::hasColumn('payrolls', 'overtime_amount')) {
            $empty['ot_amount'] = (float) (clone $query)->sum('overtime_amount');
        }
        if (Schema::hasColumn('payrolls', 'unpaid_leave_days')) {
            $empty['leave_days'] = (float) (clone $query)->sum('unpaid_leave_days');
        }
        if (Schema::hasColumn('payrolls', 'unpaid_leave_amount')) {
            $empty['leave_amount'] = (float) (clone $query)->sum('unpaid_leave_amount');
        }
        if (Schema::hasColumn('payrolls', 'cnaps_employer_amount')) {
            $empty['cnaps_employer'] = (float) (clone $query)->sum('cnaps_employer_amount');
        }

        if (Schema::hasColumn('payrolls', 'overtime_hours')) {
            $empty['overtime'] = (clone $query)
                ->with('user:id,first_name,last_name')
                ->where('overtime_hours', '>', 0)
                ->orderByDesc('overtime_hours')
                ->limit(8)
                ->get()
                ->map(fn (Payroll $payroll) => [
                    'name' => trim(($payroll->user->first_name ?? '').' '.($payroll->user->last_name ?? '')),
                    'hours' => (float) $payroll->overtime_hours,
                    'amount' => (float) ($payroll->overtime_amount ?? 0),
                ])
                ->all();
        }

        if (Schema::hasColumn('payrolls', 'unpaid_leave_days')) {
            $empty['unpaid_leave'] = (clone $query)
                ->with('user:id,first_name,last_name')
                ->where('unpaid_leave_days', '>', 0)
                ->orderByDesc('unpaid_leave_days')
                ->limit(8)
                ->get()
                ->map(fn (Payroll $payroll) => [
                    'name' => trim(($payroll->user->first_name ?? '').' '.($payroll->user->last_name ?? '')),
                    'days' => (float) $payroll->unpaid_leave_days,
                    'amount' => (float) ($payroll->unpaid_leave_amount ?? 0),
                ])
                ->all();
        }

        return $empty;
    }

    public function employeesWithoutPayroll(string $period): array
    {
        [$year, $month] = explode('-', $period);
        $users          = User::query()->select('id', 'first_name', 'last_name', 'salary_base')->orderBy('first_name')->get();

        return $users->filter(function (User $user) use ($year, $month) {
            if (! Schema::hasTable('payrolls')) {
                return true;
            }

            return ! Payroll::query()
                ->where('user_id', $user->id)
                ->where('period_year', (int) $year)
                ->where('period_month', (int) $month)
                ->exists();
        })->map(fn (User $user) => [
            'id'          => $user->id,
            'name'        => trim($user->first_name.' '.$user->last_name),
            'salary_base' => $user->salary_base,
        ])->values()->all();
    }

    public function periodLabel(string $period): string
    {
        return Carbon::createFromFormat('Y-m', $period)
            ->locale(app()->getLocale() === 'en' ? 'en' : 'fr')
            ->translatedFormat('F Y');
    }

    private function formatAr(float $value): string
    {
        return number_format($value, 0, ',', ' ').' Ar';
    }
}
