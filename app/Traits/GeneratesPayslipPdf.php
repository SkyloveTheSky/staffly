<?php

namespace App\Traits;

use App\Models\CompanySetting;
use App\Models\Payroll;
use App\Services\Leave\LeaveCalendar;
use App\Support\AppLocale;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

trait GeneratesPayslipPdf
{
    use BuildsLogoDataUri;

    /**
     * @return array{
     *     payroll: Payroll,
     *     employee: \App\Models\User,
     *     settings: ?CompanySetting,
     *     logoDataUri: ?string,
     *     lines: list<array<string, mixed>>,
     *     leaves: list<array{type: string, type_label: string, days: float}>,
     *     locale: string,
     *     formatMoney: callable
     * }
     */
    protected function payslipViewData(Payroll $payroll): array
    {
        $locale = AppLocale::normalize(app()->getLocale());
        $payroll->loadMissing('user');
        $settings = CompanySetting::query()->first();

        $lines = [
            ['numero' => 1, 'designation' => __('payslip.base_salary'), 'base' => $payroll->base_salary, 'taux' => null, 'gain' => $payroll->base_salary, 'retenu' => 0],
        ];

        $numero = 2;
        $unpaidDays = (float) ($payroll->unpaid_leave_days ?? 0);
        $unpaidAmount = (float) ($payroll->unpaid_leave_amount ?? 0);
        if ($unpaidDays > 0 || $unpaidAmount > 0) {
            $lines[] = [
                'numero' => $numero++,
                'designation' => __('payslip.unpaid_leave', ['days' => $this->payslipDecimal($unpaidDays, $locale, 1)]),
                'base' => $payroll->base_salary,
                'taux' => null,
                'gain' => 0,
                'retenu' => $unpaidAmount,
            ];
        }

        $lines[] = ['numero' => $numero++, 'designation' => __('payslip.bonus'), 'base' => $payroll->base_salary, 'taux' => null, 'gain' => $payroll->prime_amount, 'retenu' => 0];
        $overtimeLines = is_array($payroll->overtime_lines) ? $payroll->overtime_lines : [];
        if ($overtimeLines !== []) {
            foreach ($overtimeLines as $line) {
                $hours = (float) ($line['hours'] ?? 0);
                $premium = (float) ($line['premium'] ?? 0);
                $label = (string) ($line['label'] ?? 'HS');
                $hoursLabel = $this->payslipDecimal($hours, $locale, 2);
                $lines[] = [
                    'numero' => $numero++,
                    'designation' => __('payslip.hours_suffix', ['label' => $label, 'hours' => $hoursLabel]),
                    'base' => $payroll->base_salary,
                    'taux' => '+'.$this->payslipDecimal($premium, $locale, 1).' %',
                    'gain' => $line['amount'] ?? 0,
                    'retenu' => 0,
                ];
            }
        } elseif ((float) ($payroll->overtime_amount ?? 0) > 0 || (float) ($payroll->overtime_hours ?? 0) > 0) {
            $hours = (float) ($payroll->overtime_hours ?? 0);
            $coeff = (float) ($payroll->overtime_coefficient ?? 0);
            $premium = $coeff > 0 ? round(($coeff - 1) * 100, 1) : 30;
            $hoursLabel = $this->payslipDecimal($hours, $locale, 2);
            $lines[] = [
                'numero' => $numero++,
                'designation' => __('payslip.overtime', ['hours' => $hoursLabel]),
                'base' => $payroll->base_salary,
                'taux' => '+'.$this->payslipDecimal($premium, $locale, 1).' %',
                'gain' => $payroll->overtime_amount ?? 0,
                'retenu' => 0,
            ];
        }

        $lines[] = ['numero' => $numero++, 'designation' => 'CNAPS', 'base' => $payroll->gross_salary, 'taux' => $payroll->cnaps_rate.'%', 'gain' => 0, 'retenu' => $payroll->cnaps_amount];
        $lines[] = ['numero' => $numero++, 'designation' => __('payslip.assurance'), 'base' => $payroll->gross_salary, 'taux' => $payroll->assurance_rate.'%', 'gain' => 0, 'retenu' => $payroll->assurance_amount];
        $lines[] = ['numero' => $numero, 'designation' => 'IRSA', 'base' => max(0, (float) $payroll->gross_salary - (float) $payroll->cnaps_amount), 'taux' => __('payslip.scale'), 'gain' => 0, 'retenu' => $payroll->irsa_amount ?? 0];

        $leaves = app(LeaveCalendar::class)->approvedDayTotalsInMonth(
            (int) $payroll->user_id,
            (int) $payroll->period_year,
            (int) $payroll->period_month,
        );

        $logoDataUri = function_exists('imagecreatetruecolor')
            ? $this->buildLogoDataUri($settings)
            : null;

        return [
            'payroll'     => $payroll,
            'employee'    => $payroll->user,
            'settings'    => $settings,
            'logoDataUri' => $logoDataUri,
            'lines'       => $lines,
            'leaves'      => $leaves,
            'locale'      => $locale,
            'formatMoney' => fn ($value) => $this->payslipMoney((float) $value, $locale),
        ];
    }

    protected function downloadPayslip(Payroll $payroll, ?string $locale = null)
    {
        $locale = AppLocale::normalize($locale);
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $data = $this->payslipViewData($payroll);

            $folder   = $payroll->user->employeeFolder().'/payrolls';
            $filename = $payroll->user->payslipFileName((int) $payroll->period_month, (int) $payroll->period_year, $locale);
            $path     = "{$folder}/{$filename}";
            Storage::disk('public')->makeDirectory($folder);

            $pdf = Pdf::loadView('admin.payrolls.payslip', $data)
                ->setPaper('a4')
                ->setOption('encoding', 'UTF-8')
                ->setOption('isHtml5ParserEnabled', true)
                ->setOption('isFontSubsettingEnabled', true);

            Storage::disk('public')->put($path, $pdf->output());

            return $pdf->download($filename);
        } finally {
            app()->setLocale($previous);
        }
    }

    protected function payslipDecimal(float $value, string $locale, int $decimals): string
    {
        $formatted = $locale === 'en'
            ? number_format($value, $decimals, '.', '')
            : number_format($value, $decimals, ',', '');
        $sep = $locale === 'en' ? '.' : ',';

        return rtrim(rtrim($formatted, '0'), $sep);
    }

    protected function payslipMoney(float $value, string $locale): string
    {
        return $locale === 'en'
            ? number_format($value, 0, '.', ',')
            : number_format($value, 0, '.', ' ');
    }
}
