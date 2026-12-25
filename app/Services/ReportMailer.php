<?php

namespace App\Services;

use App\Mail\HtmlReportMail;
use App\Models\Customer;
use App\Models\IncomeExpenses;
use App\Models\Sale;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * The system's emails:
 *  - day-end business report (Day Process)
 *  - customer / supplier bill copy (when a bill is printed)
 *  - printed bill edited / deleted alert (Sinhala)
 * Recipients are entered in the app (📧 ඊමේල්); until then the addresses the system already used.
 * Every email goes after the response, so printing and the day process never wait for the mail server.
 */
class ReportMailer
{
    /** Used until recipients are saved in the app (these were already in the code) */
    public const DEFAULT_RECIPIENTS = ['nethmavilhan2005@gmail.com', 'dilanthabandara.1979@gmail.com', 'thrcorner@gmail.com'];

    public static function hasTable(): bool
    {
        try {
            return Schema::hasTable('report_email_recipients');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Saved recipients, or the defaults when none are saved */
    public static function recipients(): array
    {
        if (self::hasTable()) {
            $saved = DB::table('report_email_recipients')->orderBy('id')->pluck('email')->all();
            if ($saved) {
                return $saved;
            }
        }
        return self::DEFAULT_RECIPIENTS;
    }

    public static function usingDefaults(): bool
    {
        return !self::hasTable() || !DB::table('report_email_recipients')->exists();
    }

    public static function shopName(): string
    {
        try {
            $name = app(LoanSmsService::class)->shopName();
        } catch (\Throwable $e) {
            $name = '';
        }
        return $name !== '' ? $name : 'නිව්සර ලංකා';
    }

    /** Send one email to the recipients, after the response (or now, for the test email) */
    public static function send(string $subject, string $view, array $data, bool $now = false): void
    {
        $job = function () use ($subject, $view, $data) {
            try {
                Mail::to(self::recipients())->send(new HtmlReportMail($subject, $view, $data + ['shopName' => self::shopName()]));
            } catch (\Throwable $e) {
                Log::error("Report email failed ({$subject}): " . $e->getMessage());
            }
        };
        if ($now) {
            Mail::to(self::recipients())->send(new HtmlReportMail($subject, $view, $data + ['shopName' => self::shopName()]));
            return;
        }
        app()->terminating($job);
    }

    // ------------------------------------------------------------------ bill copies

    /** Customer bill copy: the printed lines of that bill number */
    public static function customerBillCopy(string $billNo, ?float $loanAmount = null): void
    {
        app()->terminating(function () use ($billNo, $loanAmount) {
            try {
                $lines = Sale::where('bill_no', $billNo)->orderBy('id')->get();
                if ($lines->isEmpty()) {
                    return;
                }
                $customer = $lines->first()->customer_code;
                $rows = $lines->map(fn ($s) => [
                    'item' => $s->item_name ?: $s->item_code,
                    'supplier' => $s->supplier_code,
                    'packs' => (int) $s->packs,
                    'weight' => (float) $s->weight,
                    'price' => (float) $s->price_per_kg,
                    'value' => round((float) $s->weight * (float) $s->price_per_kg, 2),
                ])->all();
                $total = array_sum(array_column($rows, 'value'));
                Mail::to(self::recipients())->send(new HtmlReportMail(
                    "🧾 " . self::shopName() . " – ගනුදෙනුකරු බිල්පත #{$billNo} – {$customer}",
                    'emails.bill-copy',
                    [
                        'shopName' => self::shopName(),
                        'kind' => 'customer',
                        'title' => 'ගනුදෙනුකරු බිල්පත් පිටපත',
                        'billNo' => $billNo,
                        'party' => $customer,
                        'partyLabel' => 'ගනුදෙනුකරු',
                        'date' => self::now(),
                        'rows' => $rows,
                        'totals' => [
                            ['label' => 'විකුණුම් එකතුව', 'value' => $total],
                            ...($loanAmount ? [['label' => 'පෙර ණය', 'value' => $loanAmount]] : []),
                            ['label' => 'මුළු ගෙවිය යුතු මුදල', 'value' => $total + (float) $loanAmount, 'strong' => true],
                        ],
                    ]
                ));
            } catch (\Throwable $e) {
                Log::error("Customer bill copy email failed ({$billNo}): " . $e->getMessage());
            }
        });
    }

    /** Supplier bill copy: the lines of that supplier bill number, with the commission */
    public static function supplierBillCopy(string $billNo, string $supplierCode, float $advance = 0): void
    {
        app()->terminating(function () use ($billNo, $supplierCode, $advance) {
            try {
                $lines = Sale::where('supplier_bill_no', $billNo)->orderBy('id')->get();
                if ($lines->isEmpty()) {
                    return;
                }
                $rows = $lines->map(fn ($s) => [
                    'item' => $s->item_name ?: $s->item_code,
                    'supplier' => $s->customer_code,
                    'packs' => (int) $s->packs,
                    'weight' => (float) $s->weight,
                    'price' => (float) $s->price_per_kg,
                    'value' => round((float) $s->weight * (float) $s->price_per_kg, 2),
                ])->all();
                $gross = array_sum(array_column($rows, 'value'));
                $payable = (float) $lines->sum('SupplierTotal');
                $commission = max(0, round($gross - $payable, 2));
                Mail::to(self::recipients())->send(new HtmlReportMail(
                    "🧾 " . self::shopName() . " – ගොවි බිල්පත #{$billNo} – {$supplierCode}",
                    'emails.bill-copy',
                    [
                        'shopName' => self::shopName(),
                        'kind' => 'supplier',
                        'title' => 'සැපයුම්කරු (ගොවි) බිල්පත් පිටපත',
                        'billNo' => $billNo,
                        'party' => $supplierCode,
                        'partyLabel' => 'සැපයුම්කරු',
                        'date' => self::now(),
                        'rows' => $rows,
                        'totals' => array_values(array_filter([
                            ['label' => 'විකුණුම් එකතුව', 'value' => $gross],
                            ['label' => 'කොමිස් මුදල', 'value' => -$commission],
                            $advance > 0 ? ['label' => 'අත්තිකාරම්', 'value' => -$advance] : null,
                            ['label' => 'ගෙවිය යුතු මුදල', 'value' => $payable - $advance, 'strong' => true],
                        ])),
                    ]
                ));
            } catch (\Throwable $e) {
                Log::error("Supplier bill copy email failed ({$billNo}): " . $e->getMessage());
            }
        });
    }

    // ------------------------------------------------------------------ printed bill changed

    /**
     * A printed bill was edited ($new given) or a line of it deleted ($new null): Sinhala alert.
     * $old / $new: customer_code, supplier_code, item_code, item_name, weight, packs, price_per_kg, bill_no
     */
    public static function billAdjustment(array $old, ?array $new): void
    {
        $value = fn ($r) => round((float) ($r['weight'] ?? 0) * (float) ($r['price_per_kg'] ?? 0), 2);
        $deleted = $new === null;
        $billNo = $old['bill_no'] ?? '-';
        $fields = [
            ['ගනුදෙනුකරු', $old['customer_code'] ?? '', $new['customer_code'] ?? null],
            ['සැපයුම්කරු', $old['supplier_code'] ?? '', $new['supplier_code'] ?? null],
            ['භාණ්ඩය', trim(($old['item_code'] ?? '') . ' ' . ($old['item_name'] ?? '')), $new ? trim(($new['item_code'] ?? '') . ' ' . ($new['item_name'] ?? '')) : null],
            ['මලු', (string) ($old['packs'] ?? 0), $new ? (string) ($new['packs'] ?? 0) : null],
            ['බර (kg)', number_format((float) ($old['weight'] ?? 0), 2), $new ? number_format((float) ($new['weight'] ?? 0), 2) : null],
            ['මිල (1kg)', number_format((float) ($old['price_per_kg'] ?? 0), 2), $new ? number_format((float) ($new['price_per_kg'] ?? 0), 2) : null],
            ['අගය (Rs.)', number_format($value($old), 2), $new ? number_format($value($new), 2) : null],
        ];
        $difference = $deleted ? -$value($old) : $value($new) - $value($old);

        self::send(
            ($deleted ? '❌ ' : '✏️ ') . self::shopName() . ' – මුද්‍රිත බිල්පතක් ' . ($deleted ? 'මකා දමන ලදී' : 'වෙනස් කරන ලදී') . " – බිල් අංකය {$billNo}",
            'emails.bill-adjustment',
            [
                'deleted' => $deleted,
                'billNo' => $billNo,
                'when' => self::now(),
                'fields' => $fields,
                'difference' => $difference,
            ]
        );
    }

    // ------------------------------------------------------------------ day-end report

    /** Everything the day-end email shows, worked out from today's sales before they move to history */
    public static function dayEndData(Collection $sales, string $day, Collection $adjustments): array
    {
        $gross = fn ($s) => (float) $s->weight * (float) $s->price_per_kg;

        $totalValue = $sales->sum($gross);
        $totalWeight = (float) $sales->sum('weight');
        $totalPacks = (int) $sales->sum('packs');
        $supplierPayable = (float) $sales->sum('SupplierTotal');
        $commission = max(0, $totalValue - $supplierPayable);
        $printed = $sales->where('bill_printed', 'Y');
        $bills = $printed->pluck('bill_no')->filter()->unique()->count();
        $unprintedLines = $sales->where('bill_printed', '!=', 'Y')->count();
        $customers = $sales->pluck('customer_code')->filter()->unique()->count();
        $suppliers = $sales->pluck('supplier_code')->filter()->unique()->count();
        $supplierBillsPending = $sales->groupBy('supplier_code')->filter(fn ($g) => $g->contains(fn ($s) => $s->supplier_bill_printed !== 'Y'))->count();

        // Items: value, weight, packs, price range
        $items = $sales->groupBy(fn ($s) => $s->item_name ?: $s->item_code)->map(function ($g, $name) use ($gross) {
            $w = (float) $g->sum('weight');
            $v = $g->sum($gross);
            return [
                'name' => $name, 'packs' => (int) $g->sum('packs'), 'weight' => $w, 'value' => $v,
                'avg' => $w > 0 ? $v / $w : 0,
                'min' => (float) $g->min('price_per_kg'), 'max' => (float) $g->max('price_per_kg'),
            ];
        })->sortByDesc('value')->values();

        $topCustomers = $sales->groupBy('customer_code')->map(fn ($g, $code) => [
            'code' => $code ?: '-', 'bills' => $g->pluck('bill_no')->filter()->unique()->count(),
            'weight' => (float) $g->sum('weight'), 'value' => $g->sum($gross),
        ])->sortByDesc('value')->values()->take(10);

        $supplierRows = $sales->groupBy('supplier_code')->map(function ($g, $code) use ($gross) {
            $v = $g->sum($gross);
            $pay = (float) $g->sum('SupplierTotal');
            return [
                'code' => $code ?: '-', 'packs' => (int) $g->sum('packs'), 'weight' => (float) $g->sum('weight'),
                'value' => $v, 'commission' => max(0, $v - $pay), 'payable' => $pay,
                'printed' => !$g->contains(fn ($s) => $s->supplier_bill_printed !== 'Y'),
            ];
        })->sortByDesc('value')->values();

        // Money in / out of the day (loans page and ආදායම/වියදම dashboard)
        $money = ['loans_given' => 0.0, 'loans_collected' => 0.0, 'expense' => 0.0, 'salary' => 0.0, 'other_payment' => 0.0, 'income' => 0.0, 'farmer_loans' => 0.0, 'farmer_collected' => 0.0];
        try {
            $hasCategory = Schema::hasColumn('income_expenses', 'category');
            foreach (IncomeExpenses::whereDate('Date', $day)->where('loan_type', '!=', 'returns')->get() as $e) {
                $a = abs((float) $e->amount);
                switch ($e->loan_type) {
                    case 'today': $money['loans_given'] += $a; break;
                    case 'old': $money['loans_collected'] += $a; break;
                    case 'farmer_today': $money['farmer_loans'] += $a; break;
                    case 'farmer_old': $money['farmer_collected'] += $a; break;
                    case 'ingoing': $money['income'] += $a; break;
                    case 'outgoing':
                        $cat = $hasCategory ? $e->category : null;
                        $money[in_array($cat, ['salary', 'other_payment'], true) ? $cat : 'expense'] += $a;
                        break;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Day-end money summary: ' . $e->getMessage());
        }
        $moneyIn = $money['loans_collected'] + $money['income'] + $money['farmer_collected'];
        $moneyOut = $money['loans_given'] + $money['expense'] + $money['salary'] + $money['other_payment'] + $money['farmer_loans'];

        // Customer loans outstanding (loans taken − paid back), with the latest due date
        $debtors = collect();
        try {
            $hasDue = Schema::hasColumn('income_expenses', 'due_date');
            $rows = IncomeExpenses::whereIn('loan_type', ['today', 'old'])
                ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'return'))
                ->get(array_merge(['customer_id', 'customer_short_name', 'loan_type', 'amount'], $hasDue ? ['due_date'] : []));
            $codeById = Customer::pluck('short_name', 'id');
            $debtors = $rows->groupBy(fn ($r) => strtoupper(trim((string) ($r->customer_short_name ?: ($codeById[$r->customer_id] ?? '')))) ?: '-')
                ->map(function ($g, $code) use ($hasDue) {
                    $taken = $g->where('loan_type', 'today')->sum(fn ($r) => abs((float) $r->amount));
                    $paid = $g->where('loan_type', 'old')->sum(fn ($r) => abs((float) $r->amount));
                    $due = $hasDue ? $g->where('loan_type', 'today')->pluck('due_date')->filter()->max() : null;
                    return ['code' => $code, 'balance' => round($taken - $paid, 2), 'due' => $due ? Carbon::parse($due)->toDateString() : null];
                })
                ->filter(fn ($d) => $d['balance'] > 0.004)
                ->sortByDesc('balance')->values();
        } catch (\Throwable $e) {
            Log::warning('Day-end loan summary: ' . $e->getMessage());
        }
        $loanOutstanding = $debtors->sum('balance');
        $overdue = $debtors->filter(fn ($d) => $d['due'] && $d['due'] < $day);

        // Printed bills changed / deleted today
        $edits = $adjustments->where('type', 'updated')->count();
        $deletes = $adjustments->where('type', 'deleted')->count();
        $adjRows = $adjustments->whereIn('type', ['original', 'updated', 'deleted'])->sortBy('created_at')->map(fn ($a) => [
            'type' => $a->type, 'bill' => $a->bill_no, 'customer' => $a->customer_code, 'item' => $a->item_name ?: $a->item_code,
            'weight' => (float) $a->weight, 'price' => (float) $a->price_per_kg,
            'value' => (float) $a->weight * (float) $a->price_per_kg,
            'time' => $a->created_at ? Carbon::parse($a->created_at)->format('H:i') : '',
        ])->values();

        // Plain-language points for decisions
        $insights = [];
        if ($items->isNotEmpty()) {
            $top = $items->first();
            $share = $totalValue > 0 ? $top['value'] / $totalValue * 100 : 0;
            $insights[] = "අද වැඩිම ආදායම ලැබුණේ <b>{$top['name']}</b> වලින් – Rs. " . number_format($top['value'], 2) . ' (මුළු විකුණුම් වලින් ' . number_format($share, 1) . '%).';
        }
        if ($totalValue > 0) {
            $insights[] = 'අද කොමිස් ආදායම Rs. ' . number_format($commission, 2) . ' – විකුණුම් වටිනාකමෙන් ' . number_format($commission / $totalValue * 100, 2) . '%.';
        }
        $net = $commission + $moneyIn - $moneyOut;
        $insights[] = 'කොමිස් + ලැබීම් − ගෙවීම් අනුව අද දින ශුද්ධ මුදල් තත්ත්වය: <b>Rs. ' . number_format($net, 2) . '</b>' . ($net < 0 ? ' (ගෙවීම් ලැබීම් ඉක්මවයි – වියදම් පාලනය කරන්න).' : '.');
        if ($money['loans_given'] > $money['loans_collected']) {
            $insights[] = 'අද ලබා දුන් ණය (Rs. ' . number_format($money['loans_given'], 2) . ') එකතු කළ ණයට (Rs. ' . number_format($money['loans_collected'], 2) . ') වඩා වැඩියි – ණය ශේෂය වැඩි වේ.';
        } elseif ($money['loans_collected'] > 0) {
            $insights[] = 'අද ණය එකතු කිරීම (Rs. ' . number_format($money['loans_collected'], 2) . ') ලබා දුන් ණයට වඩා වැඩියි – හොඳ තත්ත්වයකි.';
        }
        if ($overdue->isNotEmpty()) {
            $insights[] = "ගෙවිය යුතු දිනය පසු වූ ණය කරුවන් <b>{$overdue->count()}</b> දෙනෙක් – Rs. " . number_format($overdue->sum('balance'), 2) . ' – වහාම අය කර ගන්න.';
        }
        if ($unprintedLines > 0) {
            $insights[] = "මුද්‍රණය නොකළ විකුණුම් පේළි <b>{$unprintedLines}</b> ක් තිබුණි – බිල්පත් පරීක්ෂා කරන්න.";
        }
        if ($supplierBillsPending > 0) {
            $insights[] = "ගොවි බිල්පත් මුද්‍රණය නොකළ සැපයුම්කරුවන් <b>{$supplierBillsPending}</b> ක් – ඔවුන්ට ගෙවීම් සකස් කරන්න.";
        }
        if ($edits + $deletes > 0) {
            $insights[] = "මුද්‍රිත බිල්පත් වෙනස් කිරීම් {$edits} ක් සහ මකා දැමීම් {$deletes} ක් – පහත ලැයිස්තුව පරීක්ෂා කරන්න.";
        }

        return [
            'day' => $day,
            'generatedAt' => self::now(),
            'kpis' => [
                'value' => $totalValue, 'weight' => $totalWeight, 'packs' => $totalPacks, 'bills' => $bills,
                'customers' => $customers, 'suppliers' => $suppliers, 'commission' => $commission,
                'supplierPayable' => $supplierPayable, 'lines' => $sales->count(),
            ],
            'money' => $money, 'moneyIn' => $moneyIn, 'moneyOut' => $moneyOut, 'net' => $net,
            'loanOutstanding' => $loanOutstanding, 'debtorCount' => $debtors->count(),
            'debtors' => $debtors->take(15)->all(), 'overdueCount' => $overdue->count(), 'overdueTotal' => $overdue->sum('balance'),
            'items' => $items->all(), 'topCustomers' => $topCustomers->all(), 'suppliers' => $supplierRows->all(),
            'adjustments' => $adjRows->all(), 'edits' => $edits, 'deletes' => $deletes,
            'insights' => $insights,
        ];
    }

    public static function dayEnd(Collection $sales, string $day, Collection $adjustments): void
    {
        // the data is worked out now, before the sales move to history; the email goes after the response
        $data = self::dayEndData($sales, $day, $adjustments);
        self::send('📊 ' . self::shopName() . " – දෛනික ව්‍යාපාර වාර්තාව – {$day}", 'emails.day-end-summary', $data);
    }

    private static function now(): string
    {
        return Carbon::now(LoanSmsService::tz())->format('Y-m-d h:i A');
    }
}
