<!doctype html>
<html lang="{{ $locale ?? 'fr' }}">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>{{ __('payslip.document_title') }}{{ !empty($settings?->company_name) ? ' · '.$settings->company_name : '' }}</title>
    <style>
        @page { margin: 18mm 16mm; }
        body { font-family: Liberation Sans, DejaVu Sans, sans-serif; font-size: 11px; color: #1a1a1a; line-height: 1.4; }
        .title { font-size: 18px; font-weight: bold; text-align: center; margin: 0 0 4px 0; }
        .period { text-align: center; font-size: 12px; font-weight: bold; margin-bottom: 14px; }
        .row { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .row td { vertical-align: top; width: 50%; }
        .box { background-color: #fafafa; border: 1px solid #999; padding: 8px; }
        .box-right { margin-left: 8px; }
        .box-title { font-size: 12px; font-weight: bold; border-bottom: 1px solid #ccc; padding-bottom: 3px; margin-bottom: 4px; }
        .box-item { margin: 2px 0; font-size: 10px; }
        .label { font-weight: bold; }
        .header-logo { text-align: center; margin-bottom: 10px; }
        .header-logo img { max-height: 56px; max-width: 180px; }
        table.lines { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        table.lines th { border: 1px solid #999; background-color: #e0e0e0; font-size: 10px; font-weight: bold; padding: 5px 4px; }
        table.lines td { border: 1px solid #999; font-size: 10px; padding: 4px; }
        .right { text-align: right; padding-right: 6px; }
        .center { text-align: center; }
        .left { text-align: left; }
        .totals { background-color: #f0f0f0; font-weight: bold; }
        .net { font-size: 12px; }
        .payment { background-color: #fafafa; border: 1px solid #999; padding: 8px; margin-top: 4px; }
    </style>
</head>
<body>
    @php
        $locale = $locale ?? 'fr';
        $money = $formatMoney ?? fn ($value) => number_format((float) $value, 0, '.', ' ');
        $na = __('payslip.na');
        $methodKey = 'payslip.method_'.($payroll->payment_method ?? '');
        $methodLabel = trans()->has($methodKey) ? __($methodKey) : ($payroll->payment_method ?: $na);
        $formatDays = function (float $days) use ($locale) {
            $formatted = $locale === 'en'
                ? number_format($days, 1, '.', '')
                : number_format($days, 1, ',', '');
            $sep = $locale === 'en' ? '.' : ',';

            return rtrim(rtrim($formatted, '0'), $sep);
        };
    @endphp
    @if(!empty($logoDataUri))
        <div class="header-logo">
            <img src="{{ $logoDataUri }}" alt="Logo">
        </div>
    @endif
    <div class="title">{{ __('payslip.heading') }}</div>
    <div class="period">
        {{ __('payslip.period') }} : {{ str_pad((string) $payroll->period_month, 2, '0', STR_PAD_LEFT) }}/{{ $payroll->period_year }}
    </div>

    <table class="row">
        <tr>
            <td>
                <div class="box">
                    <div class="box-title">{{ __('payslip.company') }}</div>
                    <div class="box-item"><span class="label">{{ __('payslip.name') }} :</span> {{ $settings->company_name ?? $na }}</div>
                    <div class="box-item"><span class="label">{{ __('payslip.owner') }} :</span> {{ $settings->owner_name ?? $na }}</div>
                    <div class="box-item"><span class="label">NIF :</span> {{ $settings->nif ?? $na }}</div>
                    <div class="box-item"><span class="label">STAT :</span> {{ $settings->stat ?? $na }}</div>
                    <div class="box-item"><span class="label">RCS :</span> {{ $settings->rcs ?? $na }}</div>
                </div>
            </td>
            <td>
                <div class="box box-right">
                    <div class="box-title">{{ __('payslip.employee') }}</div>
                    <div class="box-item"><span class="label">{{ __('payslip.name') }} :</span> {{ $employee->last_name ?? $na }}</div>
                    <div class="box-item"><span class="label">{{ __('payslip.first_name') }} :</span> {{ $employee->first_name ?? $na }}</div>
                    <div class="box-item"><span class="label">{{ __('payslip.position') }} :</span> {{ $employee->position ?? $na }}</div>
                    <div class="box-item"><span class="label">{{ __('payslip.staff_id') }} :</span> EMP-{{ str_pad((string) $employee->id, 5, '0', STR_PAD_LEFT) }}</div>
                    <div class="box-item"><span class="label">{{ __('payslip.hire_date') }} :</span> {{ $employee->hire_date ? $employee->hire_date->format('d/m/Y') : $na }}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr>
                <th style="width:6%;">{{ __('payslip.number') }}</th>
                <th style="width:32%;">{{ __('payslip.designation') }}</th>
                <th style="width:14%;">{{ __('payslip.base') }}</th>
                <th style="width:12%;">{{ __('payslip.rate') }}</th>
                <th style="width:18%;">{{ __('payslip.gain') }}</th>
                <th style="width:18%;">{{ __('payslip.withheld') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($lines as $line)
                <tr>
                    <td class="center">{{ $line['numero'] }}</td>
                    <td class="left">{{ $line['designation'] ?? '' }}</td>
                    <td class="right">{{ $money((float) $line['base']) }}</td>
                    <td class="center">{{ $line['taux'] ?? '-' }}</td>
                    <td class="right">{{ $money((float) $line['gain']) }}</td>
                    <td class="right">{{ $money((float) $line['retenu']) }}</td>
                </tr>
            @endforeach
            <tr class="totals">
                <td colspan="4" class="right">{{ __('payslip.gross') }}</td>
                <td class="right">{{ $money((float) $payroll->gross_salary) }}</td>
                <td class="right">-</td>
            </tr>
            <tr class="totals">
                <td colspan="4" class="right">{{ __('payslip.total_withheld') }}</td>
                <td class="right">-</td>
                <td class="right">{{ $money((float) $payroll->total_retenu) }}</td>
            </tr>
            <tr class="totals net">
                <td colspan="4" class="right">{{ __('payslip.net') }}</td>
                <td colspan="2" class="right">{{ $money((float) $payroll->net_to_pay) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="payment" style="margin-bottom: 12px;">
        <div class="box-title">{{ __('payslip.leaves_title') }}</div>
        @foreach($leaves as $leave)
            <div class="box-item">
                <span class="label">{{ $leave['type_label'] }}:</span>
                {{ $formatDays((float) ($leave['days'] ?? 0)) }}
            </div>
        @endforeach
    </div>

    <div class="payment">
        <div class="box-title">{{ __('payslip.payment_title') }}</div>
        <div class="box-item"><span class="label">{{ __('payslip.mode') }} :</span> {{ $methodLabel }}</div>
        <div class="box-item"><span class="label">{{ __('payslip.status') }} :</span> {{ $payroll->payment_status === 'paid' ? __('payslip.paid') : __('payslip.unpaid') }}</div>
        <div class="box-item"><span class="label">{{ __('payslip.paid_on') }} :</span> {{ $payroll->paid_at ? $payroll->paid_at->format('d/m/Y') : $na }}</div>
        @if($payroll->notes)
            <div class="box-item"><span class="label">{{ __('payslip.notes') }} :</span> {{ $payroll->notes }}</div>
        @endif
    </div>
</body>
</html>
