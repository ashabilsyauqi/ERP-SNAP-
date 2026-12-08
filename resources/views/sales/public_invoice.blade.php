<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Faktur Penjualan - {{ $transaction->invoice_number }} - Snaprint</title>
    <!-- OpenGraph Metadata for WhatsApp Rich Link Preview Card -->
    <meta property="og:title" content="Faktur PDF #{{ $transaction->invoice_number }} - Snaprint">
    <meta property="og:description" content="Dokumen Resmi Faktur Penjualan Snaprint Digital Printing • Total: Rp {{ number_format($transaction->total_price, 0, ',', '.') }}">
    <meta property="og:image" content="{{ asset('images/logosnaprint.jpeg') }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="article">
    <!-- Tailwind CSS CDN for styling -->
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- html2pdf.js for 1-click true PDF download -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: white !important; padding: 0 !important; }
            .invoice-sheet { box-shadow: none !important; border: none !important; padding: 0 !important; width: 100% !important; max-width: 100% !important; }
        }
    </style>
</head>
<body class="bg-slate-200/70 text-slate-800 font-sans antialiased min-h-screen py-6 sm:py-10 px-3 sm:px-6">

    <!-- Top Action Floating Bar (No Print) -->
    <div class="max-w-4xl mx-auto mb-4 flex items-center justify-between no-print">
        <a href="javascript:window.close()" class="text-xs font-semibold text-slate-600 hover:text-slate-900 flex items-center gap-1.5 bg-white py-2 px-3.5 rounded-xl border border-slate-300 shadow-sm transition">
            <i class="fa-solid fa-arrow-left"></i> Kembali / Tutup
        </a>
        <div class="flex items-center gap-2">
            <a href="{{ route('invoices.pdf', array_filter(['invoice_number' => $transaction->invoice_number, 'payment_id' => !empty($activePayment) ? $activePayment->id : null])) }}" class="bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold py-2 px-4 rounded-xl shadow-sm flex items-center gap-1.5 transition cursor-pointer text-decoration-none">
                <i class="fa-solid fa-file-pdf"></i> Unduh Berkas PDF (A4)
            </a>
            <button type="button" onclick="window.print()" class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 text-xs font-bold py-2 px-4 rounded-xl shadow-sm flex items-center gap-1.5 transition cursor-pointer">
                <i class="fa-solid fa-print"></i> Cetak Dokumen
            </button>
        </div>
    </div>

    @if($transaction->payments && $transaction->payments->count() > 0)
        <!-- Split Bill Sub-Invoices Navigation Bar (No Print) -->
        <div class="max-w-4xl mx-auto mb-4 bg-white p-3 rounded-2xl border border-slate-300 shadow-sm flex flex-wrap items-center justify-between gap-2 no-print text-xs">
            <div class="flex items-center gap-2">
                <span class="font-bold text-indigo-900 flex items-center gap-1.5">
                    <i class="fa-solid fa-code-fork text-indigo-600"></i> Split Bill ({{ $transaction->payments->count() }} Faktur):
                </span>
                <span class="text-slate-500">Pilih dokumen yang ingin dilihat/dicetak:</span>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                <a href="{{ route('invoices.public', $transaction->invoice_number) }}" 
                    class="px-2.5 py-1.5 rounded-xl font-bold transition flex items-center gap-1 {{ empty($activePayment) ? 'bg-indigo-600 text-white shadow-sm' : 'bg-slate-100 hover:bg-slate-200 text-slate-700' }}">
                    <i class="fa-solid fa-file-invoice"></i> Faktur Induk (Gabungan)
                </a>
                @foreach($transaction->payments as $idx => $p)
                    @php 
                        $pLetter = chr(65 + $idx); 
                        $isActiveP = !empty($activePayment) && $activePayment->id === $p->id; 
                    @endphp
                    <a href="{{ route('invoices.public', ['invoice_number' => $transaction->invoice_number, 'payment_id' => $p->id]) }}" 
                        class="px-2.5 py-1.5 rounded-xl font-bold transition flex items-center gap-1 {{ $isActiveP ? 'bg-indigo-600 text-white shadow-sm' : 'bg-indigo-50 hover:bg-indigo-100 text-indigo-900 border border-indigo-200' }}">
                        <span>Faktur {{ $p->payer_name ?: ('Bill ' . $pLetter) }}</span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Main Printable Invoice Container (Paper Sheet Layout) -->
    <div id="invoice-printable" class="invoice-sheet max-w-4xl mx-auto bg-white rounded-2xl shadow-xl border border-slate-300/80 p-8 sm:p-12 relative overflow-hidden">
        
        @php
            $isPaid = $transaction->isPaid();
            $isPartial = $transaction->isPartial() || ((float)$transaction->paid_amount > 0 && (float)$transaction->remaining_amount > 0);
            $isUnpaid = !$isPaid && !$isPartial;
        @endphp

        <!-- Watermark Stamp Background -->
        @if($isUnpaid || $isPartial)
            <div class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden opacity-[0.06] select-none" style="z-index: 0;">
                <div class="text-[130px] font-black tracking-widest text-red-600 border-[10px] border-red-600 rounded-3xl px-14 py-4 -rotate-12 uppercase font-mono">
                    UNPAID
                </div>
            </div>
        @elseif($isPaid)
            <div class="pointer-events-none absolute inset-0 flex items-center justify-center overflow-hidden opacity-[0.06] select-none" style="z-index: 0;">
                <div class="text-[130px] font-black tracking-widest text-emerald-600 border-[10px] border-emerald-600 rounded-3xl px-14 py-4 -rotate-12 uppercase font-mono">
                    PAID
                </div>
            </div>
        @endif

        <!-- Header & Logo -->
        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center pb-6 border-b-2 border-blue-900 gap-4 relative z-10">
            <div class="flex items-center gap-3.5">
                <img src="{{ asset('images/logosnaprint.jpeg') }}" alt="Snaprint Logo" class="w-14 h-14 rounded-full object-cover border border-slate-200 shadow-sm" onerror="this.src='https://ui-avatars.com/api/?name=Snaprint&background=1e3a8a&color=fff'">
                <div>
                    <h1 class="text-2xl font-black text-blue-900 tracking-tight leading-none mb-1">SNAPRINT</h1>
                    <p class="text-xs text-slate-500 font-medium mb-0">Digital Printing & Advertising Solutions</p>
                    <p class="text-xs text-slate-600 font-semibold mt-0.5">Cabang: <span class="text-blue-950">{{ $transaction->branch->nama_cabang ?? 'Pusat' }}</span></p>
                </div>
            </div>
            
            <div class="text-left sm:text-right w-full sm:w-auto">
                @if($isUnpaid)
                    <div class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-50 border-2 border-red-600 text-red-700 font-black text-xs uppercase tracking-widest rounded-lg mb-1 shadow-sm whitespace-nowrap">
                        <i class="fa-solid fa-circle-xmark text-red-600"></i> UNPAID (BELUM BAYAR)
                    </div>
                @elseif($isPartial)
                    <div class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-50 border-2 border-red-600 text-red-700 font-black text-xs uppercase tracking-widest rounded-lg mb-1 shadow-sm whitespace-nowrap">
                        <i class="fa-solid fa-clock-rotate-left text-red-600"></i> UNPAID (SISA PIUTANG: Rp {{ number_format($transaction->remaining_amount, 0, ',', '.') }})
                    </div>
                @else
                    <div class="inline-flex items-center gap-1.5 px-3 py-1 bg-emerald-50 border-2 border-emerald-600 text-emerald-700 font-extrabold text-xs uppercase tracking-wider rounded-lg mb-1 shadow-sm whitespace-nowrap">
                        <i class="fa-solid fa-circle-check text-emerald-600"></i> LUNAS / PAID
                    </div>
                @endif

                @if($activePayment)
                    <div class="text-lg font-black text-slate-900 mt-1">FAKTUR SPLIT BILL &bull; {{ strtoupper($activePayment->payer_name) }}</div>
                    <div class="text-xs font-mono font-bold text-indigo-700">Sub-Faktur: {{ $transaction->invoice_number }}-{{ chr(65 + $transaction->payments->search($activePayment)) }}</div>
                    <div class="text-[10.5px] font-mono text-slate-400">Transaksi Induk: #{{ $transaction->invoice_number }}</div>
                @else
                    <div class="text-lg font-black text-slate-900 mt-1">FAKTUR / INVOICE {{ $isPartial ? '& SPK' : '' }}</div>
                    <div class="text-xs font-mono font-bold text-slate-500">No: {{ $transaction->invoice_number }}</div>
                @endif
            </div>
        </div>

        <!-- Customer & Order Information Box -->
        <div class="bg-slate-50 rounded-xl border border-slate-200/80 p-4 my-6 text-xs">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <span class="text-slate-400 font-bold uppercase tracking-wider block text-[10px]">Pelanggan / Customer</span>
                    @if($activePayment)
                        <strong class="text-slate-900 text-sm block">{{ $activePayment->payer_name }}</strong>
                        <span class="text-indigo-700 font-semibold text-[11px] block mt-0.5">
                            <i class="fa-solid fa-code-fork me-1"></i>Pembayar Split Bill dari Pesanan Induk #{{ $transaction->invoice_number }}
                        </span>
                    @else
                        <strong class="text-slate-900 text-sm block">{{ $transaction->customer_name ?: 'Pelanggan Umum' }}</strong>
                        @if($transaction->customer_phone)
                            <span class="text-slate-600 font-mono"><i class="fa-brands fa-whatsapp text-emerald-600 me-1"></i>{{ $transaction->customer_phone }}</span>
                        @endif
                    @endif
                </div>
                <div class="sm:text-right">
                    <span class="text-slate-400 font-bold uppercase tracking-wider block text-[10px]">Detail Transaksi</span>
                    <span class="text-slate-700 block">Tanggal: <strong>{{ $transaction->created_at->format('d M Y H:i') }}</strong></span>
                    <span class="text-slate-700 block">Metode Bayar: <strong>{{ $activePayment ? $activePayment->payment_method : $transaction->payment_method }}</strong></span>
                    <span class="text-slate-700 block">Petugas: <strong>{{ $transaction->user->full_name ?? ($transaction->user->username ?? 'Kasir') }}</strong></span>
                </div>
            </div>

            @if($transaction->due_date || $transaction->production_notes)
                <div class="mt-3 pt-3 border-t border-slate-200/80 grid grid-cols-1 sm:grid-cols-2 gap-2">
                    @if($transaction->due_date)
                        <div>
                            <span class="text-slate-500 font-semibold">Estimasi Selesai (Deadline):</span>
                            <strong class="text-rose-700 block">{{ \Carbon\Carbon::parse($transaction->due_date)->format('d F Y') }}</strong>
                        </div>
                    @endif
                    @if($transaction->production_notes)
                        <div>
                            <span class="text-slate-500 font-semibold">Catatan SPK / Finishing:</span>
                            <p class="text-slate-800 italic mb-0">{{ $transaction->production_notes }}</p>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <!-- Items Table -->
        <div class="overflow-x-auto mb-6">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100/80 text-slate-700 border-y border-slate-200 text-left font-bold">
                        <th class="py-2.5 px-3 text-center w-10">No</th>
                        <th class="py-2.5 px-3">Deskripsi Item / Pesanan</th>
                        <th class="py-2.5 px-3 text-center w-20">Qty</th>
                        <th class="py-2.5 px-3 text-right w-32 whitespace-nowrap">Harga Satuan</th>
                        <th class="py-2.5 px-3 text-right w-36 whitespace-nowrap">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse($transaction->transactionDetails as $idx => $detail)
                        <tr class="hover:bg-slate-50/50">
                            <td class="py-3 px-3 text-center text-slate-500 font-medium">{{ $idx + 1 }}</td>
                            <td class="py-3 px-3">
                                <div class="font-bold text-slate-900 text-[13px]">{{ $detail->item_name }}</div>
                                @if($detail->dimension_text)
                                    <span class="inline-block bg-blue-50 text-blue-800 border border-blue-200 text-[10px] font-bold px-1.5 py-0.5 rounded mt-0.5">
                                        {{ $detail->dimension_text }}
                                    </span>
                                @endif
                            </td>
                            <td class="py-3 px-3 text-center font-bold text-slate-800">{{ $detail->qty_ordered }}</td>
                            <td class="py-3 px-3 text-right font-mono text-slate-700 whitespace-nowrap">Rp {{ number_format($detail->selling_price, 0, ',', '.') }}</td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-slate-900 whitespace-nowrap">
                                Rp {{ number_format($detail->qty_ordered * $detail->selling_price, 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-4 text-center text-slate-400">Rincian item tidak tersedia</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Totals & Payment Breakdown (Clean Inline Layout) -->
        <div class="border-t-2 border-slate-200 pt-5 flex flex-col sm:flex-row justify-between items-start gap-6">
            <div class="text-xs text-slate-500 flex-1 min-w-0">
                @if($transaction->negotiation_notes)
                    <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800">
                        <span class="font-bold block text-[11px] uppercase tracking-wider mb-1"><i class="fa-solid fa-handshake me-1"></i> Catatan Negosiasi:</span>
                        {{ $transaction->negotiation_notes }}
                    </div>
                @endif
                <div class="mt-2 text-[11px] text-slate-400 space-y-0.5">
                    @if($transaction->payments && $transaction->payments->count() > 0)
                        <div>Metode Pembayaran: <strong class="text-indigo-700 font-bold">Split Bill (Patungan)</strong></div>
                        <div class="mt-1.5 space-y-1 bg-slate-50 p-2 rounded-lg border border-slate-200">
                            <span class="block text-[10px] font-bold text-slate-500 uppercase">Rincian Pembayaran Patungan:</span>
                            @foreach($transaction->payments as $p)
                                <div class="text-[11px] text-slate-700 flex justify-between items-center">
                                    <span>• {{ $p->payment_method }} {{ $p->payer_name ? '('.$p->payer_name.')' : '' }}</span>
                                    <strong class="font-mono text-slate-900">Rp {{ number_format($p->amount, 0, ',', '.') }}</strong>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div>Metode Pembayaran: <strong class="text-slate-700">{{ $transaction->payment_method ?: 'Cash' }}</strong></div>
                    @endif
                    <div>Petugas Kasir: <strong class="text-slate-700">{{ $transaction->user->full_name ?? ($transaction->user->username ?? 'Kasir') }}</strong></div>
                </div>

                @if($transaction->branch && $transaction->branch->hasBankAccount())
                    <div class="mt-3 p-3.5 bg-blue-50/90 border border-blue-200 rounded-xl text-blue-950 shadow-xs">
                        <div class="text-[11px] font-extrabold uppercase tracking-wider text-blue-800 flex items-center gap-1.5 mb-1.5">
                            <i class="fa-solid fa-building-columns text-blue-600"></i>
                            <span>Metode Pembayaran via Transfer</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-bold text-xs text-slate-700">{{ $transaction->branch->bank_name ?: 'Bank' }} :</span>
                            <span class="font-mono font-black text-sm text-blue-900 tracking-wide select-all" id="invoice-bank-rek">{{ $transaction->branch->bank_account_number }}</span>
                            <button type="button"
                                    onclick="copyInvoiceRekening('{{ $transaction->branch->bank_account_number }}', this)"
                                    class="no-print text-[10px] font-bold px-2 py-0.5 rounded-md bg-white border border-blue-300 text-blue-700 hover:bg-blue-600 hover:text-white transition cursor-pointer">
                                <i class="fa-regular fa-copy mr-0.5"></i> Salin
                            </button>
                        </div>
                        <div class="text-xs text-slate-700 mt-0.5">
                            A/N : <strong class="text-slate-900">{{ $transaction->branch->bank_account_holder ?: 'Snaprint' }}</strong>
                        </div>
                        <div class="text-[11px] text-blue-800/90 mt-1.5 pt-1.5 border-t border-blue-200/80 font-medium">
                            {{ $transaction->branch->transfer_note ?: 'Mohon kirimkan bukti transfernya agar bisa kami proses cetak ya ka' }} 🙏
                        </div>
                    </div>
                @endif
            </div>

            <!-- Total Box with Guaranteed Inline Non-Wrapping Currency -->
            <div class="w-full sm:w-96 md:w-[440px] text-xs space-y-2.5 flex-shrink-0">
                @if($activePayment)
                    <div class="flex justify-between items-center gap-4 text-slate-500">
                        <span class="whitespace-nowrap">Total Nilai Pesanan Induk:</span>
                        <span class="font-mono whitespace-nowrap text-right font-bold">Rp {{ number_format($transaction->total_price, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-4 text-sm font-black text-indigo-950 pt-2 border-t-2 border-slate-200">
                        <span class="whitespace-nowrap">Porsi Alokasi ({{ $activePayment->payer_name }}):</span>
                        <span class="font-mono text-base text-indigo-700 whitespace-nowrap text-right font-black">Rp {{ number_format($activePayment->amount, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-4 text-slate-600 font-semibold pt-1">
                        <span class="whitespace-nowrap">Metode Pembayaran:</span>
                        <span class="font-mono whitespace-nowrap text-right font-bold">{{ $activePayment->payment_method }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-4 text-emerald-800 font-black bg-emerald-50 p-3 rounded-xl border-2 border-emerald-400 shadow-sm">
                        <span class="flex items-center gap-1.5 whitespace-nowrap"><i class="fa-solid fa-circle-check text-emerald-600"></i> Status Pembayaran:</span>
                        <span class="font-mono text-emerald-700 uppercase whitespace-nowrap text-right font-black">LUNAS (PAID)</span>
                    </div>
                @else
                    @if($transaction->original_price && $transaction->original_price > $transaction->total_price)
                        <div class="flex justify-between items-center gap-4 text-slate-500">
                            <span class="whitespace-nowrap">Total Akumulasi Asli:</span>
                            <span class="font-mono line-through whitespace-nowrap text-right">Rp {{ number_format($transaction->original_price, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between items-center gap-4 text-emerald-700 font-bold">
                            <span class="whitespace-nowrap">Potongan Negosiasi:</span>
                            <span class="font-mono whitespace-nowrap text-right">- Rp {{ number_format($transaction->discount_amount, 0, ',', '.') }}</span>
                        </div>
                    @endif

                    <div class="flex justify-between items-center gap-4 text-sm font-black text-blue-900 pt-2 border-t-2 border-slate-200">
                        <span class="whitespace-nowrap">Total Tagihan:</span>
                        <span class="font-mono text-base whitespace-nowrap text-right font-black">Rp {{ number_format($transaction->total_price, 0, ',', '.') }}</span>
                    </div>

                    @if($isPartial)
                        <div class="flex justify-between items-center gap-4 text-emerald-700 font-bold pt-1">
                            <span class="whitespace-nowrap">Uang Muka (DP) Diterima:</span>
                            <span class="font-mono whitespace-nowrap text-right">Rp {{ number_format($transaction->paid_amount, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between items-center gap-4 text-red-800 font-black bg-red-50 p-3 rounded-xl border-2 border-red-400 shadow-sm">
                            <span class="flex items-center gap-1.5 whitespace-nowrap"><i class="fa-solid fa-circle-exclamation text-red-600"></i> Sisa Piutang (UNPAID):</span>
                            <span class="font-mono text-base text-red-700 whitespace-nowrap text-right font-black">Rp {{ number_format($transaction->remaining_amount, 0, ',', '.') }}</span>
                        </div>
                    @elseif($isUnpaid)
                        <div class="flex justify-between items-center gap-4 text-red-800 font-black bg-red-50 p-3 rounded-xl border-2 border-red-400 shadow-sm">
                            <span class="flex items-center gap-1.5 whitespace-nowrap"><i class="fa-solid fa-circle-xmark text-red-600"></i> Sisa Pembayaran (UNPAID):</span>
                            <span class="font-mono text-base text-red-700 whitespace-nowrap text-right font-black">Rp {{ number_format($transaction->total_price, 0, ',', '.') }}</span>
                        </div>
                    @else
                        <div class="flex justify-between items-center gap-4 text-slate-600 font-semibold pt-1">
                            <span class="whitespace-nowrap">Jumlah Dibayar:</span>
                            <span class="font-mono whitespace-nowrap text-right">Rp {{ number_format($transaction->paid_amount ?: $transaction->total_price, 0, ',', '.') }}</span>
                        </div>
                        <div class="flex justify-between items-center gap-4 text-emerald-800 font-black bg-emerald-50 p-3 rounded-xl border-2 border-emerald-400 shadow-sm">
                            <span class="flex items-center gap-1.5 whitespace-nowrap"><i class="fa-solid fa-circle-check text-emerald-600"></i> Status Pembayaran:</span>
                            <span class="font-mono text-emerald-700 uppercase whitespace-nowrap text-right font-black">LUNAS (PAID)</span>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        <!-- Footer Notice -->
        <div class="mt-8 pt-6 border-t border-slate-200 text-center text-[11px] text-slate-400 space-y-1">
            <p class="mb-0 font-medium">Terima kasih atas kepercayaan Anda mencetak di <strong>Snaprint Digital Printing</strong>!</p>
            <p class="mb-0 font-mono">Dokumen resmi ini digenerate otomatis oleh Snaprint ERP System &bull; <a href="https://mysnaprint.com" target="_blank" class="text-blue-600 underline">mysnaprint.com</a></p>
        </div>
    </div>

    <!-- PDF Download & Copy Rekening Script -->
    <script>
        function copyInvoiceRekening(rek, btn) {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(rek).then(() => {
                    const orig = btn.innerHTML;
                    btn.innerHTML = '<i class="fa-solid fa-check mr-0.5"></i> Tersalin';
                    setTimeout(() => { btn.innerHTML = orig; }, 1800);
                });
            }
        }

        function downloadPDF() {
            window.location.href = @json(route('invoices.pdf', array_filter(['invoice_number' => $transaction->invoice_number, 'payment_id' => !empty($activePayment) ? $activePayment->id : null])));
        }

        if (new URLSearchParams(window.location.search).get('download') === '1') {
            window.addEventListener('DOMContentLoaded', () => {
                setTimeout(downloadPDF, 300);
            });
        }
    </script>
</body>
</html>
