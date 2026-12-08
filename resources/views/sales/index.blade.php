@extends('layouts.app')

@section('title', 'POS Orders & Invoices')
@section('page-title', 'Riwayat Pesanan & Faktur Penjualan (Sales Invoices)')

@section('action-buttons')
<a href="{{ route('pos.index') }}" class="btn-odoo-primary text-decoration-none">
    <i class="fa-solid fa-cash-register"></i>
    <span>Transaksi Baru (POS)</span>
</a>
<script>
function confirmRefundOrder(event, form, invoiceNumber, isDraft, paidAmount) {
    event.preventDefault();
    if (isDraft) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({
                title: 'Hapus Draft Pesanan?',
                text: `Apakah Anda yakin ingin menghapus draft pesanan ${invoiceNumber}?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b',
                confirmButtonText: 'Ya, Hapus Draft',
                cancelButtonText: 'Batal'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        } else {
            if (confirm(`Hapus draft pesanan ${invoiceNumber}?`)) {
                form.submit();
            }
        }
        return false;
    }

    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'Konfirmasi Refund Transaksi',
            html: `
                <div class="text-start fs-7">
                    <p class="mb-2">Anda akan memproses <b>REFUND & PEMBATALAN</b> untuk faktur: <b class="text-primary">${invoiceNumber}</b>.</p>
                    <div class="alert alert-danger py-2 px-3 text-xs mb-3">
                        <ul class="mb-0 ps-3">
                            <li>Pemasukan kas toko akan <b>otomatis dipotong Rp ${Number(paidAmount).toLocaleString('id-ID')}</b>.</li>
                            <li>Seluruh <b>stok bahan baku</b> akan dikembalikan ke inventaris toko.</li>
                            <li>Status transaksi resmi menjadi <b>REFUNDED / DIBATALKAN</b>.</li>
                        </ul>
                    </div>
                    <label class="form-label text-xs fw-bold mb-1">Alasan Refund <span class="text-danger">*</span>:</label>
                    <input type="text" id="swal-refund-reason" class="form-control form-control-sm text-xs" placeholder="Contoh: Customer batal pesanan / salah ukuran cetak">
                </div>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            confirmButtonText: '<i class="fa-solid fa-rotate-left me-1"></i> Ya, Proses Refund',
            cancelButtonText: 'Batal',
            preConfirm: () => {
                const reason = document.getElementById('swal-refund-reason').value.trim();
                if (!reason) {
                    Swal.showValidationMessage('Mohon isi alasan refund transaksi!');
                    return false;
                }
                return reason;
            }
        }).then((result) => {
            if (result.isConfirmed) {
                let inputReason = document.createElement('input');
                inputReason.type = 'hidden';
                inputReason.name = 'reason';
                inputReason.value = result.value;
                form.appendChild(inputReason);
                form.submit();
            }
        });
    } else {
        const reason = prompt(`Refund transaksi ${invoiceNumber} senilai Rp ${Number(paidAmount).toLocaleString('id-ID')}?\nMasukkan alasan refund:`);
        if (reason !== null && reason.trim() !== '') {
            let inputReason = document.createElement('input');
            inputReason.type = 'hidden';
            inputReason.name = 'reason';
            inputReason.value = reason;
            form.appendChild(inputReason);
            form.submit();
        }
    }
    return false;
}
</script>
@endsection

