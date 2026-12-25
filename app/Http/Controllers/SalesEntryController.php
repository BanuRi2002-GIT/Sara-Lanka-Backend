<?php

namespace App\Http\Controllers;

use App\Mail\DayEndWeightReportMail;
use App\Models\GrnEntry;
use App\Models\Supplier;
use App\Models\Sale;
use App\Models\Item;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log; // Make sure Log is imported
use App\Models\Salesadjustment;
use App\Models\SalesHistory;
use Carbon\Carbon;
use App\Models\Setting;
use App\Models\CustomersLoan;
use Illuminate\Http\JsonResponse;
use App\Models\SupplierCommission;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Twilio\Rest\Client;
use TextLK\SMS\TextLKSMSMessage;
/* 
    SalesEntryController handles CRUD operations for sales entries,
    including complex logic for commission calculation, price updates,
    and maintaining sales adjustment history.
*/
class SalesEntryController extends Controller
{
    /** Columns GET /sales leaves out: the billing and admin screens never read them. */
    private const LIST_HIDDEN_COLUMNS = [
        'ip_address', 'UniqueCode', 'original_packs', 'original_weight',
        'PerKGPrice', 'PerKGTotal', 'SellingKGTotal',
        'CustomerBillEnteredOn', 'FirstTimeBillPrintedOn', 'BillChangedOn', 'BillReprintAfterchanges',
        'SupplierPackCost', 'SupplierPackLabour', 'commission_amount', 'profit',
        'bag_real_weight', 'is_printed', 'updated_at',
    ];

    /** Validation rules of one bill line, the same for the single and the bulk save. */
    private const SALE_LINE_RULES = [
        'supplier_code' => 'required|string|max:255',
        'customer_code' => 'required|string|max:255',
        'customer_name' => 'nullable|string|max:255',
        'item_code' => 'required|string|exists:items,no',
        'item_name' => 'required|string|max:255',
        'weight' => 'required|numeric',
        'price_per_kg' => 'required|numeric',
        'pack_due' => 'nullable|numeric',
        'total' => 'required|numeric',
        'packs' => 'required|numeric',
        'given_amount' => 'nullable|numeric',
        'bill_no' => 'nullable|string|max:255',
        'bill_printed' => 'nullable|string|in:N,Y',
    ];

    /**
     * A short fingerprint of the sales list that index() returns. The billing screen asks for it
     * every few seconds and downloads the full list only when it changed, so both sidebars follow
     * other computers almost at once without sending the whole list again and again.
     */
    public function version(Request $request): JsonResponse
    {
        $currentUser = auth()->user();
        if (!$currentUser) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $query = Sale::query();
        if ($currentUser->role === 'User') {
            $query->where('UniqueCode', $currentUser->user_id);
        }

        // Any change to a line (also one made without touching updated_at) changes the checksum
        $row = $query->selectRaw("COUNT(*) AS c, MAX(id) AS m, MAX(updated_at) AS u, SUM(CRC32(CONCAT_WS('|', id, customer_code, supplier_code, item_code, weight, price_per_kg, packs, total, bill_printed, bill_no, given_amount, Processed, updated_at))) AS s")
            ->first();

        return response()->json(['version' => md5(json_encode($row))]);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $currentUser = auth()->user();

            if (!$currentUser) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }

            // ✅ Start query
            $query = Sale::query();

            // 🔐 Apply filter ONLY for role = User
            if ($currentUser->role === 'User') {
                $query->where('UniqueCode', $currentUser->user_id);
            }

            // ✅ Execute query AFTER filtering
            $sales = $query->get();

            // Each record is sent once; the billing screen splits them into printed and
            // unprinted itself. Columns no screen uses are left out of the response.
            $sales->makeHidden(self::LIST_HIDDEN_COLUMNS);

