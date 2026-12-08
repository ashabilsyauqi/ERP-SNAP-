<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Material;
use App\Models\MaterialWholesalePrice;
use App\Models\Transaction;
use App\Models\TransactionDetail;
use App\Models\TransactionPayment;
use App\Models\CashTransaction;
use App\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;

class PosController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $isOwnerOrSuper = $user->isOwner() || $user->isSuperAdmin();

        if (!$isOwnerOrSuper) {
            $branchId = $user->branch_id;
        } else {
            if (request()->has('branch_id') && request('branch_id') !== 'all') {
                $branchId = request('branch_id');
                session(['selected_branch_id' => $branchId]);
            } elseif (session('selected_branch_id') && session('selected_branch_id') !== 'all') {
                $branchId = session('selected_branch_id');
            } else {
                $branchId = $user->branch_id;
            }
        }
        if (!$branchId) {
            $branchId = \App\Models\Branch::first()->id ?? 1;
        }

        // Load all materials for this branch (excluding Tinta OPEX)
        $materials = Material::with(['wholesalePrices', 'rolls', 'parentMaterial'])
            ->where('branch_id', $branchId)
            ->where('material_name', 'not like', '%tinta%')
            ->get()
            ->map(function($m) {
                if (empty($m->category)) {
                    $m->category = 'Lainnya';
                }
                if ($m->parent_material_id && $m->parentMaterial) {
                    $m->stock_qty = $m->parentMaterial->stock_qty;
                }
                return $m;
            })
            ->sortBy(['category', 'material_name'])
            ->values();

        $categories = $materials->pluck('category')->unique()->values();

        $customers = collect();
        if (Schema::hasTable('customers')) {
            $customers = \App\Models\Customer::where(function($q) use ($branchId) {
                    $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                })
                ->orderBy('name', 'asc')
                ->get(['id', 'name', 'phone', 'email']);
        }

        $branches = \App\Models\Branch::all();

        return view('pos.index', compact('materials', 'categories', 'customers', 'branches'));
    }

    public function checkout(Request $request)
    {
        $isDraft = (auth()->user()->isOperator() && !auth()->user()->isSuperAdmin()) || $request->boolean('is_draft');

        $request->validate([
            'items' => 'required|array|min:1',
            'items.*.material_id' => 'nullable|integer',
            'items.*.material_name_or_type' => 'required|string',
            'items.*.requested_size' => 'nullable|numeric|min:0',
            'items.*.width_m' => 'nullable|numeric|min:0',
            'items.*.length_m' => 'nullable|numeric|min:0',
            'items.*.fixed_length_m' => 'nullable|numeric|min:0',
            'items.*.custom_width_cm' => 'nullable|numeric|min:0',
            'items.*.area_m2' => 'nullable|numeric|min:0',
            'items.*.billable_area_m2' => 'nullable|numeric|min:0',
            'items.*.is_custom_banner' => 'nullable|boolean',
            'items.*.custom_unit_price' => 'nullable|numeric|min:0',
            'items.*.eyelet_count' => 'nullable|integer|min:0',
            'items.*.extra_eyelet_cost' => 'nullable|numeric|min:0',
            'items.*.finishing' => 'nullable|string|max:100',
            'items.*.dimension_text' => 'nullable|string|max:100',
            'items.*.material_roll_id' => 'nullable|integer',
            'items.*.cut_length_m' => 'nullable|numeric|min:0',
            'items.*.roll_width_snapshot' => 'nullable|numeric|min:0',
            'items.*.offcut_width_cm' => 'nullable|integer',
            'items.*.qty' => 'required|integer|min:1',
            'items.*.is_vendor_job' => 'nullable|boolean',
            'items.*.vendor_name' => 'nullable|string|max:150',
            'items.*.vendor_cost' => 'nullable|numeric|min:0',
            'items.*.shipping_cost' => 'nullable|numeric|min:0',
            'items.*.vendor_notes' => 'nullable|string',
            'payment_method' => $isDraft ? 'nullable|string' : 'required|string|in:Cash,Transfer,QRIS',
            'is_dp' => 'nullable|boolean',
            'dp_amount' => 'nullable|numeric|min:0',
            'discount_amount' => 'nullable|numeric|min:0',
            'negotiation_notes' => 'nullable|string|max:255',
            'fulfillment_branch_id' => 'nullable|integer|exists:branches,id',
            'is_cross_branch' => 'nullable|boolean',
            'customer_id' => 'nullable|exists:customers,id',
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:50',
            'customer_email' => 'nullable|email|max:100',
            'due_date' => 'nullable|date',
            'production_notes' => 'nullable|string',
            'is_draft' => 'nullable|boolean',
            'draft_id' => 'nullable|integer|exists:transactions,id',
        ]);

        try {
            DB::beginTransaction();

            $accumulatedPrice = 0;
            $totalHpp = 0;

            $isDp = $request->boolean('is_dp');
            $requestedDp = $isDp ? (float) $request->input('dp_amount', 0) : 0;

            // Resolve or Auto-Create Customer Record
            $customerId = $request->input('customer_id');
            $customerName = trim($request->input('customer_name', ''));
            $customerPhone = trim($request->input('customer_phone', ''));
            $customerEmail = trim($request->input('customer_email', ''));

            if (Schema::hasTable('customers')) {
                if (!empty($customerId)) {
                    $custObj = \App\Models\Customer::find($customerId);
                    if ($custObj) {
                        $customerName = $custObj->name;
                        if (empty($customerPhone)) $customerPhone = $custObj->phone;
                        if (empty($customerEmail)) $customerEmail = $custObj->email;
                    }
                } elseif (!empty($customerName)) {
                    // Search if customer already exists by exact name in current branch / global
                    $custObj = \App\Models\Customer::where('name', $customerName)
                        ->where(function($b) {
                            $b->where('branch_id', auth()->user()->branch_id)->orWhereNull('branch_id');
                        })
                        ->first();

                    if (!$custObj) {
                        $custObj = \App\Models\Customer::create([
                            'branch_id' => auth()->user()->branch_id,
                            'name' => $customerName,
                            'phone' => $customerPhone ?: null,
                            'email' => $customerEmail ?: null,
                        ]);
                    }
                    $customerId = $custObj->id;
                }
            }

            $checkoutBranchId = auth()->user()->branch_id;
            if ((auth()->user()->isOwner() || auth()->user()->isSuperAdmin()) && session('selected_branch_id') && session('selected_branch_id') !== 'all') {
                $checkoutBranchId = session('selected_branch_id');
            }
            if (!$checkoutBranchId) {
                $checkoutBranchId = \App\Models\Branch::first()->id ?? 1;
            }

            $draftId = $request->input('draft_id');
            if ($draftId) {
                $transaction = Transaction::where('id', $draftId)->first();
                if (!$transaction) {
                    throw new \Exception("Draft pesanan dengan ID #{$draftId} tidak ditemukan.");
                }
                if ($transaction->order_status !== 'draft') {
                    throw new \Exception("Pesanan #{$transaction->invoice_number} sudah bukan berstatus draft dan tidak dapat diedit melalui antrean draft.");
                }

                $transaction->branch_id = $checkoutBranchId;
                $transaction->customer_id = $customerId;
                $transaction->customer_name = $customerName ?: 'Pelanggan Umum';
                $transaction->customer_phone = $customerPhone ?: null;
                $transaction->payment_method = $isDraft ? 'Draft (Belum Bayar)' : $request->payment_method;
                $transaction->payment_status = $isDraft ? 'UNPAID' : 'PAID';
                $transaction->order_status = $isDraft ? 'draft' : 'completed';
                $transaction->due_date = $request->due_date;
                $transaction->production_notes = $request->production_notes;

                // When settling a draft with payment, record the transaction date as TODAY (the day it is paid)
                if (!$isDraft) {
                    $transaction->user_id = auth()->id();
                    $transaction->timestamps = false;
                    $transaction->created_at = now();
                    $transaction->updated_at = now();
                }

                // Remove existing details so we can cleanly replace with edited items
                $transaction->transactionDetails()->delete();
            } else {
                // Create Base Transaction
                $transaction = Transaction::create([
                    'branch_id' => $checkoutBranchId,
                    'invoice_number' => 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
                    'user_id' => auth()->id(),
                    'customer_id' => $customerId,
                    'customer_name' => $customerName ?: 'Pelanggan Umum',
                    'customer_phone' => $customerPhone ?: null,
                    'total_price' => 0,
                    'total_hpp' => 0,
                    'payment_method' => $isDraft ? 'Draft (Belum Bayar)' : $request->payment_method,
                    'payment_status' => $isDraft ? 'UNPAID' : 'PAID',
                    'paid_amount' => 0,
                    'remaining_amount' => 0,
                    'order_status' => $isDraft ? 'draft' : 'completed',
                    'due_date' => $request->due_date,
                    'production_notes' => $request->production_notes,
                ]);
            }

            $savedItems = [];

            foreach ($request->items as $item) {
                $qty = (int) $item['qty'];
                $isVendorJob = !empty($item['is_vendor_job']);
                $materialName = $item['material_name_or_type'];

                if ($isVendorJob) {
                    $vendorName = $item['vendor_name'] ?? null;
                    $vendorCost = (float) ($item['vendor_cost'] ?? 0);
                    $shippingCost = (float) ($item['shipping_cost'] ?? 0);
                    $vendorNotes = $item['vendor_notes'] ?? null;
                    $unitPrice = (float) ($item['custom_unit_price'] ?? $item['selling_price'] ?? $item['retail_price'] ?? 0);
                    $itemHpp = ($vendorCost + $shippingCost) * $qty;
                    $dimensionText = $item['dimension_text'] ?? ($vendorName ? "Vendor: {$vendorName}" : "Cetak Offset");

                    $totalItemPrice = $qty * $unitPrice;
                    $accumulatedPrice += $totalItemPrice;
                    $totalHpp += $itemHpp;

                    TransactionDetail::create([
                        'transaction_id' => $transaction->id,
                        'material_id' => null,
                        'product_name_snapshot' => $materialName ?: ($vendorName ? "Offset: {$vendorName}" : "Cetak Offset"),
                        'unit_snapshot' => 'pcs',
                        'base_hpp_snapshot' => $vendorCost + $shippingCost,
                        'qty_ordered' => $qty,
                        'selling_price' => $unitPrice,
                        'click_charge' => 0,
                        'fixed_length_m' => null,
                        'custom_width_cm' => null,
                        'area_m2' => null,
                        'dimension_text' => $dimensionText,
                        'is_vendor_job' => true,
                        'vendor_name' => $vendorName,
                        'vendor_cost' => $vendorCost,
                        'shipping_cost' => $shippingCost,
                        'vendor_notes' => $vendorNotes,
                    ]);

                    $savedItems[] = [
                        'material_name' => $materialName,
                        'qty_ordered' => $qty,
                        'selling_price' => $unitPrice,
                        'dimension_text' => $dimensionText,
                        'subtotal' => $totalItemPrice,
                        'is_vendor_job' => true,
                    ];
                    continue;
                }

                $isCustomBanner = !empty($item['is_custom_banner']);
                $materialId = $item['material_id'] ?? null;

                $materialToDeduct = null;
                if ($materialId) {
                    $materialToDeduct = Material::find($materialId);
                }
                if (!$materialToDeduct) {
                    $materialToDeduct = Material::where('material_name', $materialName)
                        ->where('branch_id', auth()->user()->branch_id)
                        ->first();
                }

                if (!$materialToDeduct) {
                    throw new \Exception("Produk '{$materialName}' tidak ditemukan di katalog cabang aktif.");
                }

                $fixedLength = (float) ($item['fixed_length_m'] ?? 0);
                $customWidth = (float) ($item['custom_width_cm'] ?? 0);
                $areaM2 = (float) ($item['billable_area_m2'] ?? $item['area_m2'] ?? 0);
                $physicalAreaM2 = (float) ($item['area_m2'] ?? 0);
                $widthM = (float) ($item['width_m'] ?? 0);
                $lengthM = (float) ($item['length_m'] ?? 0);
                $dimensionText = $item['dimension_text'] ?? null;

                // Wholesale tier price lookup based on qty
                $baseUnitPrice = $materialToDeduct->retail_price;
                $applicableTier = MaterialWholesalePrice::where('material_id', $materialToDeduct->id)
                     ->where('min_qty', '<=', $qty)
                     ->orderBy('min_qty', 'desc')
                     ->first();

                if ($applicableTier) {
                    $baseUnitPrice = $applicableTier->wholesale_price;
                }

                // Eyelet (Mata Ayam) Rule: 4 pcs gratis, jika lebih dari 4 dikenakan 500 perak per pcs
                $eyeletCount = (int) ($item['eyelet_count'] ?? 0);
                $extraEyeletCost = 0;
                if ($eyeletCount > 4) {
                    $extraEyeletCost = ($eyeletCount - 4) * 500;
                }

                // Click charge calculation per unit (if product has machine click charge)
                // 2 Sisi uses double click charge (print pass 2x) on the same paper stock
                $clickMultiplier = ($materialToDeduct->print_sides == 2 || $materialToDeduct->parent_material_id || stripos($materialToDeduct->material_name, '2 sisi') !== false) ? 2 : 1;
                $baseClick = ($materialToDeduct->has_click_charge || (float)($materialToDeduct->click_charge ?? 0) > 0)
                    ? (float)($materialToDeduct->click_charge ?? 0)
                    : (($materialToDeduct->parentMaterial && ($materialToDeduct->parentMaterial->has_click_charge || (float)$materialToDeduct->parentMaterial->click_charge > 0))
                        ? (float)$materialToDeduct->parentMaterial->click_charge
                        : 0);
                $clickChargePerUnit = $baseClick * $clickMultiplier;

                // Price calculation
                if ($isCustomBanner && $areaM2 > 0) {
                    $unitPrice = round($areaM2 * $baseUnitPrice) + $extraEyeletCost;
                    $itemHpp = (round(($physicalAreaM2 ?: $areaM2) * $materialToDeduct->purchase_price) + $clickChargePerUnit) * $qty;
                } else {
                    $unitPrice = $baseUnitPrice;
                    $itemHpp = ($materialToDeduct->purchase_price + $clickChargePerUnit) * $qty;
                }

                // If negotiated per item: directly override unitPrice with negotiated custom_unit_price
                if (isset($item['custom_unit_price']) && is_numeric($item['custom_unit_price'])) {
                    $unitPrice = round((float) $item['custom_unit_price']);
                }

                $totalItemPrice = $qty * $unitPrice;
                $accumulatedPrice += $totalItemPrice;
                $totalHpp += $itemHpp;

                // Deduct stock only if not draft (stock is deducted upon payment)
                if (!$isDraft) {
                    if ($isCustomBanner) {
                        // Banner custom: Stock is NOT deducted yet!
                        // Customer pays first, then Admin Cetak chooses roll and deducts both roll length & material stock upon execution.
                    } else {
                        // Regular retail product: deduct stock immediately from primary physical stock & sync all linked variants
                        $primaryStockHolder = $materialToDeduct->getPrimaryMaterial();
                        $newStock = max(0, round((float)$primaryStockHolder->stock_qty - $qty, 2));
                        $primaryStockHolder->syncStockToLinked($newStock);
                    }
                }

                TransactionDetail::create([
                    'transaction_id' => $transaction->id,
                    'material_id' => $materialToDeduct->id,
                    'product_name_snapshot' => $materialToDeduct->material_name,
                    'unit_snapshot' => $isCustomBanner ? 'm²' : ($materialToDeduct->unit ?: 'lbr'),
                    'base_hpp_snapshot' => $materialToDeduct->purchase_price,
                    'qty_ordered' => $qty,
                    'selling_price' => $unitPrice,
                    'click_charge' => $clickChargePerUnit,
                    'material_roll_id' => null,
                    'cut_length_m' => null,
                    'roll_width_snapshot' => null,
                    'offcut_width_cm' => null,
                    'production_status' => $isCustomBanner ? 'pending' : 'completed',
                    'fixed_length_m' => $widthM ?: $fixedLength,
                    'custom_width_cm' => $customWidth,
                    'area_m2' => $physicalAreaM2 ?: $areaM2,
                    'dimension_text' => $dimensionText,
                ]);

                $savedItems[] = [
                    'material_name' => $materialToDeduct->material_name,
                    'qty_ordered' => $qty,
                    'selling_price' => $unitPrice,
                    'dimension_text' => $dimensionText,
                    'subtotal' => $totalItemPrice
                ];
            }

            // Apply Negotiation Discount
            $discountAmount = min($accumulatedPrice, max(0, (float) $request->input('discount_amount', 0)));
            $negotiationNotes = $request->input('negotiation_notes');
            $originalPrice = $accumulatedPrice;
            $totalPrice = max(0, $originalPrice - $discountAmount);

            // Determine Payment & Order Status
            $hasCustomBanner = false;
            foreach ($request->items as $item) {
                if (!empty($item['is_custom_banner'])) {
                    $hasCustomBanner = true;
                    break;
                }
            }

            if ($isDraft) {
                $paidAmount = 0;
                $remainingAmount = 0;
                $paymentStatus = 'UNPAID';
                $orderStatus = 'draft';
            } elseif ($isDp && $totalPrice > 0) {
                $minDp = round($totalPrice * 0.5);
                if ($requestedDp < $minDp) {
                    throw new \Exception("Nominal Uang Muka (DP) minimal 50% dari total pesanan (Minimal Rp " . number_format($minDp, 0, ',', '.') . ").");
                }
                if ($requestedDp >= $totalPrice) {
                    $paidAmount = $totalPrice;
                    $remainingAmount = 0;
                    $paymentStatus = 'PAID';
                    $orderStatus = $hasCustomBanner ? 'in_production' : 'completed';
                } else {
                    $paidAmount = $requestedDp;
                    $remainingAmount = max(0, $totalPrice - $paidAmount);
                    $paymentStatus = 'PARTIAL';
                    $orderStatus = 'in_production';
                }
            } else {
                $paidAmount = $totalPrice;
                $remainingAmount = 0;
                $paymentStatus = 'PAID';
                $orderStatus = $hasCustomBanner ? 'in_production' : 'completed';
            }

            // Cross-Branch 25/75 Settlement Split Calculation
            $fulfillmentBranchId = $request->input('fulfillment_branch_id');
            $isCrossBranch = $request->boolean('is_cross_branch') || (!empty($fulfillmentBranchId) && (int)$fulfillmentBranchId !== (int)$checkoutBranchId);
            
            if ($isCrossBranch && !empty($fulfillmentBranchId) && (int)$fulfillmentBranchId !== (int)$checkoutBranchId) {
                $orderBranchShare = round($totalPrice * 0.25, 2);
                $fulfillmentBranchShare = round($totalPrice * 0.75, 2);
            } else {
                $isCrossBranch = false;
                $fulfillmentBranchId = null;
                $orderBranchShare = 0;
                $fulfillmentBranchShare = 0;
            }

            $transaction->original_price = $originalPrice;
            $transaction->discount_amount = $discountAmount;
            $transaction->negotiation_notes = $negotiationNotes;
            $transaction->total_price = $totalPrice;
            $transaction->total_hpp = $totalHpp;
            $transaction->paid_amount = $paidAmount;
            $transaction->remaining_amount = $remainingAmount;
            $transaction->payment_status = $paymentStatus;
            $transaction->order_status = $orderStatus;
            $transaction->fulfillment_branch_id = $fulfillmentBranchId;
            $transaction->is_cross_branch = $isCrossBranch;
            $transaction->order_branch_share = $orderBranchShare;
            $transaction->fulfillment_branch_share = $fulfillmentBranchShare;
            $transaction->save();

            // Record Cash Inflow & Payment Log for the actual paid amount (DP or Full) - Never for draft
            if (!$isDraft && $paidAmount > 0) {
                $refNote = ($paymentStatus === 'PARTIAL') ? 'Uang Muka (DP)' : 'Pembayaran POS';
                if (($request->payment_method ?: 'Cash') === 'Cash' && $request->filled('cash_received')) {
                    $receivedVal = (float) $request->cash_received;
                    $changeVal = max(0, $receivedVal - $paidAmount);
                    $refNote .= " (Tunai Diterima: Rp " . number_format($receivedVal, 0, ',', '.') . " | Kembalian: Rp " . number_format($changeVal, 0, ',', '.') . ")";
                }

                \App\Models\TransactionPayment::create([
                    'transaction_id' => $transaction->id,
                    'branch_id' => $checkoutBranchId,
                    'payer_name' => $customerName ?: 'Pelanggan Umum',
                    'payment_method' => $request->payment_method ?: 'Cash',
                    'amount' => $paidAmount,
                    'reference_note' => $refNote,
                ]);

                $salesAccount = \App\Models\Account::where('kode_akun', '4-1000')->first();
                if ($salesAccount) {
                    $keterangan = ($paymentStatus === 'PARTIAL') 
                        ? "Penerimaan DP Uang Muka (#{$transaction->invoice_number}) dari " . ($transaction->customer_name ?: 'Pelanggan') . " (Sisa Piutang: Rp " . number_format($remainingAmount, 0, ',', '.') . ")"
                        : "Penjualan POS (#{$transaction->invoice_number}) dari " . ($transaction->customer_name ?: 'Pelanggan');

                    \App\Models\CashTransaction::create([
                        'branch_id' => auth()->user()->branch_id,
                        'account_id' => $salesAccount->id,
                        'user_id' => auth()->id(),
                        'tipe' => 'masuk',
                        'nomor_referensi' => \App\Models\CashTransaction::generateNomorReferensi('masuk'),
                        'tanggal' => now()->toDateString(),
                        'jumlah' => $paidAmount,
                        'keterangan' => $keterangan,
                        'transaction_id' => $transaction->id,
                    ]);
                }
            }

            DB::commit();

            $message = $isDraft 
                ? ($draftId 
                    ? "Draft pesanan (#{$transaction->invoice_number}) berhasil diperbarui!" 
                    : "Draft pesanan (#{$transaction->invoice_number}) berhasil disimpan! Silakan serahkan nomor invoice ini ke Kasir untuk pembayaran.")
                : (($paymentStatus === 'PARTIAL') 
                    ? "Pesanan DP tercatat! Uang muka Rp " . number_format($paidAmount, 0, ',', '.') . " diterima, sisa piutang Rp " . number_format($remainingAmount, 0, ',', '.') 
                    : "Transaksi lunas berhasil diproses. Invoice: " . $transaction->invoice_number);

            return response()->json([
                'status' => 'success',
                'success' => true,
                'is_draft' => $isDraft,
                'message' => $message,
                'transaction_id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'customer_name' => $transaction->customer_name,
                'customer_phone' => $transaction->customer_phone,
                'original_price' => $transaction->original_price,
                'discount_amount' => $transaction->discount_amount,
                'negotiation_notes' => $transaction->negotiation_notes,
                'total_price' => $transaction->total_price,
                'paid_amount' => $transaction->paid_amount,
                'remaining_amount' => $transaction->remaining_amount,
                'payment_status' => $transaction->payment_status,
                'order_status' => $transaction->order_status,
                'payment_method' => $transaction->payment_method,
                'due_date' => $transaction->due_date ? $transaction->due_date->format('d M Y') : null,
                'production_notes' => $transaction->production_notes,
                'cashier_name' => auth()->user()->full_name ?: (auth()->user()->username ?? 'Kasir'),
                'branch_name' => auth()->user()->branch->nama_cabang ?? 'Pusat',
                'branch_bank_name' => auth()->user()->branch->bank_name ?? null,
                'branch_bank_account' => auth()->user()->branch->bank_account_number ?? null,
                'branch_bank_holder' => auth()->user()->branch->bank_account_holder ?? null,
                'branch_transfer_note' => auth()->user()->branch->transfer_note ?? null,
                'created_at' => $transaction->created_at->format('d M Y H:i'),
                'items' => $savedItems,
                'receipt_url' => route('sales.receipt', $transaction->id),
                'public_invoice_url' => route('invoices.public', $transaction->invoice_number),
                'redirect' => route('pos.index')
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get pending draft orders for current branch (or all branches for Owner/SuperAdmin).
     */
    public function getDrafts(Request $request)
    {
        $user = auth()->user();
        $query = Transaction::with(['user', 'customer', 'branch', 'transactionDetails.material.wholesalePrices'])
            ->where('order_status', 'draft')
            ->where('payment_status', 'UNPAID');

        if ($request->filled('branch_id') && $request->branch_id === 'all') {
            // Explicitly requested all branches
        } elseif ($request->filled('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        } elseif ($user->isOwner() || $user->isSuperAdmin()) {
            // Owner / SuperAdmin sees drafts from all branches by default
        } else {
            // Cashiers see their assigned branch drafts (or null branch)
            $branchId = $user->branch_id ?: (\App\Models\Branch::first()->id ?? 1);
            $query->where(function($q) use ($branchId) {
                $q->where('branch_id', $branchId)->orWhereNull('branch_id');
            });
        }

        $drafts = $query->orderBy('created_at', 'desc')->get();
        $branches = \App\Models\Branch::orderBy('nama_cabang')->get(['id', 'nama_cabang']);

        return response()->json([
            'status' => 'success',
            'drafts' => $drafts,
            'branches' => $branches,
            'is_owner' => $user->isOwner() || $user->isSuperAdmin() || ($user->username === 'KINGAshabil'),
            'is_super_admin' => $user->isSuperAdmin() || ($user->username === 'KINGAshabil'),
            'is_cashier' => $user->isCashier(),
            'current_user_id' => $user->id,
            'user_branch_id' => $user->branch_id
        ]);
    }

    /**
     * Settle / Pay a draft order directly from POS.
     */
    public function settleDraft(Request $request, $id)
    {
        if (auth()->user()->isOperator() && !auth()->user()->isSuperAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akun operator hanya berhak membuat draft. Pelunasan harus dilakukan oleh akun Kasir.'
            ], 403);
        }

        $request->validate([
            'payment_method' => 'required|string|in:Cash,Transfer,QRIS',
            'is_dp' => 'nullable|boolean',
            'dp_amount' => 'nullable|numeric|min:0',
        ]);

        try {
            DB::beginTransaction();

            $transaction = Transaction::with('transactionDetails.material')->findOrFail($id);

            if ($transaction->order_status !== 'draft') {
                throw new \Exception("Pesanan ini sudah bukan draft.");
            }

            // Deduct stock for all items
            foreach ($transaction->transactionDetails as $detail) {
                if ($detail->material_roll_id && $detail->cut_length_m) {
                    $roll = \App\Models\MaterialRoll::find($detail->material_roll_id);
                    if ($roll) {
                        $totalCut = (float)$detail->cut_length_m * $detail->qty_ordered;
                        $roll->current_length_m = max(0, (float)$roll->current_length_m - $totalCut);
                        $roll->save();
                    }
                }
                if ($detail->material) {
                    $material = $detail->material;
                    $isCustomBanner = $detail->area_m2 > 0 && $detail->custom_width_cm > 0;
                    $deduct = $isCustomBanner ? max(1, (int)ceil($detail->area_m2 * $detail->qty_ordered)) : $detail->qty_ordered;
                    $primaryStockHolder = $material->getPrimaryMaterial();
                    $newStock = max(0, round((float)$primaryStockHolder->stock_qty - $deduct, 2));
                    $primaryStockHolder->syncStockToLinked($newStock);
                }
            }

            $totalPrice = (float) $transaction->total_price;
            $isDp = $request->boolean('is_dp');
            $requestedDp = $isDp ? (float) $request->input('dp_amount', 0) : 0;

            if ($isDp && $totalPrice > 0) {
                $minDp = round($totalPrice * 0.5);
                if ($requestedDp < $minDp) {
                    throw new \Exception("Nominal Uang Muka (DP) minimal 50% dari total pesanan (Minimal Rp " . number_format($minDp, 0, ',', '.') . ").");
                }
                if ($requestedDp >= $totalPrice) {
                    $paidAmount = $totalPrice;
                    $remainingAmount = 0;
                    $paymentStatus = 'PAID';
                    $orderStatus = 'completed';
                } else {
                    $paidAmount = $requestedDp;
                    $remainingAmount = max(0, $totalPrice - $paidAmount);
                    $paymentStatus = 'PARTIAL';
                    $orderStatus = 'in_production';
                }
            } else {
                $paidAmount = $totalPrice;
                $remainingAmount = 0;
                $paymentStatus = 'PAID';
                $orderStatus = 'completed';
            }

            $transaction->payment_method = $request->payment_method;
            $transaction->paid_amount = $paidAmount;
            $transaction->remaining_amount = $remainingAmount;
            $transaction->payment_status = $paymentStatus;
            $transaction->order_status = $orderStatus;
            $transaction->user_id = auth()->id(); // Record the active cashier receiving payment

            // Record official transaction date at payment time (e.g. Draft created 25th, paid 28th -> recorded on 28th)
            $transaction->timestamps = false;
            $transaction->created_at = now();
            $transaction->updated_at = now();
            $transaction->save();
            $transaction->timestamps = true;

            // Also update all transaction details created_at to payment date
            \App\Models\TransactionDetail::where('transaction_id', $transaction->id)->update([
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Record cash inflow & transaction payment
            if ($paidAmount > 0) {
                $refNote = ($paymentStatus === 'PARTIAL') ? 'Pelunasan Draft (DP)' : 'Pelunasan Draft';
                if ($request->payment_method === 'Cash' && $request->filled('cash_received')) {
                    $receivedVal = (float) $request->cash_received;
                    $changeVal = max(0, $receivedVal - $paidAmount);
                    $refNote .= " (Tunai Diterima: Rp " . number_format($receivedVal, 0, ',', '.') . " | Kembalian: Rp " . number_format($changeVal, 0, ',', '.') . ")";
                }

                \App\Models\TransactionPayment::create([
                    'transaction_id' => $transaction->id,
                    'branch_id' => auth()->user()->branch_id ?: $transaction->branch_id,
                    'payer_name' => $transaction->customer_name ?: 'Pelanggan Umum',
                    'payment_method' => $request->payment_method ?: 'Cash',
                    'amount' => $paidAmount,
                    'reference_note' => $refNote,
                ]);

                $salesAccount = \App\Models\Account::where('kode_akun', '4-1000')->first();
                if ($salesAccount) {
                    $keterangan = ($paymentStatus === 'PARTIAL') 
                        ? "Penerimaan DP Uang Muka (#{$transaction->invoice_number}) dari " . ($transaction->customer_name ?: 'Pelanggan') . " (Sisa Piutang: Rp " . number_format($remainingAmount, 0, ',', '.') . ")"
                        : "Penjualan POS (#{$transaction->invoice_number}) dari " . ($transaction->customer_name ?: 'Pelanggan');

                    \App\Models\CashTransaction::create([
                        'branch_id' => auth()->user()->branch_id ?: $transaction->branch_id,
                        'account_id' => $salesAccount->id,
                        'user_id' => auth()->id(),
                        'tipe' => 'masuk',
                        'nomor_referensi' => \App\Models\CashTransaction::generateNomorReferensi('masuk'),
                        'tanggal' => now()->toDateString(),
                        'jumlah' => $paidAmount,
                        'keterangan' => $keterangan,
                        'transaction_id' => $transaction->id,
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'success' => true,
                'message' => "Pembayaran draft #{$transaction->invoice_number} berhasil diproses!",
                'transaction_id' => $transaction->id,
                'invoice_number' => $transaction->invoice_number,
                'receipt_url' => route('sales.receipt', $transaction->id),
                'public_invoice_url' => route('invoices.public', $transaction->invoice_number),
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Delete a draft order (Super Admin KINGAshabil, Kasir, or Drafter).
     */
    public function deleteDraft(Request $request, $id)
    {
        $user = auth()->user();
        $transaction = Transaction::findOrFail($id);

        if ($transaction->order_status !== 'draft') {
            return response()->json([
                'status' => 'error',
                'message' => 'Pesanan ini sudah bukan draft dan tidak dapat dihapus melalui antrean draft.'
            ], 400);
        }

        // Authorization check:
        // 1. KINGAshabil / SuperAdmin / Owner
        // 2. Cashier (in their branch or global)
        // 3. Drafter (the user who created this draft: $transaction->user_id === $user->id)
        $isSuperAdmin = $user->isSuperAdmin() || $user->isOwner() || ($user->username === 'KINGAshabil');
        $isCashier = $user->isCashier();
        $isDrafter = ((int)$transaction->user_id === (int)$user->id);

        if (!$isSuperAdmin && !$isCashier && !$isDrafter) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak memiliki izin menghapus draft ini. Hanya KINGAshabil, Kasir, atau pembuat draft yang berhak menghapus.'
            ], 403);
        }

        // Cashier branch check (SuperAdmin & Drafter can delete regardless of branch)
        if ($isCashier && !$isSuperAdmin && !$isDrafter) {
            if ($transaction->branch_id && $user->branch_id && $transaction->branch_id !== $user->branch_id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Kasir hanya dapat menghapus draft pesanan pada cabang sendiri.'
                ], 403);
            }
        }

        try {
            DB::beginTransaction();

            $invoiceNumber = $transaction->invoice_number;
            
            // Delete related details and transaction (draft stock was never deducted, so no stock rollback needed)
            $transaction->transactionDetails()->delete();
            $transaction->delete();

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => "Draft pesanan #{$invoiceNumber} berhasil dihapus."
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus draft: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Process Split Bill Checkout (Mode Items or Mode Multi-Payment).
     */
    public function splitCheckout(Request $request)
    {
        if (auth()->user()->isOperator() && !auth()->user()->isSuperAdmin()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akun operator hanya berhak membuat draft. Fitur Split Bill hanya untuk Kasir.'
            ], 403);
        }

        $mode = $request->input('mode', 'items'); // 'items' or 'multi_payment'

        try {
            DB::beginTransaction();

            $salesAccount = Account::where('kode_akun', '4-1000')->first();
            $branchId = auth()->user()->branch_id;
            if ((auth()->user()->isOwner() || auth()->user()->isSuperAdmin()) && session('selected_branch_id') && session('selected_branch_id') !== 'all') {
                $branchId = session('selected_branch_id');
            }
            if (!$branchId) {
                $branchId = \App\Models\Branch::first()->id ?? 1;
            }

            if ($mode === 'items') {
                $request->validate([
                    'bills' => 'required|array|min:2',
                    'bills.*.items' => 'required|array|min:1',
                    'bills.*.payment_method' => 'required|string|in:Cash,Transfer,QRIS',
                    'bills.*.customer_name' => 'nullable|string|max:150',
                    'bills.*.customer_phone' => 'nullable|string|max:50',
                    'bills.*.discount_amount' => 'nullable|numeric|min:0',
                    'bills.*.negotiation_notes' => 'nullable|string|max:255',
                    'bills.*.production_notes' => 'nullable|string',
                ]);

                // 1 Transaksi Induk untuk seluruh pesanan split item
                $firstBill = $request->bills[0] ?? [];
                $mainCustomerName = trim($firstBill['customer_name'] ?? '') ?: 'Pelanggan Umum (Split Bill)';
                $mainCustomerPhone = trim($firstBill['customer_phone'] ?? '') ?: null;

                $methodsUsed = array_map(fn($b) => $b['payment_method'], $request->bills);
                $uniqueMethods = array_unique($methodsUsed);
                $paymentMethodSummary = 'Split (' . implode(' + ', $uniqueMethods) . ')';

                $transaction = Transaction::create([
                    'branch_id' => $branchId,
                    'invoice_number' => 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
                    'user_id' => auth()->id(),
                    'customer_id' => null,
                    'customer_name' => $mainCustomerName,
                    'customer_phone' => $mainCustomerPhone,
                    'total_price' => 0,
                    'total_hpp' => 0,
                    'payment_method' => $paymentMethodSummary,
                    'payment_status' => 'PAID',
                    'paid_amount' => 0,
                    'remaining_amount' => 0,
                    'order_status' => 'completed',
                    'production_notes' => $firstBill['production_notes'] ?? null,
                ]);

                $totalAccumulatedPrice = 0;
                $totalCombinedHpp = 0;
                $createdPayments = [];

                foreach ($request->bills as $index => $billData) {
                    $letter = chr(65 + $index);
                    $subInvoiceNumber = $transaction->invoice_number . '-' . $letter;
                    $billCustomerName = trim($billData['customer_name'] ?? '') ?: ('Bill ' . $letter);

                    [$billPrice, $billHpp, $savedItems] = $this->processItemsForTransaction($transaction, $billData['items']);

                    $billDiscount = min($billPrice, max(0, (float)($billData['discount_amount'] ?? 0)));
                    $billFinalAmount = max(0, $billPrice - $billDiscount);

                    $totalAccumulatedPrice += $billFinalAmount;
                    $totalCombinedHpp += $billHpp;

                    $tPayment = TransactionPayment::create([
                        'transaction_id' => $transaction->id,
                        'branch_id' => $branchId,
                        'payer_name' => $billCustomerName,
                        'payment_method' => $billData['payment_method'],
                        'amount' => $billFinalAmount,
                        'reference_note' => "Sub-Faktur {$letter} ({$subInvoiceNumber})",
                    ]);

                    $createdPayments[] = [
                        'payment_id' => $tPayment->id,
                        'letter' => $letter,
                        'sub_invoice_number' => $subInvoiceNumber,
                        'payer_name' => $billCustomerName,
                        'payment_method' => $billData['payment_method'],
                        'amount' => $billFinalAmount,
                        'percent' => 0,
                        'receipt_url' => route('sales.receipt', ['id' => $transaction->id, 'payment_id' => $tPayment->id]),
                        'public_invoice_url' => route('invoices.public', ['invoice_number' => $transaction->invoice_number, 'payment_id' => $tPayment->id]),
                    ];

                    if ($billFinalAmount > 0 && $salesAccount) {
                        CashTransaction::create([
                            'branch_id' => $branchId,
                            'account_id' => $salesAccount->id,
                            'user_id' => auth()->id(),
                            'tipe' => 'masuk',
                            'nomor_referensi' => CashTransaction::generateNomorReferensi('masuk'),
                            'tanggal' => now()->toDateString(),
                            'jumlah' => $billFinalAmount,
                            'keterangan' => "Penjualan POS Split Bill (#{$transaction->invoice_number} / {$billCustomerName}) metode {$billData['payment_method']}",
                            'transaction_id' => $transaction->id,
                        ]);
                    }
                }

                foreach ($createdPayments as &$cp) {
                    $cp['percent'] = $totalAccumulatedPrice > 0 ? round(($cp['amount'] / $totalAccumulatedPrice) * 100, 1) : 0;
                }
                unset($cp);

                $transaction->original_price = $totalAccumulatedPrice;
                $transaction->discount_amount = 0;
                $transaction->total_price = $totalAccumulatedPrice;
                $transaction->total_hpp = $totalCombinedHpp;
                $transaction->paid_amount = $totalAccumulatedPrice;
                $transaction->remaining_amount = 0;
                $transaction->save();

                DB::commit();

                return response()->json([
                    'status' => 'success',
                    'success' => true,
                    'mode' => 'items',
                    'message' => "Split bill berhasil! 1 transaksi dengan " . count($createdPayments) . " faktur & struk diterbitkan.",
                    'transaction_id' => $transaction->id,
                    'invoice_number' => $transaction->invoice_number,
                    'customer_name' => $transaction->customer_name,
                    'total_price' => $transaction->total_price,
                    'paid_amount' => $transaction->paid_amount,
                    'payment_method' => $transaction->payment_method,
                    'payments' => $createdPayments,
                    'all_receipts_url' => route('sales.receipt', ['id' => $transaction->id, 'all_split' => 1]),
                    'receipt_url' => route('sales.receipt', $transaction->id),
                    'public_invoice_url' => route('invoices.public', $transaction->invoice_number),
                ]);

            } elseif ($mode === 'multi_payment') {
                $request->validate([
                    'items' => 'required|array|min:1',
                    'payments' => 'required|array|min:2',
                    'payments.*.payment_method' => 'required|string|in:Cash,Transfer,QRIS',
                    'payments.*.amount' => 'required|numeric|min:1',
                    'payments.*.payer_name' => 'nullable|string|max:150',
                    'customer_name' => 'nullable|string|max:150',
                    'customer_phone' => 'nullable|string|max:50',
                    'discount_amount' => 'nullable|numeric|min:0',
                    'negotiation_notes' => 'nullable|string|max:255',
                    'production_notes' => 'nullable|string',
                ]);

                $customerName = trim($request->input('customer_name', ''));
                $customerPhone = trim($request->input('customer_phone', ''));
                $customerId = null;

                if (!empty($customerName) && Schema::hasTable('customers')) {
                    $custObj = \App\Models\Customer::where('name', $customerName)
                        ->where(function($b) use ($branchId) {
                            $b->where('branch_id', $branchId)->orWhereNull('branch_id');
                        })
                        ->first();

                    if (!$custObj) {
                        $custObj = \App\Models\Customer::create([
                            'branch_id' => $branchId,
                            'name' => $customerName,
                            'phone' => $customerPhone ?: null,
                        ]);
                    }
                    $customerId = $custObj->id;
                }

                $methodsUsed = array_map(fn($p) => $p['payment_method'], $request->payments);
                $uniqueMethods = array_unique($methodsUsed);
                $paymentMethodSummary = 'Split (' . implode(' + ', $uniqueMethods) . ')';

                $transaction = Transaction::create([
                    'branch_id' => $branchId,
                    'invoice_number' => 'INV-' . date('Ymd') . '-' . strtoupper(Str::random(5)),
                    'user_id' => auth()->id(),
                    'customer_id' => $customerId,
                    'customer_name' => $customerName ?: 'Pelanggan Umum (Split Bill)',
                    'customer_phone' => $customerPhone ?: null,
                    'total_price' => 0,
                    'total_hpp' => 0,
                    'payment_method' => $paymentMethodSummary,
                    'payment_status' => 'PAID',
                    'paid_amount' => 0,
                    'remaining_amount' => 0,
                    'order_status' => 'completed',
                    'production_notes' => $request->production_notes,
                ]);

                [$accumulatedPrice, $totalHpp, $savedItems] = $this->processItemsForTransaction($transaction, $request->items);

                $discountAmount = min($accumulatedPrice, max(0, (float)$request->input('discount_amount', 0)));
                $totalPrice = max(0, $accumulatedPrice - $discountAmount);

                $totalPaid = array_sum(array_map(fn($p) => (float)$p['amount'], $request->payments));

                if (abs($totalPaid - $totalPrice) > 1) {
                    throw new \Exception("Total pembayaran patungan (Rp " . number_format($totalPaid, 0, ',', '.') . ") tidak sesuai dengan total tagihan pesanan (Rp " . number_format($totalPrice, 0, ',', '.') . ").");
                }

                $transaction->original_price = $accumulatedPrice;
                $transaction->discount_amount = $discountAmount;
                $transaction->negotiation_notes = $request->negotiation_notes;
                $transaction->total_price = $totalPrice;
                $transaction->total_hpp = $totalHpp;
                $transaction->paid_amount = $totalPrice;
                $transaction->remaining_amount = 0;
                $transaction->save();

                $createdPayments = [];

                foreach ($request->payments as $index => $pData) {
                    $letter = chr(65 + $index);
                    $pAmount = (float)$pData['amount'];
                    $payerName = trim($pData['payer_name'] ?? '') ?: ('Bill ' . $letter);
                    $pMethod = $pData['payment_method'];
                    $subInvoiceNumber = $transaction->invoice_number . '-' . $letter;

                    $tPayment = TransactionPayment::create([
                        'transaction_id' => $transaction->id,
                        'branch_id' => $branchId,
                        'payer_name' => $payerName,
                        'payment_method' => $pMethod,
                        'amount' => $pAmount,
                        'reference_note' => "Sub-Faktur {$letter} ({$subInvoiceNumber})",
                    ]);

                    $createdPayments[] = [
                        'payment_id' => $tPayment->id,
                        'letter' => $letter,
                        'sub_invoice_number' => $subInvoiceNumber,
                        'payer_name' => $payerName,
                        'payment_method' => $pMethod,
                        'amount' => $pAmount,
                        'percent' => $totalPrice > 0 ? round(($pAmount / $totalPrice) * 100, 1) : 0,
                        'receipt_url' => route('sales.receipt', ['id' => $transaction->id, 'payment_id' => $tPayment->id]),
                        'public_invoice_url' => route('invoices.public', ['invoice_number' => $transaction->invoice_number, 'payment_id' => $tPayment->id]),
                    ];

                    // Record cash inflow for each split payment
                    if ($pAmount > 0 && $salesAccount) {
                        CashTransaction::create([
                            'branch_id' => $branchId,
                            'account_id' => $salesAccount->id,
                            'user_id' => auth()->id(),
                            'tipe' => 'masuk',
                            'nomor_referensi' => CashTransaction::generateNomorReferensi('masuk'),
                            'tanggal' => now()->toDateString(),
                            'jumlah' => $pAmount,
                            'keterangan' => "Penjualan POS Split Bill (#{$transaction->invoice_number} / {$payerName}) metode {$pMethod}",
                            'transaction_id' => $transaction->id,
                        ]);
                    }
                }

                DB::commit();

                return response()->json([
                    'status' => 'success',
                    'success' => true,
                    'mode' => 'multi_payment',
                    'message' => "Split bill berhasil! 1 transaksi dengan " . count($createdPayments) . " faktur & struk diterbitkan.",
                    'transaction_id' => $transaction->id,
                    'invoice_number' => $transaction->invoice_number,
                    'customer_name' => $transaction->customer_name,
                    'total_price' => $transaction->total_price,
                    'paid_amount' => $transaction->paid_amount,
                    'payment_method' => $transaction->payment_method,
                    'payments' => $createdPayments,
                    'all_receipts_url' => route('sales.receipt', ['id' => $transaction->id, 'all_split' => 1]),
                    'receipt_url' => route('sales.receipt', $transaction->id),
                    'public_invoice_url' => route('invoices.public', $transaction->invoice_number),
                ]);

            } else {
                throw new \Exception("Mode split bill tidak valid.");
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'success' => false,
                'message' => $e->getMessage()
            ], 400);
        }
    }

    /**
     * Helper to process, price, deduct stock, and save items for a transaction.
     */
    protected function processItemsForTransaction(Transaction $transaction, array $items, bool $isDraft = false): array
    {
        $accumulatedPrice = 0;
        $totalHpp = 0;
        $savedItems = [];
        $userBranchId = auth()->user()->branch_id ?: $transaction->branch_id;

        foreach ($items as $item) {
            $qty = (int) $item['qty'];
            $isCustomBanner = !empty($item['is_custom_banner']);
            $materialId = $item['material_id'] ?? null;
            $materialName = $item['material_name_or_type'];

            $materialToDeduct = null;
            if ($materialId) {
                $materialToDeduct = Material::find($materialId);
            }
            if (!$materialToDeduct) {
                $materialToDeduct = Material::where('material_name', $materialName)
                    ->where('branch_id', $userBranchId)
                    ->first();
            }

            if (!$materialToDeduct) {
                throw new \Exception("Produk '{$materialName}' tidak ditemukan di katalog cabang aktif.");
            }

            $fixedLength = (float) ($item['fixed_length_m'] ?? 0);
            $customWidth = (float) ($item['custom_width_cm'] ?? 0);
            $areaM2 = (float) ($item['billable_area_m2'] ?? $item['area_m2'] ?? 0);
            $physicalAreaM2 = (float) ($item['area_m2'] ?? 0);
            $widthM = (float) ($item['width_m'] ?? 0);
            $lengthM = (float) ($item['length_m'] ?? 0);
            $dimensionText = $item['dimension_text'] ?? null;

            // Wholesale tier price lookup based on qty
            $baseUnitPrice = $materialToDeduct->retail_price;
            $applicableTier = MaterialWholesalePrice::where('material_id', $materialToDeduct->id)
                 ->where('min_qty', '<=', $qty)
                 ->orderBy('min_qty', 'desc')
                 ->first();

            if ($applicableTier) {
                $baseUnitPrice = $applicableTier->wholesale_price;
            }

            // Eyelet (Mata Ayam) Rule: 4 pcs gratis, jika lebih dari 4 dikenakan 500 per pcs
            $eyeletCount = (int) ($item['eyelet_count'] ?? 0);
            $extraEyeletCost = 0;
            if ($eyeletCount > 4) {
                $extraEyeletCost = ($eyeletCount - 4) * 500;
            }

            // Click charge calculation per unit
            // 2 Sisi uses double click charge (print pass 2x) on the same paper stock
            $clickMultiplier = ($materialToDeduct->print_sides == 2 || $materialToDeduct->parent_material_id || stripos($materialToDeduct->material_name, '2 sisi') !== false) ? 2 : 1;
            $baseClick = ($materialToDeduct->has_click_charge || (float)($materialToDeduct->click_charge ?? 0) > 0)
                ? (float)($materialToDeduct->click_charge ?? 0)
                : (($materialToDeduct->parentMaterial && ($materialToDeduct->parentMaterial->has_click_charge || (float)$materialToDeduct->parentMaterial->click_charge > 0))
                    ? (float)$materialToDeduct->parentMaterial->click_charge
                    : 0);
            $clickChargePerUnit = $baseClick * $clickMultiplier;

            // Price calculation
            if ($isCustomBanner && $areaM2 > 0) {
                $unitPrice = round($areaM2 * $baseUnitPrice) + $extraEyeletCost;
                $itemHpp = (round(($physicalAreaM2 ?: $areaM2) * $materialToDeduct->purchase_price) + $clickChargePerUnit) * $qty;
            } else {
                $unitPrice = $baseUnitPrice;
                $itemHpp = ($materialToDeduct->purchase_price + $clickChargePerUnit) * $qty;
            }

            // If negotiated per item: directly override unitPrice with negotiated custom_unit_price
            if (isset($item['custom_unit_price']) && is_numeric($item['custom_unit_price'])) {
                $unitPrice = round((float) $item['custom_unit_price']);
            }

            $totalItemPrice = $qty * $unitPrice;
            $accumulatedPrice += $totalItemPrice;
            $totalHpp += $itemHpp;

            // Deduct stock only if not draft
            if (!$isDraft) {
                if ($isCustomBanner) {
                    // Custom banner: stock is deducted later upon print execution by Admin Cetak
                } else {
                    $primaryStockHolder = $materialToDeduct->getPrimaryMaterial();
                    $newStock = max(0, round((float)$primaryStockHolder->stock_qty - $qty, 2));
                    $primaryStockHolder->syncStockToLinked($newStock);
                }
            }

            TransactionDetail::create([
                'transaction_id' => $transaction->id,
                'material_id' => $materialToDeduct->id,
                'product_name_snapshot' => $materialToDeduct->material_name,
                'unit_snapshot' => $isCustomBanner ? 'm²' : ($materialToDeduct->unit ?: 'lbr'),
                'base_hpp_snapshot' => $materialToDeduct->purchase_price,
                'qty_ordered' => $qty,
                'selling_price' => $unitPrice,
                'click_charge' => $clickChargePerUnit,
                'production_status' => $isCustomBanner ? 'pending' : 'completed',
                'fixed_length_m' => $widthM ?: $fixedLength,
                'custom_width_cm' => $customWidth,
                'area_m2' => $physicalAreaM2 ?: $areaM2,
                'dimension_text' => $dimensionText,
            ]);

            $savedItems[] = [
                'material_name' => $materialToDeduct->material_name,
                'qty_ordered' => $qty,
                'selling_price' => $unitPrice,
                'dimension_text' => $dimensionText,
                'subtotal' => $totalItemPrice
            ];
        }

        return [$accumulatedPrice, $totalHpp, $savedItems];
    }
}