@section('content')
<div id="main-view-wrapper" data-view-wrapper class="space-y-3">

    <!-- Top KPI Summary Cards (Ringkasan Metode Pembayaran Real-time) -->
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
        <!-- 1. Total Omset -->
        <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-sm col-span-2 md:col-span-1" style="border-left: 4px solid #1e40af !important;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">Total Omset</span>
                    <div class="fs-6 font-extrabold text-blue-900 font-mono mt-0.5">
                        Rp {{ number_format($paymentSummary['total_omset'] ?? 0, 0, ',', '.') }}
                    </div>
                </div>
                <div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-700 d-flex align-items-center justify-content-center flex-shrink-0">
                    <i class="fa-solid fa-chart-line text-xs"></i>
                </div>
            </div>
            <div class="text-[11px] text-slate-500 mt-2 d-flex align-items-center gap-1 font-medium">
                <span class="badge bg-blue-100 text-blue-800 text-[10px] px-1.5 py-0.5 font-bold">{{ $paymentSummary['total_trx'] ?? 0 }} Trx</span>
                <span>tercatat</span>
            </div>
        </div>

        <!-- 2. Cash / Tunai -->
        <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-sm" style="border-left: 4px solid #059669 !important;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">💵 Tunai (Cash)</span>
                    <div class="fs-6 font-extrabold text-emerald-900 font-mono mt-0.5">
                        Rp {{ number_format($paymentSummary['cash_total'] ?? 0, 0, ',', '.') }}
                    </div>
                </div>
                <div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 d-flex align-items-center justify-content-center flex-shrink-0">
                    <i class="fa-solid fa-money-bill-wave text-xs"></i>
                </div>
            </div>
            <div class="text-[11px] text-slate-500 mt-2 d-flex align-items-center gap-1 font-medium">
                <span class="badge bg-emerald-100 text-emerald-800 text-[10px] px-1.5 py-0.5 font-bold">{{ $paymentSummary['cash_count'] ?? 0 }} Trx</span>
                <span>uang fisik</span>
            </div>
        </div>

        <!-- 3. QRIS -->
        <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-sm" style="border-left: 4px solid #6366f1 !important;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">📱 QRIS Instant</span>
                    <div class="fs-6 font-extrabold text-indigo-900 font-mono mt-0.5">
                        Rp {{ number_format($paymentSummary['qris_total'] ?? 0, 0, ',', '.') }}
                    </div>
                </div>
                <div class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-700 d-flex align-items-center justify-content-center flex-shrink-0">
                    <i class="fa-solid fa-qrcode text-xs"></i>
                </div>
            </div>
            <div class="text-[11px] text-slate-500 mt-2 d-flex align-items-center gap-1 font-medium">
                <span class="badge bg-indigo-100 text-indigo-800 text-[10px] px-1.5 py-0.5 font-bold">{{ $paymentSummary['qris_count'] ?? 0 }} Trx</span>
                <span>scan barcode</span>
            </div>
        </div>

        <!-- 4. Transfer Bank -->
        <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-sm" style="border-left: 4px solid #0284c7 !important;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">🏦 Transfer Bank</span>
                    <div class="fs-6 font-extrabold text-sky-900 font-mono mt-0.5">
                        Rp {{ number_format($paymentSummary['transfer_total'] ?? 0, 0, ',', '.') }}
                    </div>
                </div>
                <div class="w-8 h-8 rounded-lg bg-sky-50 text-sky-700 d-flex align-items-center justify-content-center flex-shrink-0">
                    <i class="fa-solid fa-building-columns text-xs"></i>
                </div>
            </div>
            <div class="text-[11px] text-slate-500 mt-2 d-flex align-items-center gap-1 font-medium">
                <span class="badge bg-sky-100 text-sky-800 text-[10px] px-1.5 py-0.5 font-bold">{{ $paymentSummary['transfer_count'] ?? 0 }} Trx</span>
                <span>rekening BCA/Bank</span>
            </div>
        </div>

        <!-- 5. Sisa Piutang -->
        <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-sm" style="border-left: 4px solid #d97706 !important;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider block">⏳ Sisa Piutang (DP)</span>
                    <div class="fs-6 font-extrabold text-amber-900 font-mono mt-0.5">
                        Rp {{ number_format($paymentSummary['total_receivables'] ?? 0, 0, ',', '.') }}
                    </div>
                </div>
                <div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-700 d-flex align-items-center justify-content-center flex-shrink-0">
                    <i class="fa-solid fa-clock-rotate-left text-xs"></i>
                </div>
            </div>
            <div class="text-[11px] text-slate-500 mt-2 d-flex align-items-center gap-1 font-medium">
                <a href="{{ route('sales.receivables') }}" class="text-amber-700 hover:underline font-bold text-[10px]">
                    Lihat Buku Piutang &rarr;
                </a>
            </div>
        </div>
    </div>

    <!-- Status Filter Tabs: Faktur Penjualan vs Draft Kasir vs Refund -->
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
        <div class="d-flex align-items-center gap-1.5">
            <a href="{{ route('sales.index', array_merge(request()->query(), ['status' => 'sales'])) }}" 
               class="btn btn-sm {{ ($statusFilter ?? 'sales') === 'sales' || empty($statusFilter) ? 'btn-primary font-bold shadow-sm' : 'btn-light border text-slate-600' }} rounded-pill px-3 py-1.5 text-xs d-inline-flex align-items-center gap-1.5">
                <i class="fa-solid fa-receipt"></i>
                <span>Faktur Penjualan (Selesai & DP)</span>
            </a>
            <a href="{{ route('sales.index', array_merge(request()->query(), ['status' => 'draft'])) }}" 
               class="btn btn-sm {{ ($statusFilter ?? 'sales') === 'draft' ? 'btn-warning font-bold shadow-sm text-amber-950' : 'btn-light border text-slate-600' }} rounded-pill px-3 py-1.5 text-xs d-inline-flex align-items-center gap-1.5">
                <i class="fa-solid fa-file-pen"></i>
                <span>Draft Kasir Pending</span>
                @if(($pendingDraftCount ?? 0) > 0)
                    <span class="badge {{ ($statusFilter ?? 'sales') === 'draft' ? 'bg-amber-950 text-white' : 'bg-amber-500 text-white' }} rounded-pill px-1.5 py-0.5 text-[10px]">{{ $pendingDraftCount }}</span>
                @endif
            </a>
            <a href="{{ route('sales.index', array_merge(request()->query(), ['status' => 'refunded'])) }}" 
               class="btn btn-sm {{ ($statusFilter ?? 'sales') === 'refunded' ? 'btn-danger font-bold shadow-sm text-white' : 'btn-light border text-slate-600' }} rounded-pill px-3 py-1.5 text-xs d-inline-flex align-items-center gap-1.5">
                <i class="fa-solid fa-rotate-left"></i>
                <span>Refund / Dibatalkan</span>
                @if(($refundedCount ?? 0) > 0)
                    <span class="badge {{ ($statusFilter ?? 'sales') === 'refunded' ? 'bg-white text-rose-700' : 'bg-rose-500 text-white' }} rounded-pill px-1.5 py-0.5 text-[10px]">{{ $refundedCount }}</span>
                @endif
            </a>
        </div>
        @if(($statusFilter ?? 'sales') === 'draft')
            <div class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-pill px-3 py-1 font-medium d-inline-flex align-items-center gap-1.5">
                <i class="fa-solid fa-circle-info text-amber-600"></i>
                <span>Draft kasir adalah antrean pesanan yang belum dibayar / belum masuk omset.</span>
            </div>
        @elseif(($statusFilter ?? 'sales') === 'refunded')
            <div class="text-xs text-rose-700 bg-rose-50 border border-rose-200 rounded-pill px-3 py-1 font-medium d-inline-flex align-items-center gap-1.5">
                <i class="fa-solid fa-circle-info text-rose-600"></i>
                <span>Daftar pesanan yang di-refund / dibatalkan. Transaksi ini tidak dihitung dalam omset kas toko.</span>
            </div>
        @endif
    </div>

    <!-- Filter Control Toolbar -->
    <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2">
        <!-- Timeframe Preset Buttons -->
        <div class="d-flex flex-wrap align-items-center gap-1">
            <span class="text-xs font-bold text-slate-500 me-1 uppercase text-[10px]">Periode:</span>
            
            <a href="{{ route('sales.index', array_merge(request()->query(), ['period' => 'today', 'date_from' => null, 'date_to' => null])) }}" 
               class="btn btn-sm {{ ($period === 'today' || empty($period)) ? 'btn-primary font-bold' : 'btn-light border text-slate-700' }} py-1 px-2.5 text-xs rounded-pill">
                📅 Hari Ini
            </a>
            <a href="{{ route('sales.index', array_merge(request()->query(), ['period' => 'yesterday', 'date_from' => null, 'date_to' => null])) }}" 
               class="btn btn-sm {{ $period === 'yesterday' ? 'btn-primary font-bold' : 'btn-light border text-slate-700' }} py-1 px-2.5 text-xs rounded-pill">
                Kemarin
            </a>
            <a href="{{ route('sales.index', array_merge(request()->query(), ['period' => '7days', 'date_from' => null, 'date_to' => null])) }}" 
               class="btn btn-sm {{ $period === '7days' ? 'btn-primary font-bold' : 'btn-light border text-slate-700' }} py-1 px-2.5 text-xs rounded-pill">
                7 Hari Terakhir
            </a>
            <a href="{{ route('sales.index', array_merge(request()->query(), ['period' => 'monthly', 'month' => date('n'), 'year' => date('Y'), 'date_from' => null, 'date_to' => null])) }}" 
               class="btn btn-sm {{ ($period === 'this_month' || $period === 'monthly') ? 'btn-primary font-bold' : 'btn-light border text-slate-700' }} py-1 px-2.5 text-xs rounded-pill">
                Bulan Ini
            </a>
            <a href="{{ route('sales.index', array_merge(request()->query(), ['period' => 'all', 'date_from' => null, 'date_to' => null])) }}" 
               class="btn btn-sm {{ $period === 'all' ? 'btn-primary font-bold' : 'btn-light border text-slate-700' }} py-1 px-2.5 text-xs rounded-pill">
                Semua Riwayat
            </a>
        </div>

        <!-- Filter Dropdowns (Payment Method, Branch) -->
        <form method="GET" action="{{ route('sales.index') }}" class="d-flex align-items-center gap-2 flex-wrap">
            <input type="hidden" name="period" value="{{ $period }}">
            <input type="hidden" name="month" value="{{ $selectedMonth ?? date('n') }}">
            <input type="hidden" name="year" value="{{ $selectedYear ?? date('Y') }}">
            <input type="hidden" name="status" value="{{ $statusFilter ?? 'sales' }}">

            <!-- Filter Metode Pembayaran -->
            <select name="payment_method" onchange="this.form.submit()" class="form-select form-select-sm text-xs font-semibold py-1" style="width: auto;">
                <option value="all" {{ request('payment_method') === 'all' || !request('payment_method') ? 'selected' : '' }}>Semua Metode (Cash, QRIS, TF, Split)</option>
                <option value="Cash" {{ request('payment_method') === 'Cash' ? 'selected' : '' }}>💵 Cash (Tunai)</option>
                <option value="QRIS" {{ request('payment_method') === 'QRIS' ? 'selected' : '' }}>📱 QRIS</option>
                <option value="Transfer" {{ request('payment_method') === 'Transfer' ? 'selected' : '' }}>🏦 Transfer Bank</option>
                <option value="Split" {{ request('payment_method') === 'Split' ? 'selected' : '' }}>🔀 Split Payment</option>
            </select>

            @if(auth()->user()->isOwner() || auth()->user()->isSuperAdmin())
                <select name="branch_id" onchange="this.form.submit()" class="form-select form-select-sm text-xs font-semibold py-1" style="width: auto;">
                    <option value="all" {{ ($branchId ?? 'all') === 'all' ? 'selected' : '' }}>Semua Cabang Toko</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ ($branchId ?? '') == $b->id ? 'selected' : '' }}>{{ $b->nama_cabang }}</option>
                    @endforeach
                </select>
            @endif
        </form>
    </div>

    <!-- Siklus Bulanan Kalender (Januari - Desember) Navigation -->
    @include('partials.monthly-lifecycle-bar', [
        'selectedMonth' => $selectedMonth ?? date('n'),
        'selectedYear' => $selectedYear ?? date('Y'),
        'period' => 'monthly',
        'route' => 'sales.index',
        'extraParams' => [
            'period' => 'monthly',
            'status' => $statusFilter ?? 'sales',
            'payment_method' => request('payment_method'),
            'branch_id' => $branchId ?? 'all'
        ]
    ])

    <!-- Main Sheet -->
    <div class="o_form_sheet p-0 overflow-hidden bg-white">
        <!-- View Mode 1: Table List View -->
        <div class="table-view-container">
            <div class="table-responsive">
                <table class="table table-hover o_list_table mb-0" id="main-table">
                    <thead>
                        <tr>
                            <th style="width: 40px;" class="ps-3 text-center no-sort">
                                <input type="checkbox" class="form-check-input">
                            </th>
                            <th class="sortable">Nomor Invoice</th>
                            <th class="sortable">Tanggal & Jam</th>
                            <th class="sortable">Cabang Toko</th>
                            <th class="sortable">Petugas Kasir</th>
                            <th class="sortable text-end">Total Pembayaran</th>
                            <th class="sortable text-center">Metode & Status</th>
                            <th class="text-center no-sort" style="width: 140px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $trx)
                            @php
                                $invItems = $trx->transactionDetails->map(function($d) {
                                    return [
                                        'material_name' => $d->item_name,
                                        'dimension_text' => $d->dimension_text ?? ($d->fixed_length_m ? ($d->fixed_length_m . 'm x ' . $d->custom_width_cm . 'cm') : null),
                                        'qty_ordered' => $d->qty_ordered,
                                        'selling_price' => $d->selling_price,
                                        'subtotal' => $d->qty_ordered * $d->selling_price,
                                    ];
                                });
                                $paymentsList = $trx->payments && $trx->payments->count() > 0
                                    ? $trx->payments->sortBy('created_at')->map(fn($p) => [
                                        'date' => $p->created_at->format('d M Y H:i'),
                                        'method' => $p->payment_method,
                                        'amount' => (float) $p->amount,
                                        'note' => $p->reference_note ?: 'Pembayaran',
                                    ])->values()->all()
                                    : ($trx->cashTransactions ? $trx->cashTransactions->where('tipe', 'masuk')->sortBy('tanggal')->map(fn($c) => [
                                        'date' => $c->tanggal ? \Carbon\Carbon::parse($c->tanggal)->format('d M Y') : '-',
                                        'method' => $trx->payment_method,
                                        'amount' => (float) $c->jumlah,
                                        'note' => $c->keterangan ?: 'Pembayaran Kas',
                                    ])->values()->all() : []);

                                $invPayload = [
                                    'invoice_number' => $trx->invoice_number,
                                    'created_at' => $trx->created_at->format('d M Y H:i'),
                                    'cashier_name' => $trx->user->full_name ?: ($trx->user->username ?? 'Kasir'),
                                    'branch_name' => $trx->branch->nama_cabang ?? 'Pusat',
                                    'branch_bank_name' => $trx->branch->bank_name ?? null,
                                    'branch_bank_account' => $trx->branch->bank_account_number ?? null,
                                    'branch_bank_holder' => $trx->branch->bank_account_holder ?? null,
                                    'branch_transfer_note' => $trx->branch->transfer_note ?? null,
                                    'payment_method' => $trx->payment_method ?? 'Cash',
                                    'payment_status' => $trx->payment_status,
                                    'order_status' => $trx->order_status,
                                    'total_price' => $trx->total_price,
                                    'paid_amount' => $trx->paid_amount,
                                    'remaining_amount' => $trx->remaining_amount,
                                    'customer_name' => $trx->customer_name,
                                    'customer_phone' => $trx->customer_phone,
                                    'due_date' => $trx->due_date ? $trx->due_date->format('d M Y') : null,
                                    'production_notes' => $trx->production_notes,
                                    'items' => $invItems,
                                    'payments' => $paymentsList
                                ];
                            @endphp
                            <tr class="search-row {{ ($trx->is_older_settled ?? false) ? 'table-success bg-emerald-50/40' : '' }}">
                                <td class="ps-3 text-center">
                                    <input type="checkbox" class="form-check-input">
                                </td>
                                <td>
                                    <button type="button" 
                                            class="btn btn-link p-0 fw-bold font-mono text-blue-700 text-decoration-none hover:underline d-inline-flex align-items-center gap-1.5"
                                            onclick='openSnaprintInvoice(@json($invPayload))'>
                                        <i class="fa-solid fa-file-invoice text-blue-600 text-xs"></i>
                                        <span>{{ $trx->invoice_number }}</span>
                                    </button>
                                    @if($trx->is_older_settled ?? false)
                                        <div class="text-[10px] text-emerald-700 font-bold d-flex align-items-center gap-1 mt-0.5">
                                            <i class="fa-solid fa-hand-holding-dollar"></i>
                                            <span>Pelunasan Piutang</span>
                                        </div>
                                    @endif
                                    @if($trx->customer_name)
                                        <div class="text-[10px] text-slate-500 font-medium">
                                            <i class="fa-solid fa-user text-slate-400 me-0.5"></i> {{ $trx->customer_name }}
                                        </div>
                                    @endif
                                    @if($trx->isRefunded() && $trx->production_notes)
                                        <div class="mt-1.5 p-1.5 bg-rose-50 border border-rose-200 rounded text-[10.5px] text-rose-900 leading-snug">
                                            <div class="fw-bold text-rose-700 d-flex align-items-center gap-1">
                                                <i class="fa-solid fa-note-sticky"></i> Catatan Refund:
                                            </div>
                                            <div class="mt-0.5 text-slate-700 whitespace-pre-line">{{ $trx->production_notes }}</div>
                                        </div>
                                    @endif
                                </td>
                                <td class="text-slate-600 text-xs">
                                    <div class="fw-bold text-slate-900">{{ ($trx->effective_date ?? $trx->created_at)->format('d M Y, H:i') }}</div>
                                    @if($trx->is_older_settled ?? false)
                                        <div class="text-[10px] text-slate-400">
                                            Nota Awal: {{ $trx->created_at->format('d M Y') }}
                                        </div>
                                        <span class="badge bg-emerald-100 text-emerald-800 border border-emerald-300 text-[9px] font-bold mt-0.5">
                                            <i class="fa-solid fa-clock-rotate-left me-0.5"></i> Pelunasan Hari Ini
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-slate-100 text-slate-700 border text-[11px] font-normal">
                                        {{ $trx->branch->nama_cabang ?? 'Pusat' }}
                                    </span>
                                </td>
                                <td class="text-slate-700 text-xs">
                                    <i class="fa-solid fa-user-circle text-slate-400 me-1"></i>
                                    {{ ($trx->settle_user ?? $trx->user)->full_name ?: (($trx->settle_user ?? $trx->user)->username ?? 'Kasir') }}
                                </td>
                                <td class="text-end font-mono">
                                    @if($trx->is_older_settled ?? false)
                                        <div class="fw-bold text-emerald-800">
                                            + Rp {{ number_format($trx->period_settled_amount, 0, ',', '.') }}
                                            <span class="badge bg-emerald-100 text-emerald-900 border border-emerald-300 text-[9px] ms-0.5">Pelunasan Masuk</span>
                                        </div>
                                        <div class="text-[10px] text-slate-500 font-normal">
                                            Total Faktur: Rp {{ number_format($trx->total_price, 0, ',', '.') }}
                                        </div>
                                        <div class="text-[10px] text-slate-400">
                                            DP ({{ $trx->created_at->format('d M') }}): Rp {{ number_format($trx->total_price - $trx->period_settled_amount, 0, ',', '.') }}
                                        </div>
                                    @elseif($trx->order_status === 'cancelled' || $trx->payment_status === 'REFUNDED')
                                        <div class="fw-bold text-slate-400 text-decoration-line-through">
                                            Rp {{ number_format($trx->total_price, 0, ',', '.') }}
                                        </div>
                                        <div class="text-[10px] text-rose-600 font-semibold">
                                            (Refund / Dibatalkan)
                                        </div>
                                    @elseif($trx->order_status === 'draft')
                                        <div class="fw-bold text-slate-500">
                                            Rp {{ number_format($trx->total_price, 0, ',', '.') }}
                                        </div>
                                        <div class="text-[10px] text-amber-600 font-semibold">
                                            (Draft Belum Bayar)
                                        </div>
                                    @elseif($trx->remaining_amount > 0)
                                        <div class="fw-bold text-emerald-800">
                                            Rp {{ number_format($trx->paid_amount, 0, ',', '.') }}
                                            <span class="badge bg-amber-100 text-amber-900 border border-amber-300 text-[9px] ms-0.5">DP Masuk</span>
                                        </div>
                                        <div class="text-[10px] text-slate-500 font-normal">
                                            Total: Rp {{ number_format($trx->total_price, 0, ',', '.') }} | <span class="text-rose-600 font-medium">Sisa: Rp {{ number_format($trx->remaining_amount, 0, ',', '.') }}</span>
                                        </div>
                                    @else
                                        <div class="fw-bold text-blue-900">
                                            Rp {{ number_format($trx->total_price, 0, ',', '.') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-center">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        @if($trx->order_status === 'cancelled' || $trx->payment_status === 'REFUNDED')
                                            <span class="badge bg-rose-100 text-rose-800 border border-rose-300 px-2 py-0.5 text-[10px] font-bold">
                                                <i class="fa-solid fa-rotate-left me-0.5"></i> DIBATALKAN / REFUND
                                            </span>
                                        @elseif($trx->order_status === 'draft')
                                            <span class="badge bg-amber-100 text-amber-900 border border-amber-300 px-2 py-0.5 text-[10px] font-bold">
                                                <i class="fa-solid fa-file-pen me-0.5"></i> DRAFT KASIR
                                            </span>
                                        @else
                                            <span class="badge bg-light text-slate-800 border px-2 py-0.5 text-[11px] font-mono">
                                                @if($trx->payment_method === 'Cash')
                                                    💵 CASH
                                                @elseif($trx->payment_method === 'QRIS')
                                                    📱 QRIS
                                                @elseif($trx->payment_method === 'Transfer')
                                                    🏦 TF BANK
                                                @elseif(str_starts_with(strtolower($trx->payment_method ?? ''), 'split'))
                                                    🔀 {{ strtoupper($trx->payment_method) }}
                                                @else
                                                    {{ strtoupper($trx->payment_method) }}
                                                @endif
                                            </span>
                                            @if($trx->isPaid())
                                                @php
                                                    $hasSettlement = ($trx->is_older_settled ?? false) || ($trx->cashTransactions && $trx->cashTransactions->where('tipe', 'masuk')->filter(fn($c) => str_contains($c->keterangan, 'Pelunasan'))->isNotEmpty());
                                                @endphp
                                                @if($hasSettlement)
                                                    <span class="badge bg-emerald-100 text-emerald-900 border border-emerald-300 px-2 py-0.5 text-[10px] font-bold" title="Lunas melalui Pelunasan Piutang">
                                                        <i class="fa-solid fa-check-double me-0.5"></i> LUNAS (PELUNASAN)
                                                    </span>
                                                @else
                                                    <span class="badge bg-emerald-100 text-emerald-800 border border-emerald-300 px-2 py-0.5 text-[10px] font-bold">
                                                        PAID
                                                    </span>
                                                @endif
                                            @elseif($trx->isPartial())
                                                <span class="badge bg-rose-100 text-rose-800 border border-rose-300 px-2 py-0.5 text-[10px] font-bold" title="Sisa Piutang: Rp {{ number_format($trx->remaining_amount, 0, ',', '.') }}">
                                                    <i class="fa-solid fa-clock-rotate-left me-0.5"></i> UNPAID (DP)
                                                </span>
                                            @else
                                                <span class="badge bg-rose-100 text-rose-800 border border-rose-300 px-2 py-0.5 text-[10px] font-bold">
                                                    <i class="fa-solid fa-circle-xmark me-0.5"></i> UNPAID
                                                </span>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        @if($trx->order_status === 'draft')
                                            <a href="{{ route('pos.index') }}" class="btn btn-sm btn-primary py-0 px-2 text-xs font-semibold" title="Buka Kasir POS untuk Pelunasan">
                                                <i class="fa-solid fa-cash-register me-1"></i> Bayar
                                            </a>
                                        @endif
                                        @if($trx->customer_phone)
                                            <button type="button" class="btn btn-sm btn-outline-success py-0 px-2 text-emerald-600" title="Kirim Berkas PDF ke WhatsApp ({{ $trx->customer_phone }})" onclick='openWhatsAppReceipt("{{ $trx->customer_phone }}", @json($invPayload))'>
                                                <i class="fa-brands fa-whatsapp text-xs"></i>
                                            </button>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-light border py-0 px-2 text-blue-700" title="Buka Dokumen Faktur" onclick='openSnaprintInvoice(@json($invPayload))'>
                                            <i class="fa-solid fa-file-invoice text-xs"></i>
                                        </button>
                                        <a href="{{ route('sales.receipt', $trx->id) }}" class="btn btn-sm btn-outline-secondary py-0 px-2" title="Cetak Struk Thermal POS" target="_blank">
                                            <i class="fa-solid fa-receipt text-xs"></i>
                                        </a>
                                        @if(auth()->user()->isSuperAdmin() || auth()->user()->isOwner())
                                            @if(!$trx->isRefunded())
                                                <a href="{{ route('sales.edit', $trx->id) }}" class="btn btn-sm btn-outline-warning py-0 px-2 text-amber-700" title="Edit Transaksi (Super Admin)">
                                                    <i class="fa-solid fa-pen-to-square text-xs"></i>
                                                </a>
                                            @endif
                                        @endif
                                        @php
                                            $canRefund = !$trx->isRefunded() && (
                                                auth()->user()->isSuperAdmin() || 
                                                auth()->user()->isOwner() || 
                                                (auth()->user()->username === 'KINGAshabil') ||
                                                (auth()->user()->isManager() && (auth()->user()->branch_id === null || auth()->user()->branch_id == $trx->branch_id)) ||
                                                (auth()->user()->isCashier() && (auth()->user()->branch_id === null || auth()->user()->branch_id == $trx->branch_id)) ||
                                                ($trx->order_status === 'draft' && $trx->user_id === auth()->id())
                                            );
                                        @endphp
                                        @if($canRefund)
                                            <form action="{{ route('sales.refund', $trx->id) }}" method="POST" class="d-inline" onsubmit="return confirmRefundOrder(event, this, '{{ $trx->invoice_number }}', {{ $trx->order_status === 'draft' ? 'true' : 'false' }}, {{ (float)$trx->paid_amount }});">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-danger py-0 px-2" type="submit" title="{{ $trx->order_status === 'draft' ? 'Hapus Draft Pesanan' : 'Refund & Batalkan Transaksi' }}">
                                                    <i class="fa-solid {{ $trx->order_status === 'draft' ? 'fa-trash-can' : 'fa-rotate-left' }} text-xs"></i>
                                                </button>
                                            </form>
                                        @elseif($trx->isRefunded())
                                            <span class="badge bg-rose-50 text-rose-600 border border-rose-200 py-1 px-1.5 text-[10px]" title="{{ $trx->production_notes }}">
                                                <i class="fa-solid fa-ban"></i> Refunded
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <div class="p-4">
                                        <i class="fa-solid fa-receipt fs-1 text-slate-300 mb-2"></i>
                                        <p class="mb-0 fw-semibold">{{ ($statusFilter ?? 'sales') === 'draft' ? 'Tidak ada draft kasir yang menunggu pembayaran.' : 'Tidak ada data transaksi pada filter periode ini.' }}</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- View Mode 2: Kanban Cards -->
        <div class="grid-view-container d-none p-4 bg-slate-50 border-top">
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                @forelse($transactions as $trx)
                    @php
                        $invItems = $trx->transactionDetails->map(function($d) {
                            return [
                                'material_name' => $d->item_name,
                                'dimension_text' => $d->dimension_text ?? ($d->fixed_length_m ? ($d->fixed_length_m . 'm x ' . $d->custom_width_cm . 'cm') : null),
                                'qty_ordered' => $d->qty_ordered,
                                'selling_price' => $d->selling_price,
                                'subtotal' => $d->qty_ordered * $d->selling_price,
                            ];
                        });
                        $paymentsList = $trx->payments && $trx->payments->count() > 0
                            ? $trx->payments->sortBy('created_at')->map(fn($p) => [
                                'date' => $p->created_at->format('d M Y H:i'),
                                'method' => $p->payment_method,
                                'amount' => (float) $p->amount,
                                'note' => $p->reference_note ?: 'Pembayaran',
                            ])->values()->all()
                            : ($trx->cashTransactions ? $trx->cashTransactions->where('tipe', 'masuk')->sortBy('tanggal')->map(fn($c) => [
                                'date' => $c->tanggal ? \Carbon\Carbon::parse($c->tanggal)->format('d M Y') : '-',
                                'method' => $trx->payment_method,
                                'amount' => (float) $c->jumlah,
                                'note' => $c->keterangan ?: 'Pembayaran Kas',
                            ])->values()->all() : []);

                        $invPayload = [
                            'invoice_number' => $trx->invoice_number,
                            'created_at' => $trx->created_at->format('d M Y H:i'),
                            'cashier_name' => $trx->user->full_name ?: ($trx->user->username ?? 'Kasir'),
                            'branch_name' => $trx->branch->nama_cabang ?? 'Pusat',
                            'branch_bank_name' => $trx->branch->bank_name ?? null,
                            'branch_bank_account' => $trx->branch->bank_account_number ?? null,
                            'branch_bank_holder' => $trx->branch->bank_account_holder ?? null,
                            'branch_transfer_note' => $trx->branch->transfer_note ?? null,
                            'payment_method' => $trx->payment_method ?? 'Cash',
                            'payment_status' => $trx->payment_status,
                            'order_status' => $trx->order_status,
                            'total_price' => $trx->total_price,
                            'paid_amount' => $trx->paid_amount,
                            'remaining_amount' => $trx->remaining_amount,
                            'customer_name' => $trx->customer_name,
                            'customer_phone' => $trx->customer_phone,
                            'due_date' => $trx->due_date ? $trx->due_date->format('d M Y') : null,
                            'production_notes' => $trx->production_notes,
                            'items' => $invItems,
                            'payments' => $paymentsList
                        ];
                    @endphp
                    <div class="o_kanban_record bg-white border rounded p-3 shadow-sm hover:shadow transition search-card {{ ($trx->is_older_settled ?? false) ? 'border-success' : '' }}" style="border-left: 4px solid {{ ($trx->is_older_settled ?? false) ? '#059669' : 'var(--o-accent-color)' }} !important;">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <button type="button" 
                                    class="btn btn-link p-0 font-mono fw-bold text-slate-900 text-xs text-decoration-none text-start hover:underline"
                                    onclick='openSnaprintInvoice(@json($invPayload))'>
                                {{ $trx->invoice_number }}
                            </button>
                            @if($trx->order_status === 'cancelled' || $trx->payment_status === 'REFUNDED')
                                <span class="badge bg-rose-100 text-rose-800 border border-rose-300 text-[10px] font-bold">
                                    <i class="fa-solid fa-rotate-left me-0.5"></i> REFUNDED
                                </span>
                            @elseif($trx->is_older_settled ?? false)
                                <span class="badge bg-emerald-100 text-emerald-900 border border-emerald-300 text-[10px] font-bold">
                                    LUNAS (PELUNASAN)
                                </span>
                            @elseif($trx->isPaid())
                                <span class="badge bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                                    PAID
                                </span>
                            @elseif($trx->isPartial())
                                <span class="badge bg-rose-100 text-rose-800 border border-rose-300 text-[10px] font-bold" title="Sisa Piutang: Rp {{ number_format($trx->remaining_amount, 0, ',', '.') }}">
                                    UNPAID (DP)
                                </span>
                            @else
                                <span class="badge bg-rose-100 text-rose-800 border border-rose-300 text-[10px] font-bold">
                                    UNPAID
                                </span>
                            @endif
                        </div>
                        <div class="text-xs text-slate-500 mb-1">
                            {{ $trx->created_at->format('d M Y, H:i') }}
                        </div>
                        @if($trx->customer_name)
                            <div class="text-xs font-semibold text-slate-800 mb-1">
                                Client: {{ $trx->customer_name }}
                            </div>
                        @endif
                        @if($trx->isRefunded() && $trx->production_notes)
                            <div class="mt-1.5 mb-2 p-2 bg-rose-50 border border-rose-200 rounded text-xs text-rose-900 leading-snug">
                                <div class="fw-bold text-rose-700 d-flex align-items-center gap-1 mb-0.5">
                                    <i class="fa-solid fa-note-sticky"></i> Catatan Refund:
                                </div>
                                <div class="text-slate-800 whitespace-pre-line">{{ $trx->production_notes }}</div>
                            </div>
                        @endif
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                            <span class="badge bg-slate-100 text-slate-600 text-[10px]">
                                {{ $trx->branch->nama_cabang ?? 'Pusat' }}
                            </span>
                            <div class="d-flex gap-1">
                                @if($trx->customer_phone)
                                    <button type="button" class="btn btn-sm btn-light border border-success text-emerald-600 py-0 px-2 text-xs" title="Kirim Berkas PDF ke WhatsApp" onclick='openWhatsAppReceipt("{{ $trx->customer_phone }}", @json($invPayload))'>
                                        <i class="fa-brands fa-whatsapp"></i>
                                    </button>
                                @endif
                                <button type="button" class="btn btn-sm btn-light border py-0 px-2 text-xs" title="Buka Faktur" onclick='openSnaprintInvoice(@json($invPayload))'>
                                    <i class="fa-solid fa-file-invoice text-blue-600"></i>
                                </button>
                                <a href="{{ route('sales.receipt', $trx->id) }}" class="btn btn-sm btn-light border py-0 px-2 text-xs" title="Cetak Struk" target="_blank">
                                    <i class="fa-solid fa-receipt"></i>
                                </a>
                                @if(auth()->user()->isSuperAdmin() || auth()->user()->isOwner())
                                    @if(!$trx->isRefunded())
                                        <a href="{{ route('sales.edit', $trx->id) }}" class="btn btn-sm btn-light border border-warning text-amber-700 py-0 px-2 text-xs" title="Edit Transaksi">
                                            <i class="fa-solid fa-pen-to-square"></i>
                                        </a>
                                    @endif
                                @endif
                                @php
                                    $canRefundMobile = !$trx->isRefunded() && (
                                        auth()->user()->isSuperAdmin() || 
                                        auth()->user()->isOwner() || 
                                        (auth()->user()->username === 'KINGAshabil') ||
                                        (auth()->user()->isManager() && (auth()->user()->branch_id === null || auth()->user()->branch_id == $trx->branch_id)) ||
                                        (auth()->user()->isCashier() && (auth()->user()->branch_id === null || auth()->user()->branch_id == $trx->branch_id)) ||
                                        ($trx->order_status === 'draft' && $trx->user_id === auth()->id())
                                    );
                                @endphp
                                @if($canRefundMobile)
                                    <form action="{{ route('sales.refund', $trx->id) }}" method="POST" class="d-inline" onsubmit="return confirmRefundOrder(event, this, '{{ $trx->invoice_number }}', {{ $trx->order_status === 'draft' ? 'true' : 'false' }}, {{ (float)$trx->paid_amount }});">
                                        @csrf
                                        <button class="btn btn-sm btn-light border border-danger text-danger py-0 px-2 text-xs" type="submit" title="{{ $trx->order_status === 'draft' ? 'Hapus Draft Pesanan' : 'Refund & Batalkan Transaksi' }}">
                                            <i class="fa-solid {{ $trx->order_status === 'draft' ? 'fa-trash-can' : 'fa-rotate-left' }}"></i>
                                        </button>
                                    </form>
                                @elseif($trx->isRefunded())
                                    <span class="badge bg-rose-50 text-rose-600 border border-rose-200 py-0 px-1 text-[9px]" title="{{ $trx->production_notes }}">
                                        <i class="fa-solid fa-ban"></i> Refund
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-center py-5 text-muted">Belum ada transaksi pada periode ini.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