            return response()->json(['sales' => $sales]);

        } catch (\Exception $e) {
            Log::error('SalesEntryController@index FAILED', [
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'error' => 'Failed to fetch sales data.'
            ], 500);
        }
    }
    public function create()
    {
        $suppliers = Supplier::all();
        $items = GrnEntry::select('item_name', 'item_code', 'code')
            ->where('is_hidden', 0) // Add the condition here
            ->distinct()
            ->get();
        $entries = GrnEntry::where('is_hidden', 0)->get();

        // Fetch all items with pack_cost to create a lookup array
        $itemsWithPackCost = Item::select('no', 'pack_due')->get();
        $itemPackCosts = [];
        foreach ($itemsWithPackCost as $item) {
            $itemPackCosts[$item->no] = 0; // කුලිය no longer charged
        }

        // Fetch ALL sales records to display
        $sales = Sale::where('Processed', 'N')->get();

        // Add pack_cost to each sale
        foreach ($sales as $sale) {
            $sale->pack_due = $itemPackCosts[$sale->item_code] ?? 0;
        }

        $customers = Customer::all();
        $totalSum = $sales->sum('total'); // Sum will now be for all displayed sales

        $unprocessedSales = Sale::whereIn('Processed', ['Y', 'N']) // Include both processed and unprocessed
            ->get();

        // Add pack_cost to each unprocessed sale
        foreach ($unprocessedSales as $sale) {
            $sale->pack_due = $itemPackCosts[$sale->item_code] ?? 0;
        }

        $salesPrinted = Sale::where('bill_printed', 'Y')
            ->orderBy('created_at', 'desc')
            ->orderBy('bill_no') // Or ->orderBy('created_at') for chronological order
            ->get()
            ->groupBy('customer_code');

        // Add pack_cost to each printed sale
        foreach ($salesPrinted as $customerSales) {
            foreach ($customerSales as $sale) {
                $sale->pack_due = $itemPackCosts[$sale->item_code] ?? 0;
            }
        }

        $totalUnprocessedSum = $unprocessedSales->sum('total');

        $salesNotPrinted = Sale::where('bill_printed', 'N')
            ->orderBy('customer_code')
            ->get()
            ->groupBy('customer_code');

        // Add pack_cost to each not printed sale
        foreach ($salesNotPrinted as $customerSales) {
            foreach ($customerSales as $sale) {
                $sale->pack_due = $itemPackCosts[$sale->item_code] ?? 0;
            }
        }

        $billDate = Setting::value('value');

        // Calculate total for unprocessed sales
        $totalUnprintedSum = Sale::where('bill_printed', 'N')->sum('total');

        $lastDayStartedSetting = Setting::where('key', 'last_day_started_date')->first();
        $lastDayStartedDate = $lastDayStartedSetting ? Carbon::parse($lastDayStartedSetting->value) : null;

        $nextDay = $lastDayStartedDate ? $lastDayStartedDate->addDay() : Carbon::now();

        $codes = Sale::select('code')
            ->distinct()
            ->orderBy('code')
            ->get();

        // Create salesArray with pack_cost for JavaScript
        $salesArray = Sale::all();
        foreach ($salesArray as $sale) {
            $sale->pack_due = $itemPackCosts[$sale->item_code] ?? 0;
        }

        return view('dashboard', compact(
            'suppliers',
            'items',
            'entries',
            'sales',
            'customers',
            'totalSum',
            'unprocessedSales',
            'salesPrinted',
            'totalUnprocessedSum',
            'salesNotPrinted',
            'totalUnprintedSum',
            'nextDay',
            'codes',
            'billDate',
            'salesArray',
            'itemsWithPackCost'
        ));
    }
    public function store(Request $request)
    {
        $validated = $request->validate(self::SALE_LINE_RULES);

        try {
            [$sale, $message] = DB::transaction(fn () => $this->saveSaleLine($validated, $request->ip()));

            return response()->json([
                'success' => true,
                'message' => $message,
                'data' => $sale
            ]);

        } catch (\Exception $e) {
            Log::error('Sales Entry Failed: ' . $e->getMessage());

            return response()->json([
                'error' => 'Failed: ' . $e->getMessage()
            ], 422);
        }
    }

    /**
     * Save many bill lines in one request: {lines: [{client_key, ...same fields as POST /sales}]}.
     *
     * Lines are saved one by one, in the order they were entered, with the rules of the single
     * save; a bad line does not stop the others. The id saved for each client_key is remembered
     * for a day, so a line that is sent again (lost answer, page reload) is never saved twice.
     * Answers with one result per line: {client_key, ok: true, sale} or {client_key, ok: false, error}.
     * `sale` is null when a line that was already saved has been deleted or day-processed since.
     */
    public function bulkStore(Request $request): JsonResponse
    {
        $request->validate([
            'lines' => 'required|array|min:1|max:200',
            'lines.*' => 'required|array',
        ]);

        $userId = auth()->id();

        // The same lines can arrive twice at the same moment (the page sends its queue while
        // closing and again when it reopens), so one user's batches are saved one after another.
        $lockName = "sale-lines:{$userId}:" . substr(md5(DB::getDatabaseName()), 0, 12);
        $locked = DB::selectOne('SELECT GET_LOCK(?, 15) AS ok', [$lockName]);
        if ((int) ($locked->ok ?? 0) !== 1) {
            return response()->json(['error' => 'Another save is still running, please retry.'], 503);
        }

        try {
            $results = [];
            foreach ($request->input('lines') as $line) {
                $results[] = $this->saveQueuedLine($line, $userId, $request->ip());
            }

            return response()->json(['success' => true, 'results' => $results]);
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS ok', [$lockName]);
        }
    }

    /** Validate and save one line of a bulk save, unless its client_key was saved before. */
    private function saveQueuedLine(array $line, $userId, ?string $ipAddress): array
    {
        $clientKey = $line['client_key'] ?? null;

        $validator = Validator::make($line, ['client_key' => 'required|string|max:100'] + self::SALE_LINE_RULES);
        if ($validator->fails()) {
            return ['client_key' => $clientKey, 'ok' => false, 'error' => $validator->errors()->first()];
        }

        $cacheKey = "sale-line:{$userId}:{$clientKey}";
        $savedId = Cache::get($cacheKey);
        if ($savedId) {
            return ['client_key' => $clientKey, 'ok' => true, 'sale' => Sale::find($savedId)];
        }

        try {
            $sale = DB::transaction(function () use ($validator, $ipAddress, $cacheKey) {
                [$sale] = $this->saveSaleLine($validator->validated(), $ipAddress);

                try {
                    Cache::put($cacheKey, $sale->id, now()->addDay());
                } catch (\Throwable $e) {
                    // The line itself is saved, so it must not be reported as failed
                    Log::error('Could not remember saved sale line: ' . $e->getMessage());
                }

                return $sale;
            });

            return ['client_key' => $clientKey, 'ok' => true, 'sale' => $sale];
        } catch (\Exception $e) {
            Cache::forget($cacheKey);
            Log::error('Sales Entry Failed: ' . $e->getMessage());

            return ['client_key' => $clientKey, 'ok' => false, 'error' => 'Failed: ' . $e->getMessage()];
        }
    }

    /**
     * Save one validated bill line (used by the single and the bulk save; run it in a transaction).
     * An unpriced line is added to the customer's open unpriced record for the same item and
     * supplier; any other line becomes a new record. Returns [Sale, message].
     */
    private function saveSaleLine(array $validated, ?string $ipAddress): array
    {
        $item = Item::where('no', $validated['item_code'])->first();
        if (!$item) {
            throw new \Exception('Item not found.');
        }

        // --- CALCULATION LOGIC ---
        $bagWeightPerUnit = (float) ($item->bag_real_price ?? 0);
        $numPacks = (int) $validated['packs'];
        $pricePerKg = (float) $validated['price_per_kg'];

        $totalBagWeight = $bagWeightPerUnit * $numPacks;
        $incomingNetWeight = (float) $validated['weight'] - $totalBagWeight;
        $recalculatedIncomingTotal = $incomingNetWeight * $pricePerKg;

        $billPrinted = $validated['bill_printed'] ?? null;

        $currentEntry = [
            'time' => now('Asia/Colombo')->format('h:i A'),
            'weight' => (float) $validated['weight'],
            'packs' => $numPacks
        ];

        $shouldCheckForUpdate =
            ($billPrinted === null || $billPrinted === 'N') &&
            $pricePerKg == 0;

        if ($shouldCheckForUpdate) {
            $existingSale = Sale::where('customer_code', strtoupper($validated['customer_code']))
                ->where('item_code', $validated['item_code'])
                ->where('supplier_code', $validated['supplier_code'])
                ->where(function ($query) {
                    $query->where('bill_printed', 'N')->orWhereNull('bill_printed');
                })
                ->where('price_per_kg', 0)
                ->where('Processed', 'N')
                ->orderBy('created_at', 'desc')
                ->first();

            if ($existingSale) {
                $newWeight = $existingSale->weight + $incomingNetWeight;
                $newPacks = $existingSale->packs + $numPacks;

                $newTotal = $newWeight * 0;

                $history = $existingSale->breakdown_history;
                if (is_string($history)) {
                    $history = json_decode($history, true);
                }
                if (!is_array($history)) {
                    $history = [
                        [
                            'time' => $existingSale->created_at->format('h:i A'),
                            'weight' => (float) $existingSale->weight,
                            'packs' => (int) $existingSale->packs
                        ]
                    ];
                }

                $history[] = $currentEntry;

                $existingSale->update([
                    'weight' => $newWeight,
                    'packs' => $newPacks,
                    'total' => $newTotal,
                    'SupplierTotal' => 0,
                    'profit' => 0,
                    'breakdown_history' => $history,
                    'bag_real_weight' => $bagWeightPerUnit,
                    'updated_at' => now(),
                ]);

                // A line that was edited before carries a stock code: keep that stock right
                $this->recalculateGrnStock([$existingSale->code]);

                return [$existingSale->fresh(), 'Existing record updated'];
            }
        }

        // ---------- COMMISSION & PROFIT ----------
        $commissionAmount = SupplierCommission::amountFor($validated['supplier_code'], $pricePerKg);

        $customerPackCost = 0; // pack cost (මල්ලක අගය) is no longer charged
        $customerPackLabour = 0; // pack labour (කුලිය) is no longer charged

        $supplierPricePerKg = abs($pricePerKg - $commissionAmount);

        $supplierTotal = $incomingNetWeight * $supplierPricePerKg;
        $profit = $recalculatedIncomingTotal - $supplierTotal;

        $settingDate = Setting::value('value') ?? now()->toDateString();

        // ---------- CREATE NEW SALE ----------
        $sale = Sale::create([
            'supplier_code' => $validated['supplier_code'],
            'customer_code' => strtoupper($validated['customer_code']),
            'customer_name' => $validated['customer_name'] ?? null,
            'item_code' => $validated['item_code'],
            'item_name' => $validated['item_name'],
            'weight' => $incomingNetWeight,
            'price_per_kg' => $pricePerKg,
            'pack_due' => 0,
            'total' => $recalculatedIncomingTotal,
            'packs' => $numPacks,
            'CustomerPackCost' => $customerPackCost,
            'CustomerPackLabour' => $customerPackLabour,
            'SupplierWeight' => $incomingNetWeight,
            'SupplierPricePerKg' => $supplierPricePerKg,
            'SupplierTotal' => $supplierTotal,
            'SupplierPackCost' => $customerPackCost,
            'SupplierPackLabour' => $customerPackLabour,
            'profit' => $profit,
            'breakdown_history' => [$currentEntry],
            'Processed' => 'N',
            'CustomerBillEnteredOn' => now(),
            'UniqueCode' => auth()->user()->user_id,
            'Date' => $settingDate,
            'ip_address' => $ipAddress,
            'given_amount' => $validated['given_amount'] ?? null,
            'bill_printed' => $billPrinted,
            'bill_no' => $validated['bill_no'] ?? null,
            'commission_amount' => $commissionAmount,
            'bag_real_weight' => $bagWeightPerUnit,
        ]);

        return [$sale->fresh(), 'New record created with updated total'];
    }
    public function markAllAsProcessed(Request $request)
    {
        try {
            DB::beginTransaction();

            Sale::where('Processed', 'N')->update([
                'Processed' => 'Y',
                'bill_printed' => DB::raw("IFNULL(bill_printed, 'N')") // Set to 'N' only if currently NULL
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'All sales with Processed = N are now marked as processed, and NULL bill_printed values set to N.'
            ]);

        } catch (\Exception $e) {
            DB::rollBack();

            \Log::error('Error marking all sales as processed: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to mark sales as processed: ' . $e->getMessage()
            ], 500);
        }
    }

    public function markAsPrinted(Request $request)
    {
        $salesIds = $request->input('sales_ids');
        if (empty($salesIds)) {
            return response()->json(['status' => 'error', 'message' => 'No sales IDs provided.'], 400);
        }

        // defer_sms: the page prints first and then calls confirm-print (send SMS) or
        // cancel-print (put the bill back to unprinted). Without it: old behaviour.
        $deferSms = $request->boolean('defer_sms');

        try {

            // 1. ✅ HANDLE BILL NUMBER GENERATION
            $existingBillNo = Sale::whereIn('id', $salesIds)
                ->where('processed', 'Y')
                ->whereNotNull('bill_no')
                ->first()?->bill_no;

            $isNewBillNo = !$existingBillNo;
            $billNoToUse = $existingBillNo ?: $this->generateNewBillNumber();

            $salesRecords = null;
            $previousState = [];

            // 2. ✅ UPDATE SALES RECORDS IN TRANSACTION
            DB::transaction(function () use ($salesIds, $billNoToUse, &$salesRecords, &$previousState) {

                $salesRecords = Sale::whereIn('id', $salesIds)->get();

                foreach ($salesRecords as $sale) {

                    // Remember the state before printing so a cancelled print can be undone
                    $previousState[] = [
                        'id' => $sale->id,
                        'bill_printed' => $sale->bill_printed,
                        // The column is "Processed"; read it whichever way the attribute is keyed
                        'processed' => $sale->getAttribute('Processed') ?? $sale->getAttribute('processed'),
                        'bill_no' => $sale->bill_no,
                        'FirstTimeBillPrintedOn' => $sale->FirstTimeBillPrintedOn,
                        // The column is "BillReprintAfterchanges" (lower-case c)
                        'BillReprintAfterChanges' => $sale->getAttribute('BillReprintAfterchanges') ?? $sale->getAttribute('BillReprintAfterChanges'),
                    ];

                    if ($sale->bill_printed === 'Y') {
                        $sale->BillReprintAfterChanges = now();
                    }

                    $sale->bill_printed = 'Y';
                    $sale->processed = 'Y';
                    $sale->bill_no = $billNoToUse;
                    $sale->FirstTimeBillPrintedOn = $sale->FirstTimeBillPrintedOn ?? now();
                    $sale->save();
                }
            });

            // ✅ FIX: Prepare sales data from actual database records, NOT from request
            $formattedSalesData = [];
            foreach ($salesRecords as $sale) {
                $formattedSalesData[] = [
                    'id' => $sale->id,
                    'item_name' => $sale->item_name,
                    'item_code' => $sale->item_code,
                    'weight' => (float) $sale->weight,
                    'price_per_kg' => (float) $sale->price_per_kg,
                    'packs' => (int) $sale->packs,
                    'supplier_code' => $sale->supplier_code,
                    'customer_code' => $sale->customer_code,
                    'total' => (float) $sale->total,
                    'SupplierTotal' => (float) $sale->SupplierTotal,
                    'SupplierPricePerKg' => (float) $sale->SupplierPricePerKg,
                    'CustomerPackCost' => (float) ($sale->CustomerPackCost ?? 0),
                    'commission_amount' => (float) ($sale->commission_amount ?? 0),
                ];
            }

            // 3. ✅ CREATE PUBLIC BILL LINK WITH ACTUAL SALES DATA
            $token = Str::random(40);
            $baseUrl = env('APP_FRONTEND_URL', 'https://goviraju.lk/DBS_30500/');
            $publicUrl = rtrim($baseUrl, '/') . "/view-bill/" . $token;

            DB::table('bill_links')->insert([
                'token' => $token,
                'bill_no' => $billNoToUse,
                'sales_data' => json_encode($formattedSalesData), // ✅ FIXED: Using actual data from DB
                'loan_amount' => $request->loan_amount ?? 0,
                'customer_name' => $request->customer_name,
                'created_at' => now(),
                'updated_at' => now()
            ]);

            // 4. ✅ RESOLVE TELEPHONE NUMBER
            $customerCode = $request->customer_code
                ?? $request->customer_name
                ?? ($salesRecords->first()->customer_code ?? null);

            $smsContext = [
                'sales_ids' => $salesIds,
                'bill_no' => $billNoToUse,
                'public_url' => $publicUrl,
                'telephone_no' => $request->telephone_no,
                'customer_code' => $customerCode,
            ];

            if ($deferSms) {
                // Kept for 1 hour: enough for the print dialog + the "did it print?" answer
                Cache::put("sales-print:{$token}", [
                    'previous' => $previousState,
                    'bill_no' => $billNoToUse,
                    'is_new_bill_no' => $isNewBillNo,
                    'sms' => $smsContext,
                ], now()->addHour());

                return response()->json([
                    'status' => 'success',
                    'message' => 'Sales marked as printed; waiting for print confirmation.',
                    'bill_no' => $billNoToUse,
                    'bill_link' => $publicUrl,
                    'print_token' => $token,
                ]);
            }

            // 5. ✅ SEND SMS VIA TEXT.LK
            $this->sendCustomerBillSms($smsContext);
            \App\Services\ReportMailer::customerBillCopy($billNoToUse, (float) ($request->loan_amount ?? 0));

            return response()->json([
                'status' => 'success',
                'message' => 'Sales processed and SMS sent via Text.lk!',
                'bill_no' => $billNoToUse,
                'bill_link' => $publicUrl
            ]);

        } catch (\Exception $e) {

            Log::error('markAsPrinted Failed:', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to update records.'
            ], 500);
        }
    }

    /**
     * The bill printed (user answered "yes" after the print dialog): send the SMS.
     */
    public function confirmPrint(Request $request)
    {
        $request->validate(['print_token' => 'required|string']);

        $pending = Cache::pull("sales-print:{$request->print_token}");
        if (!$pending) {
            return response()->json(['status' => 'error', 'message' => 'Print request not found or expired.'], 404);
        }

        $this->sendCustomerBillSms($pending['sms']);
        \App\Services\ReportMailer::customerBillCopy($pending['bill_no']);

        return response()->json(['status' => 'success', 'bill_no' => $pending['bill_no']]);
    }

    /**
     * The bill did not print (user answered "no"): put the records back in the
     * unprinted section, remove the bill link, and free the bill number if possible.
     * Bills that were already printed before (reprints) keep their printed state.
     */
    public function cancelPrint(Request $request)
    {
        $request->validate(['print_token' => 'required|string']);

        $pending = Cache::get("sales-print:{$request->print_token}");
        if (!$pending) {
            return response()->json(['status' => 'error', 'message' => 'Print request not found or expired.'], 404);
        }

        DB::transaction(function () use ($pending, $request) {
            foreach ($pending['previous'] as $prev) {
                $sale = Sale::find($prev['id']);
                if (!$sale) {
                    continue;
                }

                $wasPrinted = $prev['bill_printed'] === 'Y';
                $sale->bill_printed = $wasPrinted ? 'Y' : 'N'; // new or unprinted -> unprinted section
                $sale->processed = $wasPrinted ? ($prev['processed'] ?? 'Y') : 'Y';
                $sale->bill_no = $prev['bill_no'];
                $sale->FirstTimeBillPrintedOn = $prev['FirstTimeBillPrintedOn'];
                $sale->BillReprintAfterChanges = $prev['BillReprintAfterChanges'];
                $sale->save();
            }

            DB::table('bill_links')->where('token', $request->print_token)->delete();

            // Give the bill number back if nothing has used a later number since
            if ($pending['is_new_bill_no']) {
                $counter = \App\Models\BillNumber::lockForUpdate()->first();
                if ($counter && (string) $counter->last_bill_no === (string) $pending['bill_no']) {
                    $counter->last_bill_no -= 1;
                    $counter->save();
                }
            }
        });

        Cache::forget("sales-print:{$request->print_token}");

        return response()->json(['status' => 'success', 'message' => 'Bill moved back to unprinted.']);
    }

    /**
     * Customer bill SMS (Text.lk) with item summary, bill total and public bill link.
     */
    private function sendCustomerBillSms(array $context): void
    {
        $salesIds = $context['sales_ids'];
        $billNoToUse = $context['bill_no'];
        $publicUrl = $context['public_url'];
        $customerCode = $context['customer_code'];

        // ✅ RESOLVE TELEPHONE NUMBER
        $to = $context['telephone_no'];

        if (empty($to) && !empty($customerCode)) {

            $customer = Customer::where('short_name', $customerCode)->first();

            if ($customer) {
                $to = $customer->telephone_no;
            }
        }

        if (empty($to)) {
            return;
        }

        // text.lk details from the SMS settings screen (or, until saved there, .env)
        if (app(\App\Services\LoanSmsService::class)->apiKey() === '') {
            Log::warning("Text.lk API key not set (SMS settings or .env), customer bill SMS not sent", ['bill_no' => $billNoToUse]);
            return;
        }

        // ✅ GENERATE ITEM SUMMARY + BILL FINAL TOTAL
        $itemsForSummary = Sale::whereIn('id', $salesIds)->get();

        // ✅ Bill Final Total (total + CustomerPackCost)
        $billFinalTotal = $itemsForSummary->sum(function ($item) {
            return (float) $item->weight * (float) $item->price_per_kg;
        });

        // ✅ Group summary
        $summaryString = $itemsForSummary->groupBy('item_code')->map(function ($group) {

            $itemName = $group->first()->item_name;
            $itemCode = $group->first()->item_code;
            $totalWeight = $group->sum('weight');
            $totalPacks = $group->sum('packs');

            return "{$itemName}({$itemCode})={$totalWeight}/{$totalPacks}";
        })->implode("\n");

        // The message is built now; only the sending waits until the response has gone back
        // ✅ Clean number: remove +, spaces, dashes
        $to = preg_replace('/[^0-9]/', '', $to);

        // ✅ Convert 07XXXXXXXX -> 947XXXXXXXX
        if (str_starts_with($to, '0')) {
            $to = '94' . substr($to, 1);
        }

        // ✅ UPDATED MESSAGE BODY WITH BILL FINAL TOTAL
        $messageBody =
            "Customer Bill,\n" .
            "Hello {$customerCode},\n" .
            "Bill #{$billNoToUse} Summary:\n" .
            "{$summaryString}\n" .
            "Bill Final Total: " . number_format($billFinalTotal, 2) . "\n" .
            "View: {$publicUrl}";

        $this->sendSmsAfterResponse($to, $messageBody, 'Customer bill SMS');
    }

    /**
     * Send a Text.lk SMS after the response has gone back to the browser, so the cashier
     * never waits for the SMS gateway. Failures are logged.
     */
    private function sendSmsAfterResponse(string $to, string $message, string $label): void
    {
        app()->terminating(function () use ($to, $message, $label) {
            try {
                $sent = (new TextLKSMSMessage())
                    ->recipient($to)
                    ->message($message)
                    ->senderId(app(\App\Services\LoanSmsService::class)->senderId() ?: 'TextLKDemo')
                    ->apiKey(app(\App\Services\LoanSmsService::class)->apiKey())
                    ->send();

                if (!$sent) {
                    Log::error("{$label} failed to send to: {$to}");
                }
            } catch (\Throwable $e) {
                Log::error("{$label} failed to send to {$to}: " . $e->getMessage());
            }
        });
    }

    private function generateNewBillNumber()
    {
        return \DB::transaction(function () {
            $bill = \App\Models\BillNumber::lockForUpdate()->first();
            if (!$bill) {
                $bill = \App\Models\BillNumber::create(['last_bill_no' => 999]);
            }
            $bill->last_bill_no += 1;
            $bill->save();
            return $bill->last_bill_no;
        });
    }

    public function update(Request $request, Sale $sale)
    {
        // --- 1. Validation ---
        $validatedData = $request->validate([
            'customer_code' => 'required|string|max:255',
            'customer_name' => 'nullable|string|max:255',
            'supplier_code' => 'nullable|string|max:255',
            'item_code' => 'required|string|max:255',
            'item_name' => 'required|string|max:255',
            'weight' => 'required|numeric|min:0',
            'price_per_kg' => 'required|numeric|min:0',
            'pack_due' => 'nullable|numeric|min:0',
            'total' => 'required|numeric|min:0',
            'packs' => 'required|integer|min:0',
            'given_amount' => 'nullable|numeric|min:0',
            'bill_no' => 'nullable|string|max:255',
            'bill_printed' => 'nullable|string|in:N,Y',
            'update_related_price' => 'nullable|boolean',
        ]);

        DB::beginTransaction();
        $affectedSales = [];

        // ⭐ Capture original data BEFORE any updates
        $originalData = $sale->toArray();

        try {
            $settingDate = Setting::value('value');
            $formattedDate = \Carbon\Carbon::parse($settingDate)->format('Y-m-d');

            $newPricePerKg = $validatedData['price_per_kg'];

            // --- 2. Fetch Fresh Item Data ---
            $item = Item::where('no', $validatedData['item_code'])->first();
            if (!$item) {
                throw new \Exception('Item not found for calculation.');
            }

            $newBagPrice = 0.0; // pack cost / කුලිය are no longer charged

            // --- 3. Commission of the supplier ---
            $commissionAmount = SupplierCommission::amountFor(
                $validatedData['supplier_code'] ?? $sale->supplier_code,
                $newPricePerKg
            );

            // --- 4. Main Record Calculations ---
            $supplierPricePerKg = abs($newPricePerKg - $commissionAmount);
            $newSupplierTotal = $validatedData['weight'] * $supplierPricePerKg;
            $newTotal = ($validatedData['weight'] * $newPricePerKg) + ($validatedData['packs'] * $newBagPrice);
            $newProfit = $newTotal - $newSupplierTotal;

            // --- 5. Track Original for Adjustment Logs (Only if Printed) ---
            if ($originalData['bill_printed'] === 'Y') {
                Salesadjustment::create([
                    'customer_code' => $originalData['customer_code'],
                    'supplier_code' => $originalData['supplier_code'] ?? null,
                    'code' => $originalData['item_code'],
                    'item_code' => $originalData['item_code'],
                    'item_name' => $originalData['item_name'],
                    'weight' => $originalData['weight'],
                    'price_per_kg' => $originalData['price_per_kg'],
                    'pack_due' => $originalData['pack_due'] ?? 0,
                    'total' => $originalData['total'],
                    'packs' => $originalData['packs'],
                    'bill_no' => $originalData['bill_no'],
                    'user_id' => 'c11',
                    'type' => 'original',
                    'original_created_at' => \Carbon\Carbon::parse($sale->Date)
                        ->setTimeFrom(\Carbon\Carbon::parse($sale->created_at))
                        ->format('Y-m-d H:i:s'),
                    'original_updated_at' => $sale->updated_at,
                    'Date' => $formattedDate,
                ]);
            }

            // --- 6. Update Main Sale Record ---
            $sale->update([
                'customer_code' => $validatedData['customer_code'],
                'customer_name' => $validatedData['customer_name'] ?? $sale->customer_name,
                'code' => $validatedData['item_code'],
                'supplier_code' => $validatedData['supplier_code'] ?? $sale->supplier_code,
                'item_code' => $validatedData['item_code'],
                'item_name' => $validatedData['item_name'],
                'weight' => $validatedData['weight'],
                'packs' => $validatedData['packs'],
                'price_per_kg' => $newPricePerKg,
                'commission_amount' => $commissionAmount,
                'SupplierPricePerKg' => $supplierPricePerKg,
                'SupplierTotal' => $newSupplierTotal,
                'pack_due' => $newBagPrice,
                'CustomerPackLabour' => $newBagPrice,
                'CustomerPackCost' => $newBagPrice,
                'total' => $newTotal,
                'profit' => $newProfit,
                'given_amount' => $validatedData['given_amount'] ?? $sale->given_amount,
                'bill_no' => $validatedData['bill_no'] ?? $sale->bill_no,
                'bill_printed' => $validatedData['bill_printed'] ?? $sale->bill_printed,
                'updated' => 'Y',
                'BillChangedOn' => now(),
            ]);

            // --- 7. Bulk Update Logic ---
            if ($request->input('update_related_price') === true) {
                $customerCode = $validatedData['customer_code'];
                $itemCode = $validatedData['item_code'];
                $supplierCode = $validatedData['supplier_code'] ?? $sale->supplier_code;

                $updateQuery = Sale::where('customer_code', $customerCode)
                    ->where('item_code', $itemCode)
                    ->where('supplier_code', $supplierCode)
                    ->where('id', '!=', $sale->id);

                if ($sale->bill_printed === 'Y' && $sale->bill_no) {
                    $updateQuery->where('bill_printed', 'Y')->where('bill_no', $sale->bill_no);
                } else {
                    $updateQuery->where(function ($query) {
                        $query->where('bill_printed', 'N')->orWhereNull('bill_printed');
                    });
                }

                $updateQuery->update([
                    'item_code' => $itemCode,
                    'item_name' => $validatedData['item_name'],
                    'price_per_kg' => $newPricePerKg,
                    'commission_amount' => $commissionAmount,
                    'SupplierPricePerKg' => $supplierPricePerKg,
                    'pack_due' => $newBagPrice,
                    'CustomerPackLabour' => $newBagPrice,
                    'CustomerPackCost' => $newBagPrice,
                    'total' => DB::raw("weight * $newPricePerKg + packs * $newBagPrice"),
                    'SupplierTotal' => DB::raw("weight * $supplierPricePerKg"),
                    'profit' => DB::raw("(weight * $newPricePerKg + packs * $newBagPrice) - (weight * $supplierPricePerKg)"),
                    'updated' => 'Y',
                ]);

                $affectedSales = Sale::where('customer_code', $customerCode)
                    ->where('item_code', $itemCode)
                    ->where('supplier_code', $supplierCode);

                if ($sale->bill_printed === 'Y' && $sale->bill_no) {
                    $affectedSales->where('bill_printed', 'Y')->where('bill_no', $sale->bill_no);
                } else {
                    $affectedSales->where(function ($query) {
                        $query->where('bill_printed', 'N')->orWhereNull('bill_printed');
                    });
                }
                $affectedSales = $affectedSales->get();
            } else {
                $affectedSales = collect([$sale->fresh()]);
            }

            // --- 8. Finalize Adjustments & Stock ---
            // The edit can move the sale to another stock code: recalculate the old and the new one
            $this->recalculateGrnStock([$originalData['code'] ?? null, $sale->code]);

            if ($originalData['bill_printed'] === 'Y') {
                $newData = $sale->fresh();
                Salesadjustment::create([
                    'customer_code' => $newData['customer_code'],
                    'supplier_code' => $newData['supplier_code'] ?? null,
                    'code' => $newData['item_code'],
                    'item_code' => $newData['item_code'],
                    'item_name' => $newData['item_name'],
                    'weight' => $newData['weight'],
                    'price_per_kg' => $newData['price_per_kg'],
                    'pack_due' => $newData['pack_due'] ?? 0,
                    'total' => $newData['total'],
                    'packs' => $newData['packs'],
                    'bill_no' => $newData['bill_no'],
                    'user_id' => 'c11',
                    'type' => 'updated',
                    'original_created_at' => \Carbon\Carbon::parse($sale->Date)
                        ->setTimeFrom(\Carbon\Carbon::parse($sale->created_at))
                        ->format('Y-m-d H:i:s'),
                    'original_updated_at' => $sale->updated_at,
                    'Date' => $formattedDate,
                ]);
            }

            DB::commit();

            // Printed bill edited: email alert (Sinhala) with the old and the new line
            if ($originalData['bill_printed'] === 'Y') {
                \App\Services\ReportMailer::billAdjustment($originalData, $sale->fresh()->toArray());
            }

            // --- 9. SEND DETAILED UPDATE NOTIFICATION SMS ---
            try {
                $adminPhone = '94702758908';
                $now = now()->format('Y-m-d H:i');

                // Generate detailed Old vs New rows
                $oldRow = "OLD: {$originalData['item_code']}, Wt:{$originalData['weight']}, Pk:{$originalData['packs']}, Pr:{$originalData['price_per_kg']}, Tot:{$originalData['total']}";
                $newRow = "NEW: {$sale->item_code}, Wt:{$sale->weight}, Pk:{$sale->packs}, Pr:{$sale->price_per_kg}, Tot:{$sale->total}";

                $messageBody = "⚠️ SALE UPDATED\n" .
                    "Time: {$now}\n" .
                    "Cust: {$sale->customer_code}\n" .
                    "{$oldRow}\n" .
                    "{$newRow}\n" .
                    "Bill: " . ($sale->bill_no ?? 'N/A');

                $this->sendSmsAfterResponse($adminPhone, $messageBody, 'Sale update SMS');

            } catch (\Exception $smsEx) {
                Log::error("Update SMS Failed: " . $smsEx->getMessage());
            }

            return response()->json(['success' => true, 'sales' => $affectedSales->toArray()]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to update sales record: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
    public function destroy(Sale $sale)
    {
        try {
            // 1. Get setting date safely
            $settingDate = Setting::value('value') ?? now();
            $formattedDate = Carbon::parse($settingDate)->format('Y-m-d');

            // Check if the bill was printed to handle adjustments and SMS
            if ($sale->bill_printed === 'Y') {

                // --- A. Log to Salesadjustment Table ---
                $adjustmentData = [
                    'customer_code' => $sale->customer_code,
                    'supplier_code' => $sale->supplier_code,
                    'code' => $sale->item_code,
                    'item_code' => $sale->item_code,
                    'item_name' => $sale->item_name,
                    'weight' => $sale->weight,
                    'price_per_kg' => $sale->price_per_kg,
                    'total' => $sale->total,
                    'packs' => $sale->packs,
                    'bill_no' => $sale->bill_no,
                    'original_created_at' => $sale->created_at,
                    'Date' => $formattedDate,
                ];

                Salesadjustment::create($adjustmentData + ['type' => 'original']);
                Salesadjustment::create($adjustmentData + ['type' => 'deleted']);

                // Printed bill line deleted: email alert (Sinhala)
                \App\Services\ReportMailer::billAdjustment($sale->toArray(), null);

                // --- B. Send Deleted Notification SMS ---
                try {
                    $adminPhone = '94702758908';
                    $now = now()->format('Y-m-d H:i');

                    $messageBody = "❌ PRINTED SALE DELETED\n" .
                        "Time: {$now}\n" .
                        "Bill: " . ($sale->bill_no ?? 'N/A') . "\n" .
                        "Cust: {$sale->customer_code}\n" .
                        "Item: {$sale->item_code}\n" .
                        "Wt: {$sale->weight}, Pk: {$sale->packs}\n" .
                        "Price: {$sale->price_per_kg}, Tot: {$sale->total}";

                    $this->sendSmsAfterResponse($adminPhone, $messageBody, 'Sale deletion SMS');

                } catch (\Exception $smsEx) {
                    // We catch SMS errors separately so the DB deletion still happens
                    Log::error("Deletion SMS Failed: " . $smsEx->getMessage());
                }
            }

            // 2. Perform actual deletion and update stock
            $saleCode = $sale->code;
            $sale->delete();
            $this->recalculateGrnStock([$saleCode]);

            return response()->json([
                'success' => true,
                'message' => 'Sales record deleted successfully.'
            ]);

        } catch (\Exception $e) {
            Log::error('Error deleting sale', [
                'sale_id' => $sale->id ?? null,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'An error occurred while deleting the sale.',
                'error' => $e->getMessage(),
            ], 500);
        }
    }


    /** Recalculate the remaining stock of every GRN code (manual /update-grn-stock route only). */
    public function updateGrnRemainingStock(): void
    {
        $this->recalculateGrnStock(GrnEntry::query()->distinct()->pluck('code')->all());
    }

    /**
     * Recalculate the remaining stock of the given GRN codes only:
     * remaining = original - sold (sales + sales history) - wasted, never below 0.
     * Sales without a code (new lines) belong to no GRN, so there is nothing to do for them.
     */
    private function recalculateGrnStock(array $codes): void
    {
        $codes = array_unique(array_filter(array_map('strval', $codes), fn ($code) => $code !== ''));

        foreach ($codes as $code) {
            // The first condition uses the index, the second keeps the match exact (case-sensitive)
            $forCode = fn ($query) => $query->where('code', $code)->whereRaw('BINARY `code` = ?', [$code]);

            $entries = $forCode(GrnEntry::query())->get();
            if ($entries->isEmpty()) {
                continue;
            }

            $remainingPacks = $entries->sum('original_packs') - $entries->sum('wasted_packs');
            $remainingWeight = $entries->sum('original_weight') - $entries->sum('wasted_weight');

            foreach ([Sale::query(), SalesHistory::query()] as $query) {
                $sold = $forCode($query)->toBase()->selectRaw('SUM(packs) AS packs, SUM(weight) AS weight')->first();
                $remainingPacks -= (float) $sold->packs;
                $remainingWeight -= (float) $sold->weight;
            }

            foreach ($entries as $grnEntry) {
                $grnEntry->packs = max($remainingPacks, 0);
                $grnEntry->weight = max($remainingWeight, 0);
                $grnEntry->save();
            }
        }
    }


    public function saveAsUnprinted(Request $request)
    {

        $validated = $request->validate([
            'sale_ids' => 'required|array',
            'sale_ids.*' => 'integer|exists:sales,id', // Check that each ID exists
        ]);

        if (!empty($validated['sale_ids'])) {
            Sale::whereIn('id', $validated['sale_ids'])->update(['is_printed' => 0]);
        }

        return response()->json(['success' => true]);
    }

    public function getUnprintedSales($customer_code)
    {
        $sales = Sale::where('customer_code', $customer_code)
            ->where('bill_printed', 'N')
            ->get();

        // Return the sales records as a JSON response
        return response()->json($sales);
    }
    public function getAllSalesData()
    {
        try {
            // Fetch all sales records from the database
            $allSales = Sale::all();

            // Return the sales records as a JSON response
            return response()->json($allSales);

        } catch (\Exception $e) {
            // Log the full error for server-side debugging
            Log::error('Failed to retrieve sales data: ' . $e->getMessage(), [
                'exception_file' => $e->getFile(),
                'exception_line' => $e->getLine(),
                'exception_trace' => $e->getTraceAsString(),
            ]);

            // Return a detailed error response to the client
            return response()->json([
                'error' => 'Failed to retrieve sales data.',
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }
    }
    public function getAllSales()
    {
        $sales = Sale::all(); // or your logic
        return response()->json(['sales' => $sales]);
    }

    public function getLoanAmount(Request $request)
    {
        // Validate the request to ensure a customer_short_name is present.
        $request->validate(['customer_short_name' => 'required|string']);

        $code = strtoupper(trim((string) $request->input('customer_short_name')));
        $customer = \App\Models\Customer::where('short_name', $code)->first();

        // Same rule as the loans page / ආදායම/වියදම / SMS: loans taken − paid back (positive = owes)
        $t = \App\Services\LoanSmsService::customerLoanTotals($customer, $code);

        return response()->json(['total_loan_amount' => $t['balance']]);
    }


    public function updateGivenAmount(Request $request, Sale $sale)
    {
        $validated = $request->validate([
            'given_amount' => 'required|numeric|min:0',
            // Validate that credit_transaction is either Y or N
            'credit_transaction' => 'sometimes|string|in:Y,N',
        ]);

        // 🔹 Update the sale with both the amount and the credit flag
        $sale->update([
            'given_amount' => $validated['given_amount'],
            // Fallback to 'N' if the frontend doesn't send it for some reason
            'credit_transaction' => $request->get('credit_transaction', 'N'),
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Given amount and credit status updated successfully',
            'sale' => $sale->fresh() // .fresh() ensures you return the latest DB state
        ]);
    }
    public function processDay(Request $request)
    {

        // ✅ Use selected date from frontend
        $processLogDate = $request->input('date') ?? now()->toDateString();

        // ✅ Get last stored date from settings.value (ONLY for adjustments)
        $lastSetting = \App\Models\Setting::where('key', 'last_day_started_date')->first();
        $adjustmentDate = $lastSetting ? $lastSetting->value : $processLogDate;

        // 1️⃣ Fetch Current Sales
        $allSales = Sale::all();
        $totalRecordsToMove = $allSales->count();

        if ($totalRecordsToMove === 0) {
            return response()->json([
                'success' => false,
                'message' => "Sales table is empty."
            ], 404);
        }

        // 2️⃣ Fetch Adjustments using PREVIOUS stored date
        $adjustments = Salesadjustment::whereDate('Date', $adjustmentDate)
            ->orderBy('created_at', 'desc')
            ->get();

        // advance_created_date is a text column that can hold non-date values,
        // so match the date prefix instead of DATE() which errors in strict mode
        Supplier::where('advance_created_date', 'like', $processLogDate . '%')
            ->update([
                'advance_amount' => 0,
                'advance_created_date' => null
            ]);

        // 3️⃣ Summarize Sales
        $summarizedSales = Sale::selectRaw("
        item_code, item_name,
        SUM(packs) AS packs,
        SUM(weight) AS weight,
        SUM(total) AS total
    ")
            ->groupBy('item_code', 'item_name')
            ->orderBy('item_name', 'asc')
            ->get();

        // Add pack_due
        $summarizedSales = $summarizedSales->map(function ($sale) {
            $item = \App\Models\Item::where('no', $sale->item_code)->first();
            $sale->pack_due = 0;
            return $sale;
        });

        // 4️⃣ Group Sales by Customer → Bill
        $groupedSales = $allSales->groupBy('customer_code')->map(function ($customerSales) {
            return $customerSales->groupBy('bill_no');
        });

        // 5️⃣ Supplier Report
        $supplierReport = \App\Models\Sale::select([
            'supplier_code',
            'customer_code',
            'item_code',
            'item_name',
            'SupplierWeight',
            'SupplierPricePerKg',
            'SupplierTotal',
            'SupplierPackCost',
            'SupplierPackLabour',
            'profit',
            'supplier_bill_printed',
            'supplier_bill_no',
            'Date'
        ])
            ->orderBy('Date', 'desc')
            ->get()
            ->groupBy('supplier_code');

        // Totals
        $totals = $summarizedSales->reduce(function ($acc, $sale) {
            $acc['total_weight'] += (float) $sale->weight;
            $acc['total_net_total'] += ((float) $sale->total - ((float) $sale->packs * (float) $sale->pack_due));
            return $acc;
        }, [
            'total_weight' => 0.0,
            'total_net_total' => 0.0
        ]);

        // Email Data
        $reportData = [
            'processLogDate' => $processLogDate,
            'adjustmentDate' => $adjustmentDate,
            'totalRecordsMoved' => $totalRecordsToMove,
            'sales' => $summarizedSales,
            'raw_sales' => $allSales,
            'grouped_sales' => $groupedSales,
            'adjustments' => $adjustments,
            'supplier_report' => $supplierReport,
            'totals' => $totals,
        ];

        \DB::beginTransaction();

        try {

            // Move Sales → SalesHistory
            $historyData = [];
            $allowedColumns = (new \App\Models\Sale())->getFillable();

            foreach ($allSales as $sale) {
                $data = $sale->only($allowedColumns);
                unset($data['id']);
                $data['bag_real_weight'] = $sale->bag_real_weight ?? 0;

                foreach ($data as $key => $value) {
                    if (is_array($value)) {
                        $data[$key] = json_encode($value);
                    }
                }

                $historyData[] = $data;
            }

            \App\Models\SalesHistory::insert($historyData);
            \App\Models\Sale::query()->delete();

            // ✅ SAVE SELECTED DATE TO SETTINGS
            \App\Models\Setting::updateOrCreate(
                ['key' => 'last_day_started_date'],
                ['value' => $processLogDate]
            );

            \DB::commit();

            // Day-end business report email (worked out now from the day's sales, sent after the response)
            try {
                $reportDay = optional($allSales->first())->Date
                    ? \Carbon\Carbon::parse($allSales->first()->Date)->toDateString()
                    : $processLogDate;
                \App\Services\ReportMailer::dayEnd($allSales, $reportDay, $adjustments);
            } catch (\Throwable $e) {
                \Log::error("Day-end report email: " . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => "Process complete. Reports emailed.",
                'adjustment_date_used' => $adjustmentDate,
                'saved_date' => $processLogDate
            ]);

        } catch (\Exception $e) {
            \DB::rollBack();

            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    public function viewPublicBill($token)
    {
        $bill = DB::table('bill_links')->where('token', $token)->first();

        if (!$bill) {
            return response()->json(['message' => 'Bill not found'], 404);
        }

        return response()->json($bill);
    }
    public function bulkUpdateSupplier(Request $request)
    {
        try {
            $validated = $request->validate([
                'sale_ids' => 'required|array',
                'sale_ids.*' => 'exists:sales,id',
                'supplier_code' => 'required|string|max:255'
            ]);

            $updatedSales = [];
            foreach ($validated['sale_ids'] as $saleId) {
                $sale = Sale::find($saleId);
                $sale->supplier_code = strtoupper($validated['supplier_code']);
                $sale->save();
                $updatedSales[] = $sale;
            }

            return response()->json([
                'success' => true,
                'sales' => $updatedSales,
                'message' => count($updatedSales) . ' records updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    public function bulkUpdateCustomer(Request $request)
    {
        try {
            $validated = $request->validate([
                'sale_ids' => 'required|array',
                'sale_ids.*' => 'exists:sales,id',
                'customer_code' => 'required|string|max:255'
            ]);

            $updatedSales = [];
            foreach ($validated['sale_ids'] as $saleId) {
                $sale = Sale::find($saleId);
                $sale->customer_code = strtoupper($validated['customer_code']);
                $sale->save();
                $updatedSales[] = $sale;
            }

            return response()->json([
                'success' => true,
                'sales' => $updatedSales,
                'message' => count($updatedSales) . ' records updated successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }
    public function getAllSales2()
    {
        try {
            $currentUser = auth()->user();

            if (!$currentUser) {
                return response()->json(['error' => 'Unauthorized'], 401);
            }

            $query = Sale::query();

            // Filter by user role if needed
            if ($currentUser->role === 'User') {
                $query->where('UniqueCode', $currentUser->user_id);
            }

            $allSales = $query->orderBy('created_at', 'desc')->get();

            return response()->json([
                'success' => true,
                'sales' => $allSales,
                'count' => $allSales->count()
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to fetch all sales: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'error' => 'Failed to fetch sales data.',
                'message' => $e->getMessage()
            ], 500);
        }
    }


}