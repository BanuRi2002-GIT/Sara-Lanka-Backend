<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SupplierCommission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The supplier commission screen. See SupplierCommission::amountFor for how a
 * setting is applied to sales.
 */
class SupplierCommissionController extends Controller
{
    public function index()
    {
        return SupplierCommission::orderBy('supplier_code')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        return DB::transaction(function () use ($data) {
            $commission = SupplierCommission::create($data);

            return response()->json([
                'message' => 'Commission added',
                'commission' => $commission,
                'recalculated_sales' => $this->recalculateOpenSales($commission->supplier_code),
            ], 201);
        });
    }

    public function update(Request $request, SupplierCommission $commission)
    {
        // The code is fixed once created; delete and re-add to change it.
        $request->merge(['supplier_code' => $commission->supplier_code]);
        $data = $this->validated($request, $commission);

        return DB::transaction(function () use ($commission, $data) {
            $commission->fill($data);
            $changed = $commission->commission_type !== $commission->getOriginal('commission_type')
                || (float) $commission->commission_value !== (float) $commission->getOriginal('commission_value');
            $commission->save();

            return response()->json([
                'message' => 'Commission updated',
                'commission' => $commission,
                'recalculated_sales' => $changed ? $this->recalculateOpenSales($commission->supplier_code) : 0,
            ]);
        });
    }

    public function destroy(SupplierCommission $commission)
    {
        return DB::transaction(function () use ($commission) {
            $commission->delete();

            return response()->json([
                'message' => 'Commission deleted',
                'recalculated_sales' => $this->recalculateOpenSales($commission->supplier_code),
            ]);
        });
    }

    /** Sales not yet on a printed supplier bill follow the new commission. */
    private function recalculateOpenSales(string $supplierCode): int
    {
        $ids = Sale::where('supplier_code', $supplierCode)
            ->where(fn ($q) => $q->whereNull('supplier_bill_printed')->orWhere('supplier_bill_printed', '!=', 'Y'))
            ->pluck('id')
            ->all();

        return Sale::recalculateCommissionFor($ids);
    }

    private function validated(Request $request, ?SupplierCommission $commission = null): array
    {
        // Blank optional fields are stored as null.
        $clean = fn ($field) => strtoupper(trim((string) $request->input($field))) ?: null;
        $request->merge([
            'supplier_code' => $clean('supplier_code'),
            'supplier_name' => $clean('supplier_name'),
            'short_key' => $clean('short_key'),
            'commission_type' => $clean('commission_type'),
        ]);

        return $request->validate([
            'supplier_code' => ['required', 'string', 'max:191', Rule::unique('supplier_commissions', 'supplier_code')->ignore($commission?->id)],
            'supplier_name' => 'nullable|string|max:191',
            'short_key' => 'nullable|string|max:10',
            'commission_type' => 'required|in:Q,S',
            'commission_value' => ['required', 'numeric', 'min:0', $request->input('commission_type') === 'S' ? 'max:100' : 'max:999999'],
        ]);
    }
}
