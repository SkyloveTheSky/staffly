<?php

namespace App\Services\Payroll;

use App\Models\User;
use App\Services\Leave\LeaveCalendar;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class PayrollAssistant
{
    public function __construct(
        private AnomalyDetector $detector,
        private LeaveCalendar $leaves,
    ) {
    }

    public function ask(string $message, ?string $period = null): array
    {
        $message = trim($message);
        $fallback = is_string($period) && preg_match('/^\d{4}-\d{2}$/', $period)
            ? $period
            : now()->format('Y-m');

        if ($message === '') {
            return [
                'reply' => __('payroll.assistant.empty'),
                'actions' => [],
            ];
        }

        $intent = $this->interpret($message, $fallback);

        return $this->handleIntent($intent, $message, $fallback);
    }

    private function interpret(string $message, string $fallback): array
    {
        $fromLlm = $this->interpretWithLlm($message, $fallback);
        if ($fromLlm) {
            return $fromLlm;
        }

        return $this->interpretWithRules($message, $fallback);
    }

    private function interpretWithLlm(string $message, string $fallback): ?array
    {
        $key = config('payroll.openai_key');
        if (! $key) {
            return null;
        }

        $overview = $this->detector->overview($fallback);
        $totals = $this->detector->periodTotals($fallback);
        $locale = app()->getLocale() === 'en' ? 'en' : 'fr';

        try {
            $response = Http::timeout(20)
                ->withToken($key)
                ->acceptJson()
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => config('payroll.openai_model', 'gpt-4o-mini'),
                    'response_format' => ['type' => 'json_object'],
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Tu es un assistant paie Madagascar. Tu ne paies jamais toi-même. Réponds UNIQUEMENT en JSON : {"intent":"summarize|list_unpaid|unpaid_leave|overtime|leaves|explain|generate_missing|check_prime|missing_coverage|unknown","period":"YYYY-MM ou null","reply":null}. summarize = bilan du mois. list_unpaid = fiches non payées. unpaid_leave = congé non payé (salaire/30). overtime = HS depuis les présences. leaves = tous congés approuvés. explain = détail d’un employé. generate_missing = créer les fiches manquantes. check_prime = prime anormale. missing_coverage = sans fiche depuis 2 mois. Période affichée : '.$fallback.'. Langue UI : '.$locale.'.',
                        ],
                        [
                            'role' => 'user',
                            'content' => $message."\n\nContexte : ".json_encode([
                                'unpaid_count' => count($overview['unpaid']),
                                'missing_count' => count($overview['missing']),
                                'slips' => $totals['slips'],
                                'ot_hours' => $totals['ot_hours'],
                                'leave_days' => $totals['leave_days'],
                            ], JSON_UNESCAPED_UNICODE),
                        ],
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $content = data_get($response->json(), 'choices.0.message.content');
            $decoded = json_decode((string) $content, true);
            if (! is_array($decoded)) {
                return null;
            }

            $allowed = [
                'summarize', 'list_unpaid', 'unpaid_leave', 'overtime', 'leaves',
                'explain', 'generate_missing', 'check_prime', 'missing_coverage', 'unknown',
            ];
            $intent = (string) ($decoded['intent'] ?? 'unknown');
            if (! in_array($intent, $allowed, true)) {
                $decoded['intent'] = 'unknown';
            }

            return $decoded;
        } catch (\Throwable) {
            return null;
        }
    }

    private function interpretWithRules(string $message, string $fallback): array
    {
        $normalized = $this->normalize($message);
        $period = $this->extractPeriod($normalized) ?? $fallback;
        $employee = $this->extractEmployee($normalized);

        if (preg_match('/(conge[s]? non paye|unpaid leave)/u', $normalized)) {
            return ['intent' => 'unpaid_leave', 'period' => $period, 'reply' => null];
        }

        if (preg_match('/(sans fiche|fiches manquantes|pas (encore )?de fiche|missing payslips?|without a payslip|no payslip|genere|génér|generate)/u', $normalized)) {
            return ['intent' => 'generate_missing', 'period' => $period, 'reply' => null];
        }

        if (preg_match('/(heure[s]? supp|heures supplementaires|\bhs\b|overtime|\bot\b)/u', $normalized)) {
            return ['intent' => 'overtime', 'period' => $period, 'reply' => null];
        }

        if (preg_match('/(bilan|resume|recap|summary|masse|totaux)/u', $normalized)) {
            return ['intent' => 'summarize', 'period' => $period, 'reply' => null];
        }

        if (preg_match('/(conge|maladie|sick leave|paid leave|on leave)/u', $normalized)) {
            return ['intent' => 'leaves', 'period' => $period, 'reply' => null];
        }

        if (preg_match('/(prime|bonus|anormal|eleve|élev|unusual)/u', $normalized)) {
            return ['intent' => 'check_prime', 'period' => $period, 'reply' => null];
        }

        if (preg_match('/(2 mois|deux mois|sans paie|pas de paie|last 2 months|two months)/u', $normalized)) {
            return ['intent' => 'missing_coverage', 'period' => $period, 'reply' => null];
        }

        if (preg_match('/(pas paye|non paye|impaye|pas encore pay|not paid|who is unpaid|unpaid (this|slips?)?)/u', $normalized)) {
            return ['intent' => 'list_unpaid', 'period' => $period, 'reply' => null];
        }

        if ($employee) {
            return ['intent' => 'explain', 'period' => $period, 'reply' => null, 'user_id' => $employee->id];
        }

        return ['intent' => 'unknown', 'period' => $period, 'reply' => null];
    }

    private function handleIntent(array $intent, string $original, string $fallback): array
    {
        $type = $intent['intent'] ?? 'unknown';
        $period = $intent['period'] ?? $fallback;
        if (! is_string($period) || ! preg_match('/^\d{4}-\d{2}$/', $period)) {
            $period = $this->extractPeriod($this->normalize($original)) ?? $fallback;
        }

        $userId = isset($intent['user_id']) ? (int) $intent['user_id'] : null;
        if ($type === 'explain' && ! $userId) {
            $userId = $this->extractEmployee($this->normalize($original))?->id;
        }

        return match ($type) {
            'generate_missing' => $this->suggestGenerateMissing($period),
            'list_unpaid' => $this->suggestUnpaid($period),
            'check_prime' => $this->suggestPrimeCheck($original),
            'missing_coverage' => $this->suggestMissingCoverage(),
            'summarize' => $this->suggestSummary($period),
            'unpaid_leave' => $this->suggestUnpaidLeave($period),
            'overtime' => $this->suggestOvertime($period),
            'leaves' => $this->suggestLeaves($period),
            'explain' => $this->suggestExplain($period, $userId),
            default => [
                'reply' => __('payroll.assistant.help'),
                'actions' => [],
            ],
        };
    }

    private function suggestGenerateMissing(string $period): array
    {
        $missing = $this->detector->employeesWithoutPayroll($period);
        $label = $this->detector->periodLabel($period);

        if ($missing === []) {
            return [
                'reply' => __('payroll.assistant.all_have_slips', ['label' => $label]),
                'actions' => [],
            ];
        }

        return [
            'reply' => __('payroll.assistant.generate_offer', [
                'count' => count($missing),
                'label' => $label,
                'names' => $this->joinNames(collect($missing)->pluck('name')->all()),
            ]),
            'actions' => [[
                'type' => 'generate_missing',
                'label' => __('payroll.assistant.generate_label', [
                    'count' => count($missing),
                    'label' => $label,
                ]),
                'period' => $period,
                'user_ids' => collect($missing)->pluck('id')->all(),
            ]],
        ];
    }

    private function suggestUnpaid(string $period): array
    {
        $overview = $this->detector->overview($period);
        $label = $this->detector->periodLabel($period);
        $unpaid = $overview['unpaid'];

        if ($unpaid === []) {
            return [
                'reply' => __('payroll.assistant.none_unpaid', ['label' => $label]),
                'actions' => [[
                    'type' => 'filter_unpaid',
                    'label' => __('payroll.assistant.see_tracking', ['label' => $label]),
                    'period' => $period,
                ]],
            ];
        }

        return [
            'reply' => __('payroll.assistant.unpaid_list', [
                'count' => count($unpaid),
                'label' => $label,
                'names' => $this->joinNames(collect($unpaid)->pluck('name')->all()),
            ]),
            'actions' => [[
                'type' => 'filter_unpaid',
                'label' => __('payroll.assistant.show_unpaid', ['label' => $label]),
                'period' => $period,
            ]],
        ];
    }

    private function suggestPrimeCheck(string $message): array
    {
        preg_match('/(\d[\d\s]*)/', str_replace("\u{00A0}", ' ', $message), $match);
        $amount = isset($match[1]) ? (float) str_replace(' ', '', $match[1]) : 0;

        if ($amount <= 0) {
            return [
                'reply' => __('payroll.assistant.prime_need_amount'),
                'actions' => [],
            ];
        }

        $ratio = (float) config('payroll.prime_warning_ratio', 0.5);
        $flagged = [];
        foreach (User::query()->select('id', 'first_name', 'last_name', 'salary_base')->get() as $user) {
            $base = (float) ($user->salary_base ?? 0);
            if ($base > 0 && $amount / $base >= $ratio) {
                $flagged[] = trim($user->first_name.' '.$user->last_name).' ('.$this->formatAr($base).')';
            }
        }

        if ($flagged === []) {
            return [
                'reply' => __('payroll.assistant.prime_ok', [
                    'amount' => $this->formatAr($amount, false),
                    'percent' => round($ratio * 100),
                ]),
                'actions' => [],
            ];
        }

        return [
            'reply' => __('payroll.assistant.prime_high', [
                'amount' => $this->formatAr($amount, false),
                'names' => $this->joinNames($flagged),
            ]),
            'actions' => [],
        ];
    }

    private function suggestMissingCoverage(): array
    {
        $missing = $this->detector->overview()['missing'];
        if ($missing === []) {
            return [
                'reply' => __('payroll.assistant.coverage_ok'),
                'actions' => [],
            ];
        }

        return [
            'reply' => __('payroll.assistant.coverage_missing', [
                'count' => count($missing),
                'names' => $this->joinNames(collect($missing)->pluck('name')->all()),
            ]),
            'actions' => [],
        ];
    }

    private function suggestSummary(string $period): array
    {
        $label = $this->detector->periodLabel($period);
        $totals = $this->detector->periodTotals($period);
        $missing = $this->detector->employeesWithoutPayroll($period);
        $actions = [];

        if ($missing !== []) {
            $actions[] = [
                'type' => 'generate_missing',
                'label' => __('payroll.assistant.generate_label', [
                    'count' => count($missing),
                    'label' => $label,
                ]),
                'period' => $period,
                'user_ids' => collect($missing)->pluck('id')->all(),
            ];
        }

        if ($totals['unpaid'] > 0) {
            $actions[] = [
                'type' => 'filter_unpaid',
                'label' => __('payroll.assistant.show_unpaid', ['label' => $label]),
                'period' => $period,
            ];
        }

        if ($totals['slips'] === 0) {
            return [
                'reply' => __('payroll.assistant.summary_empty', [
                    'label' => $label,
                    'missing' => count($missing),
                ]),
                'actions' => $actions,
            ];
        }

        return [
            'reply' => __('payroll.assistant.summary', [
                'label' => $label,
                'slips' => $totals['slips'],
                'paid' => $totals['paid'],
                'unpaid' => $totals['unpaid'],
                'unpaid_net' => $this->formatAr($totals['unpaid_net']),
                'total_net' => $this->formatAr($totals['total_net']),
                'ot_hours' => $this->formatNumber($totals['ot_hours']),
                'ot_amount' => $this->formatAr($totals['ot_amount']),
                'leave_days' => $this->formatNumber($totals['leave_days']),
                'leave_amount' => $this->formatAr($totals['leave_amount']),
                'cnaps' => $this->formatAr($totals['cnaps_employer']),
                'missing' => count($missing),
            ]),
            'actions' => $actions,
        ];
    }

    private function suggestUnpaidLeave(string $period): array
    {
        $label = $this->detector->periodLabel($period);
        $totals = $this->detector->periodTotals($period);
        $onSlips = collect($totals['unpaid_leave'])->map(
            fn (array $row) => __('payroll.assistant.person_days', [
                'name' => $row['name'],
                'days' => $this->formatNumber($row['days']),
                'amount' => $this->formatAr($row['amount']),
            ])
        )->all();

        $pending = $this->pendingUnpaidLeave($period, collect($totals['unpaid_leave'])->pluck('name')->all());
        $parts = [];
        if ($onSlips !== []) {
            $parts[] = __('payroll.assistant.unpaid_leave_slips', [
                'label' => $label,
                'names' => $this->joinNames($onSlips),
            ]);
        }
        if ($pending !== []) {
            $parts[] = __('payroll.assistant.unpaid_leave_pending', [
                'names' => $this->joinNames($pending),
            ]);
        }

        if ($parts === []) {
            return [
                'reply' => __('payroll.assistant.unpaid_leave_none', ['label' => $label]),
                'actions' => [],
            ];
        }

        return [
            'reply' => implode(' ', $parts),
            'actions' => [],
        ];
    }

    private function suggestOvertime(string $period): array
    {
        $label = $this->detector->periodLabel($period);
        $rows = $this->detector->periodTotals($period)['overtime'];
        if ($rows === []) {
            return [
                'reply' => __('payroll.assistant.overtime_none', ['label' => $label]),
                'actions' => [],
            ];
        }

        $names = collect($rows)->map(
            fn (array $row) => __('payroll.assistant.person_hours', [
                'name' => $row['name'],
                'hours' => $this->formatNumber($row['hours']),
                'amount' => $this->formatAr($row['amount']),
            ])
        )->all();

        return [
            'reply' => __('payroll.assistant.overtime_list', [
                'label' => $label,
                'names' => $this->joinNames($names),
            ]),
            'actions' => [],
        ];
    }

    private function suggestLeaves(string $period): array
    {
        $label = $this->detector->periodLabel($period);
        [$year, $month] = array_map('intval', explode('-', $period));
        $lines = [];

        foreach (User::query()->select('id', 'first_name', 'last_name')->orderBy('first_name')->get() as $user) {
            $totals = $this->leaves->approvedDayTotalsInMonth($user->id, $year, $month);
            $bits = [];
            foreach ($totals as $row) {
                if ((float) $row['days'] > 0) {
                    $bits[] = $row['type_label'].' '.$this->formatNumber((float) $row['days']).' j';
                }
            }
            if ($bits !== []) {
                $lines[] = __('payroll.assistant.person_leave', [
                    'name' => trim($user->first_name.' '.$user->last_name),
                    'detail' => implode(', ', $bits),
                ]);
            }
        }

        if ($lines === []) {
            return [
                'reply' => __('payroll.assistant.leaves_none', ['label' => $label]),
                'actions' => [],
            ];
        }

        return [
            'reply' => __('payroll.assistant.leaves_list', [
                'label' => $label,
                'names' => $this->joinNames($lines),
            ]),
            'actions' => [],
        ];
    }

    private function suggestExplain(string $period, ?int $userId): array
    {
        if (! $userId) {
            return [
                'reply' => __('payroll.assistant.help'),
                'actions' => [],
            ];
        }

        $user = User::query()->find($userId);
        if (! $user) {
            return [
                'reply' => __('payroll.assistant.help'),
                'actions' => [],
            ];
        }

        $label = $this->detector->periodLabel($period);
        $name = trim($user->first_name.' '.$user->last_name);
        [$year, $month] = array_map('intval', explode('-', $period));

        $payroll = null;
        if (Schema::hasTable('payrolls')) {
            $payroll = \App\Models\Payroll::query()
                ->where('user_id', $user->id)
                ->where('period_year', $year)
                ->where('period_month', $month)
                ->first();
        }

        $filter = [[
            'type' => 'filter_employee',
            'label' => __('payroll.assistant.see_employee', ['name' => $name, 'label' => $label]),
            'period' => $period,
            'user_id' => $user->id,
        ]];

        if ($payroll) {
            return [
                'reply' => __('payroll.assistant.explain_slip', [
                    'name' => $name,
                    'label' => $label,
                    'base' => $this->formatAr((float) $payroll->base_salary),
                    'days' => $this->formatNumber((float) ($payroll->unpaid_leave_days ?? 0)),
                    'leave' => $this->formatAr((float) ($payroll->unpaid_leave_amount ?? 0)),
                    'hours' => $this->formatNumber((float) ($payroll->overtime_hours ?? 0)),
                    'overtime' => $this->formatAr((float) ($payroll->overtime_amount ?? 0)),
                    'prime' => $this->formatAr((float) $payroll->prime_amount),
                    'retenu' => $this->formatAr((float) $payroll->total_retenu),
                    'net' => $this->formatAr((float) $payroll->net_to_pay),
                    'status' => $payroll->payment_status === 'paid'
                        ? __('payroll.assistant.paid')
                        : __('payroll.assistant.unpaid'),
                ]),
                'actions' => $filter,
            ];
        }

        $amounts = PayrollCalculator::computeForPeriod($user, $year, $month, 0, 1);

        return [
            'reply' => __('payroll.assistant.explain_none', [
                'name' => $name,
                'label' => $label,
                'base' => $this->formatAr((float) $amounts['base_salary']),
                'days' => $this->formatNumber((float) ($amounts['unpaid_leave_days'] ?? 0)),
                'leave' => $this->formatAr((float) ($amounts['unpaid_leave_amount'] ?? 0)),
                'hours' => $this->formatNumber((float) ($amounts['overtime_hours'] ?? 0)),
                'overtime' => $this->formatAr((float) ($amounts['overtime_amount'] ?? 0)),
                'net' => $this->formatAr((float) $amounts['net_to_pay']),
            ]),
            'actions' => [[
                'type' => 'generate_missing',
                'label' => __('payroll.assistant.generate_label', ['count' => 1, 'label' => $label]),
                'period' => $period,
                'user_ids' => [$user->id],
            ]],
        ];
    }

    /**
     * @param  list<string>  $alreadyNamed
     * @return list<string>
     */
    private function pendingUnpaidLeave(string $period, array $alreadyNamed): array
    {
        if (! Schema::hasTable('leave_requests')) {
            return [];
        }

        [$year, $month] = array_map('intval', explode('-', $period));
        $skip = array_map(fn (string $name) => $this->normalize($name), $alreadyNamed);
        $pending = [];

        foreach (User::query()->select('id', 'first_name', 'last_name', 'salary_base')->orderBy('first_name')->get() as $user) {
            $days = $this->leaves->unpaidDaysInMonth($user->id, $year, $month);
            if ($days <= 0) {
                continue;
            }
            $name = trim($user->first_name.' '.$user->last_name);
            if (in_array($this->normalize($name), $skip, true)) {
                continue;
            }
            $pending[] = __('payroll.assistant.person_days', [
                'name' => $name,
                'days' => $this->formatNumber($days),
                'amount' => $this->formatAr($days * ((float) ($user->salary_base ?? 0) / 30)),
            ]);
        }

        return $pending;
    }

    private function extractEmployee(string $normalized): ?User
    {
        $best = null;
        $bestLen = 0;
        foreach (User::query()->select('id', 'first_name', 'last_name', 'salary_base')->get() as $user) {
            $full = $this->normalize(trim($user->first_name.' '.$user->last_name));
            $first = $this->normalize((string) $user->first_name);
            if ($full !== '' && str_contains($normalized, $full) && mb_strlen($full) > $bestLen) {
                $best = $user;
                $bestLen = mb_strlen($full);
            } elseif ($first !== '' && mb_strlen($first) >= 3 && str_contains($normalized, $first) && mb_strlen($first) > $bestLen) {
                $best = $user;
                $bestLen = mb_strlen($first);
            }
        }

        return $best;
    }

    private function extractPeriod(string $normalized): ?string
    {
        if (preg_match('/(\d{4})-(\d{2})/', $normalized, $match)) {
            return $match[1].'-'.$match[2];
        }

        $months = [
            'janvier' => 1, 'january' => 1,
            'fevrier' => 2, 'février' => 2, 'february' => 2,
            'mars' => 3, 'march' => 3,
            'avril' => 4, 'april' => 4,
            'mai' => 5, 'may' => 5,
            'juin' => 6, 'june' => 6,
            'juillet' => 7, 'july' => 7,
            'aout' => 8, 'août' => 8, 'august' => 8,
            'septembre' => 9, 'september' => 9,
            'octobre' => 10, 'october' => 10,
            'novembre' => 11, 'november' => 11,
            'decembre' => 12, 'décembre' => 12, 'december' => 12,
        ];

        $year = (int) now()->year;
        if (preg_match('/(20\d{2})/', $normalized, $yearMatch)) {
            $year = (int) $yearMatch[1];
        }

        foreach ($months as $name => $number) {
            if (str_contains($normalized, $this->normalize($name))) {
                return sprintf('%04d-%02d', $year, $number);
            }
        }

        if (preg_match('/(mois dernier|le mois passe|last month)/u', $normalized)) {
            return now()->subMonth()->format('Y-m');
        }

        if (preg_match('/(ce mois|mois ci|this month)/u', $normalized)) {
            return now()->format('Y-m');
        }

        return null;
    }

    /**
     * @param  list<string>  $names
     */
    private function joinNames(array $names): string
    {
        $slice = array_slice($names, 0, 8);

        return implode(', ', $slice).(count($names) > 8 ? '…' : '');
    }

    private function formatAr(float $value, bool $withUnit = true): string
    {
        $formatted = number_format($value, 0, ',', ' ');

        return $withUnit ? $formatted.' Ar' : $formatted;
    }

    private function formatNumber(float $value): string
    {
        $formatted = number_format($value, 1, ',', ' ');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, [
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ù' => 'u',
            'ô' => 'o', 'î' => 'i', 'ç' => 'c', '’' => "'",
        ]);

        return $text;
    }
}
