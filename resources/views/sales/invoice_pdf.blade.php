<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Faktur {{ $transaction->invoice_number }} - Snaprint</title>
    <style>
        @page { margin: 16mm 14mm; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            color: #1e293b;
            line-height: 1.45;
            margin: 0;
            padding: 0;
        }
        table { width: 100%; border-collapse: collapse; }
        .header-table {
            border-bottom: 2px solid #1e3a8a;
            padding-bottom: 12px;
            margin-bottom: 16px;
        }
        .brand-title {
            font-size: 20px;
            font-weight: bold;
            color: #1e3a8a;
            margin: 0;
        }
        .brand-sub {
            font-size: 10px;
            color: #64748b;
            margin: 2px 0 0 0;
        }
        .status-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 5px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            border: 1.5px solid #059669;
            background: #ecfdf5;
            color: #047857;
        }
        .status-unpaid {
            border-color: #dc2626;
            background: #fef2f2;
            color: #b91c1c;
        }
        .status-partial {
            border-color: #d97706;
            background: #fffbeb;
            color: #b45309;
        }
        .status-refund {
            border-color: #9333ea;
            background: #faf5ff;
            color: #7e22ce;
        }
        .inv-title {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
            margin: 5px 0 2px 0;
        }
        .inv-no {
            font-size: 10.5px;
            color: #475569;
            font-family: DejaVu Sans Mono, monospace;
        }
        .info-box {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 10px 12px;
            margin-bottom: 16px;
        }
        .info-box td {
            padding: 2px 4px;
            vertical-align: top;
            font-size: 10.5px;
        }
        .items-table {
            margin-bottom: 14px;
        }
        .items-table th {
            background: #1e3a8a;
            color: #ffffff;
            padding: 7px 8px;
            font-size: 10px;
            text-transform: uppercase;
            border: 1px solid #1e3a8a;
            text-align: left;
        }
        .items-table td {
            padding: 7px 8px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            font-size: 10.5px;
        }
        .items-table tr:nth-child(even) td {
            background: #f8fafc;
        }
        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .bold { font-weight: bold; }
        .totals-wrap {
            width: 100%;
            margin-top: 6px;
        }
        .totals-wrap td {
            padding: 5px 8px;
            font-size: 11px;
        }
        .bank-box {
            background: #eff6ff;
            border: 1.5px solid #93c5fd;
            border-radius: 6px;
            padding: 9px 11px;
            color: #1e3a8a;
            font-size: 10px;
        }
        .bank-title {
            font-size: 9.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #1d4ed8;
            margin-bottom: 4px;
        }
        .bank-rek {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 13px;
            font-weight: bold;
            color: #0f172a;
            margin: 2px 0;
        }
        .bank-note {
            margin-top: 5px;
            padding-top: 5px;
            border-top: 1px solid #bfdbfe;
            font-size: 9.5px;
            color: #1e40af;
        }
        .total-row td {
            border-top: 1.5px solid #1e3a8a;
            font-size: 12.5px;
            font-weight: bold;
            color: #1e3a8a;
            background: #eff6ff;
        }
        .remain-row td {
            background: #fef2f2;
            color: #b91c1c;
            font-weight: bold;
            border: 1px solid #fca5a5;
        }
        .paid-row td {
            background: #ecfdf5;
            color: #047857;
            font-weight: bold;
            border: 1px solid #6ee7b7;
        }
        .section-box {
            margin-top: 16px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 10px 12px;
        }
        .section-title {
            font-size: 10.5px;
            font-weight: bold;
            color: #1e3a8a;
            margin-bottom: 6px;
            text-transform: uppercase;
        }
        .sub-table th {
            background: #e2e8f0;
            color: #334155;
            padding: 5px 6px;
            font-size: 9.5px;
            border: 1px solid #cbd5e1;
            text-align: left;
        }
        .sub-table td {
            padding: 5px 6px;
            font-size: 10px;
            border: 1px solid #cbd5e1;
        }
        .refund-box {
            margin-top: 14px;
            background: #faf5ff;
            border: 1.5px solid #c084fc;
            border-radius: 6px;
            padding: 8px 12px;
            color: #6b21a8;
            font-size: 10.5px;
        }
        .footer {
            margin-top: 26px;
            padding-top: 10px;
            border-top: 1px solid #cbd5e1;
            text-align: center;
            font-size: 9.5px;
            color: #64748b;
        }
    </style>
</head>
<body>
@php
    $payStatus = strtoupper($transaction->payment_status ?: 'PAID');
    $isCancelled = in_array(strtolower($transaction->order_status ?? ''), ['cancelled', 'refunded']);
    $isPartial = ($payStatus === 'PARTIAL' || (float) $transaction->remaining_amount > 0 && (float) $transaction->paid_amount > 0);
    $isUnpaid = ($payStatus === 'UNPAID' || ((float) $transaction->remaining_amount > 0 && (float) $transaction->paid_amount <= 0));

    $badgeClass = 'status-badge';
    $badgeText = 'LUNAS (PAID)';
    if ($isCancelled) {
        $badgeClass .= ' status-refund';
        $badgeText = 'REFUND / DIBATALKAN';
    } elseif ($isPartial) {
        $badgeClass .= ' status-partial';
        $badgeText = 'DP / PARTIAL';
    } elseif ($isUnpaid) {
        $badgeClass .= ' status-unpaid';
        $badgeText = 'BELUM LUNAS (UNPAID)';
    }
@endphp

    <!-- Header -->
    <table class="header-table">
        <tr>
            <td style="width: 60%; vertical-align: middle;">
                <table>
                    <tr>
                        @if(!empty($logoBase64))
                        <td style="width: 54px; vertical-align: middle;">
                            <img src="{{ $logoBase64 }}" style="width: 46px; height: 46px; border-radius: 50%;" alt="Snaprint">
                        </td>
                        @endif
                        <td style="vertical-align: middle;">
                            <div class="brand-title">Snaprint</div>
                            <div class="brand-sub">Digital Printing &amp; Advertising Solutions</div>
                            <div class="brand-sub">
                                Cabang: <strong>{{ $transaction->branch->nama_cabang ?? 'Pusat' }}</strong>
                                @if(!empty($transaction->branch->telepon) && $transaction->branch->telepon !== '-')
                                    &bull; Telp: {{ $transaction->branch->telepon }}
                                @endif
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
            <td style="width: 40%; text-align: right; vertical-align: middle;">
                <span class="{{ $badgeClass }}">{{ $badgeText }}</span>
                <div class="inv-title">
                    FAKTUR INVOICE{{ $isPartial ? ' & SPK' : '' }}
                    @if(!empty($activePayment))
                        (SPLIT)
                    @endif
                </div>
                <div class="inv-no">No: {{ $transaction->invoice_number }}</div>
            </td>
        </tr>
    </table>

    <!-- Customer & Order Metadata -->
    <div class="info-box">
        <table>
            <tr>
                <td style="width: 55%;">
                    <strong>Pelanggan:</strong>
                    {{ !empty($activePayment?->payer_name) ? $activePayment->payer_name : ($transaction->customer_name ?: 'Pelanggan Umum') }}
                </td>
                <td style="width: 45%;">
                    <strong>Tanggal:</strong> {{ $transaction->created_at?->format('d M Y, H:i') }} WIB
                </td>
            </tr>
            <tr>
                <td>
                    <strong>WhatsApp / HP:</strong> {{ $transaction->customer_phone ?: '-' }}
                </td>
                <td>
                    <strong>Kasir:</strong> {{ $transaction->user->full_name ?: ($transaction->user->username ?? 'Kasir') }}
                </td>
            </tr>
            <tr>
                <td>
                    <strong>Metode Bayar:</strong> {{ !empty($activePayment) ? $activePayment->payment_method : ($transaction->payment_method ?: 'Cash') }}
                </td>
                <td>
                    <strong>Status Pesanan:</strong> {{ strtoupper($transaction->order_status ?: 'COMPLETED') }}
                </td>
            </tr>
        </table>
    </div>

    <!-- Line Items Table -->
    <table class="items-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 28px;">No</th>
                <th>Deskripsi Item / Pesanan</th>
                <th class="text-center" style="width: 56px;">Qty</th>
                <th class="text-right" style="width: 105px;">Harga Satuan</th>
                <th class="text-right" style="width: 115px;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transaction->transactionDetails as $idx => $d)
                @php
                    $subtotal = (float) $d->qty_ordered * (float) $d->selling_price;
                @endphp
                <tr>
                    <td class="text-center mono">{{ $idx + 1 }}</td>
                    <td>
                        <div class="bold">{{ $d->item_name }}</div>
                        @if(!empty($d->dimension_text))
                            <div style="font-size: 9.5px; color: #1e40af; font-weight: bold;">[{{ $d->dimension_text }}]</div>
                        @endif
                        @if($d->is_vendor_job && !empty($d->vendor_notes))
                            <div style="font-size: 9.5px; color: #64748b;">Catatan: {{ $d->vendor_notes }}</div>
                        @endif
                    </td>
                    <td class="text-center mono">{{ (float) $d->qty_ordered }}</td>
                    <td class="text-right mono">Rp {{ number_format((float) $d->selling_price, 0, ',', '.') }}</td>
                    <td class="text-right mono bold">Rp {{ number_format($subtotal, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td class="text-center mono">1</td>
                    <td class="bold">Transaksi Penjualan POS</td>
                    <td class="text-center mono">1</td>
                    <td class="text-right mono">Rp {{ number_format((float) $transaction->total_price, 0, ',', '.') }}</td>
                    <td class="text-right mono bold">Rp {{ number_format((float) $transaction->total_price, 0, ',', '.') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <!-- Bottom Row: Bank Transfer Info (Left) + Totals Summary (Right) -->
    <table style="margin-top: 8px;">
        <tr>
            <td style="width: 46%; vertical-align: top; padding-right: 12px;">
                @if($transaction->branch && $transaction->branch->hasBankAccount())
                    <div class="bank-box">
                        <div class="bank-title">Metode Pembayaran via Transfer</div>
                        <div class="bank-rek">{{ $transaction->branch->bank_name ?: 'Bank' }} : {{ $transaction->branch->bank_account_number }}</div>
                        <div>A/N : <strong>{{ $transaction->branch->bank_account_holder ?: 'Snaprint' }}</strong></div>
                        <div class="bank-note">
                            {{ $transaction->branch->transfer_note ?: 'Mohon kirimkan bukti transfernya agar bisa kami proses cetak ya ka' }}
                        </div>
                    </div>
                @endif
            </td>
            <td style="width: 54%; vertical-align: top;">
                <table class="totals-wrap">
        @if(!empty($activePayment))
            <tr>
                <td>Total Faktur Induk:</td>
                <td class="text-right mono">Rp {{ number_format((float) $transaction->total_price, 0, ',', '.') }}</td>
            </tr>
            <tr class="paid-row">
                <td>Porsi Pembayaran ({{ $activePayment->payer_name ?: 'Split' }}):</td>
                <td class="text-right mono">Rp {{ number_format((float) $activePayment->amount, 0, ',', '.') }}</td>
            </tr>
        @else
            @if((float) ($transaction->discount_amount ?? 0) > 0)
                <tr>
                    <td style="color: #64748b;">Subtotal Asli:</td>
                    <td class="text-right mono" style="color: #94a3b8; text-decoration: line-through;">
                        Rp {{ number_format((float) ($transaction->original_price ?: ($transaction->total_price + $transaction->discount_amount)), 0, ',', '.') }}
                    </td>
                </tr>
                <tr>
                    <td style="color: #059669; font-weight: bold;">Potongan / Diskon:</td>
                    <td class="text-right mono" style="color: #059669; font-weight: bold;">
                        - Rp {{ number_format((float) $transaction->discount_amount, 0, ',', '.') }}
                    </td>
                </tr>
            @endif

            <tr class="total-row">
                <td>Total Tagihan:</td>
                <td class="text-right mono">Rp {{ number_format((float) $transaction->total_price, 0, ',', '.') }}</td>
            </tr>

            @if($isPartial)
                <tr>
                    <td style="color: #059669; font-weight: bold;">Uang Muka (DP) Dibayar:</td>
                    <td class="text-right mono" style="color: #059669; font-weight: bold;">
                        Rp {{ number_format((float) $transaction->paid_amount, 0, ',', '.') }}
                    </td>
                </tr>
                <tr class="remain-row">
                    <td>Sisa Piutang (UNPAID):</td>
                    <td class="text-right mono">Rp {{ number_format((float) $transaction->remaining_amount, 0, ',', '.') }}</td>
                </tr>
            @elseif($isUnpaid)
                <tr class="remain-row">
                    <td>Sisa Pembayaran (UNPAID):</td>
                    <td class="text-right mono">Rp {{ number_format((float) ($transaction->remaining_amount ?: $transaction->total_price), 0, ',', '.') }}</td>
                </tr>
            @else
                <tr>
                    <td>Total Dibayar:</td>
                    <td class="text-right mono">Rp {{ number_format((float) ($transaction->paid_amount ?: $transaction->total_price), 0, ',', '.') }}</td>
                </tr>
                <tr class="paid-row">
                    <td>Status Pembayaran:</td>
                    <td class="text-right mono">{{ $badgeText }}</td>
                </tr>
            @endif
        @endif
                </table>
            </td>
        </tr>
    </table>

    <!-- Payment History (DP / Split Payments) -->
    @if($transaction->payments && $transaction->payments->count() > 0)
        <div class="section-box">
            <div class="section-title">Riwayat Pembayaran (DP / Split / Pelunasan)</div>
            <table class="sub-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 24px;">#</th>
                        <th style="width: 110px;">Tanggal &amp; Jam</th>
                        <th>Keterangan / Pembayar</th>
                        <th style="width: 85px;">Metode</th>
                        <th class="text-right" style="width: 105px;">Jumlah</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($transaction->payments->sortBy('created_at')->values() as $pIdx => $pay)
                        <tr>
                            <td class="text-center mono">{{ $pIdx + 1 }}</td>
                            <td class="mono">{{ $pay->created_at?->format('d/m/Y H:i') }}</td>
                            <td>
                                <strong>{{ $pay->reference_note ?: 'Pembayaran' }}</strong>
                                @if(!empty($pay->payer_name))
                                    — {{ $pay->payer_name }}
                                @endif
                            </td>
                            <td>{{ $pay->payment_method ?: 'Cash' }}</td>
                            <td class="text-right mono bold" style="color: #047857;">
                                Rp {{ number_format((float) $pay->amount, 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if(!empty($transaction->refund_reason))
        <div class="refund-box">
            <strong>Catatan Refund / Pembatalan:</strong> {{ $transaction->refund_reason }}
        </div>
    @endif

    <div class="footer">
        Terima kasih atas kepercayaan Anda mencetak di <strong>Snaprint Digital Printing</strong>!<br>
        Dokumen resmi ini digenerate otomatis oleh Snaprint ERP &bull; <strong>mysnaprint.com</strong> &bull; Snaprint "great spot to print"
    </div>
</body>
</html>
