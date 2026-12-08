@extends('layouts.app')

@section('title', 'Rekap & Riwayat Absensi Karyawan (HRIS)')
@section('page-title', 'Rekap & Riwayat Absensi')

@section('action-buttons')
<button type="button" onclick="window.print()" class="btn-odoo-secondary text-xs d-inline-flex align-items-center gap-1.5 text-nowrap">
    <i class="fa-solid fa-print text-slate-600"></i>
    <span>Cetak Rekap</span>
</button>
@endsection

@section('content')
<div x-data="{
    photoModal: false,
    activeRow: null,
    openPhotos(row) {
        this.activeRow = row;
        this.photoModal = true;
    }
}" @keydown.escape.window="photoModal = false" class="space-y-3">

    <!-- 4 KPI Stat Widgets -->
    <div class="d-flex align-items-center gap-2 overflow-x-auto pb-1">
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-calendar-check text-indigo-600 fs-5"></i>
            <div>
                <div class="o_stat_value text-slate-900 text-nowrap">{{ number_format($summary['total_records']) }} Hadir</div>
                <div class="o_stat_text text-nowrap">Total Record Periode</div>
            </div>
        </div>
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-stopwatch text-emerald-600 fs-5"></i>
            <div>
                <div class="o_stat_value text-emerald-700 text-nowrap">{{ number_format($summary['working_now']) }} Orang</div>
                <div class="o_stat_text text-nowrap">Sedang Bekerja</div>
            </div>
        </div>
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-circle-check text-blue-600 fs-5"></i>
            <div>
                <div class="o_stat_value text-blue-700 text-nowrap">{{ number_format($summary['completed']) }} Shift</div>
                <div class="o_stat_text text-nowrap">Selesai (In &amp; Out)</div>
            </div>
        </div>
        <div class="o_stat_button bg-white shadow-sm">
            <i class="fa-solid fa-hourglass-half text-teal-600 fs-5"></i>
            <div>
                <div class="o_stat_value text-teal-800 text-nowrap">{{ $summary['total_hours_label'] }}</div>
                <div class="o_stat_text text-nowrap">Total Jam Kerja</div>
            </div>
        </div>
    </div>

    <!-- Filter Toolbar -->
    <div class="bg-white border border-slate-200 rounded-xl p-3 shadow-sm">
        <form method="GET" action="{{ route('hris.attendance.history') }}" class="d-flex flex-wrap align-items-end gap-2.5 text-xs">
            <div>
                <label class="form-label fw-bold text-slate-600 mb-1">Dari Tanggal</label>
                <input type="date" name="start_date" value="{{ $startDate }}" class="form-control form-control-sm font-mono">
            </div>
            <div>
                <label class="form-label fw-bold text-slate-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="end_date" value="{{ $endDate }}" class="form-control form-control-sm font-mono">
            </div>
            @if($isOwnerOrSuper)
            <div>
                <label class="form-label fw-bold text-slate-600 mb-1">Cabang</label>
                <select name="branch_id" class="form-select form-select-sm">
                    <option value="all">Semua Cabang</option>
                    @foreach($branches as $b)
                        <option value="{{ $b->id }}" {{ (string) $selectedBranchId === (string) $b->id ? 'selected' : '' }}>{{ $b->nama_cabang }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div>
                <label class="form-label fw-bold text-slate-600 mb-1">Karyawan</label>
                <select name="employee_id" class="form-select form-select-sm">
                    <option value="all">Semua Karyawan</option>
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}" {{ (string) $selectedEmployeeId === (string) $emp->id ? 'selected' : '' }}>
                            {{ $emp->full_name }} ({{ $emp->employee_code }})
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <button type="submit" class="btn-odoo-primary border-0 px-3 py-1.5 text-xs">
                    <i class="fa-solid fa-filter me-1"></i> Terapkan
                </button>
            </div>
        </form>
    </div>

    <!-- History Table -->
    <div class="o_form_sheet p-0 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover o_list_table mb-0" id="main-table">
                <thead>
                    <tr>
                        <th style="width: 48px;" class="ps-3 text-center text-nowrap">No</th>
                        <th class="sortable text-nowrap">Tanggal</th>
                        <th class="sortable text-nowrap">Karyawan</th>
                        <th class="sortable text-nowrap">Cabang</th>
                        <th class="sortable text-center text-nowrap">Clock In</th>
                        <th class="sortable text-center text-nowrap">Clock Out</th>
                        <th class="sortable text-center text-nowrap">Durasi Kerja</th>
                        <th class="text-center text-nowrap">Status</th>
                        <th class="text-center pe-3 no-sort text-nowrap">Bukti Cam Stamp</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($attendances as $idx => $att)
                        @php
                            $rowNo = ($attendances->currentPage() - 1) * $attendances->perPage() + $idx + 1;
                            $modalPayload = [
                                'employee_name' => $att->employee?->full_name ?? '-',
                                'employee_code' => $att->employee?->employee_code ?? '-',
                                'branch_name' => $att->branch?->nama_cabang ?? '-',
                                'date' => $att->attendance_date?->format('d M Y') ?? '-',
                                'duration' => $att->duration_formatted,
                                'in_time' => $att->clock_in_at?->format('H:i:s') ?? '-',
                                'in_dist' => $att->clock_in_distance_m,
                                'in_face' => $att->clock_in_face_score,
                                'in_coords' => $att->clock_in_lat ? "{$att->clock_in_lat}, {$att->clock_in_lng}" : '-',
                                'in_photo' => $att->clock_in_photo_url,
                                'out_time' => $att->clock_out_at?->format('H:i:s') ?? '-',
                                'out_dist' => $att->clock_out_distance_m,
                                'out_face' => $att->clock_out_face_score,
                                'out_coords' => $att->clock_out_lat ? "{$att->clock_out_lat}, {$att->clock_out_lng}" : '-',
                                'out_photo' => $att->clock_out_photo_url,
                            ];
                        @endphp
                        <tr class="search-row">
                            <td class="ps-3 text-center font-mono text-xs text-slate-500 text-nowrap">{{ $rowNo }}</td>
                            <td class="font-mono text-xs fw-semibold text-slate-700 text-nowrap">
                                {{ $att->attendance_date?->translatedFormat('D, d M Y') ?? '-' }}
                            </td>
                            <td class="text-nowrap">
                                <div class="fw-bold text-slate-800">{{ $att->employee?->full_name ?? '-' }}</div>
                                <div class="text-[10px] text-slate-400 font-mono">
                                    {{ $att->employee?->employee_code ?? '-' }} &bull; {{ $att->employee?->position ?: 'Staff' }}
                                </div>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge bg-slate-100 text-slate-700 border text-[11px]">{{ $att->branch?->nama_cabang ?? '-' }}</span>
                            </td>
                            <td class="text-center text-nowrap">
                                @if($att->clock_in_at)
                                    <div class="font-mono fw-bold text-emerald-700">{{ $att->clock_in_at->format('H:i:s') }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ $att->clock_in_distance_m }}m &bull; {{ round((float) $att->clock_in_face_score) }}%
                                    </div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="text-center text-nowrap">
                                @if($att->clock_out_at)
                                    <div class="font-mono fw-bold text-blue-700">{{ $att->clock_out_at->format('H:i:s') }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ $att->clock_out_distance_m }}m &bull; {{ round((float) $att->clock_out_face_score) }}%
                                    </div>
                                @else
                                    <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px]">Aktif</span>
                                @endif
                            </td>
                            <td class="text-center font-mono fw-bold text-slate-800 text-nowrap">
                                {{ $att->duration_formatted }}
                            </td>
                            <td class="text-center text-nowrap">
                                @if($att->status === 'completed')
                                    <span class="badge bg-blue-50 text-blue-700 border border-blue-200 text-[10px] fw-semibold">Selesai</span>
                                @elseif($att->status === 'clocked_in')
                                    <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] fw-semibold">Sedang Kerja</span>
                                @else
                                    <span class="badge bg-slate-100 text-slate-600 border text-[10px] text-uppercase">{{ $att->status }}</span>
                                @endif
                            </td>
                            <td class="text-center pe-3 text-nowrap">
                                <button type="button" @click='openPhotos(@json($modalPayload))'
                                        class="btn btn-xs rounded-md fw-semibold text-[11px] px-2.5 py-1 border border-indigo-200 bg-indigo-50 text-indigo-700 hover:bg-indigo-100 text-nowrap">
                                    <i class="fa-solid fa-camera me-1"></i> Lihat Foto
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-slate-500">
                                <i class="fa-solid fa-calendar-xmark fs-2 text-slate-300 mb-2 d-block"></i>
                                Belum ada catatan absensi pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($attendances->hasPages())
        <div class="p-3 border-top bg-light">
            {{ $attendances->links() }}
        </div>
        @endif
    </div>

    <!-- Modal Perbandingan Bukti Foto Cam Stamp Clock In & Clock Out -->
    <div x-show="photoModal" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         style="background-color: rgba(15,23,42,0.7); backdrop-filter: blur(2px);"
         @click.self="photoModal = false">
        <div class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full max-w-4xl overflow-hidden max-h-[92vh] flex flex-col" @click.stop>
            <div class="px-4 py-3 bg-slate-900 text-white d-flex align-items-center justify-content-between">
                <div>
                    <h6 class="mb-0 fw-bold text-white" x-text="activeRow ? `${activeRow.employee_name} (${activeRow.employee_code})` : ''"></h6>
                    <div class="text-xs text-slate-300" x-text="activeRow ? `${activeRow.branch_name} · ${activeRow.date} · Total Kerja: ${activeRow.duration}` : ''"></div>
                </div>
                <button type="button" @click="photoModal = false" class="btn btn-sm btn-outline-light rounded-circle" style="width: 30px; height: 30px; padding: 0;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="p-4 overflow-y-auto grid grid-cols-1 md:grid-cols-2 gap-4" x-show="activeRow">
                <!-- Clock In Card -->
                <div class="border border-emerald-200 rounded-xl overflow-hidden bg-slate-50">
                    <div class="px-3 py-2 bg-emerald-50 border-b border-emerald-200 d-flex justify-content-between align-items-center text-xs">
                        <span class="fw-bold text-emerald-800"><i class="fa-solid fa-right-to-bracket me-1"></i> CLOCK IN</span>
                        <span class="font-mono fw-bold text-emerald-700" x-text="activeRow ? activeRow.in_time + ' WIB' : ''"></span>
                    </div>
                    <div class="p-2 bg-slate-950 text-center">
                        <template x-if="activeRow && activeRow.in_photo">
                            <img :src="activeRow.in_photo" class="img-fluid rounded-lg mx-auto" style="max-height: 320px;">
                        </template>
                        <template x-if="!activeRow || !activeRow.in_photo">
                            <div class="py-10 text-slate-500 text-xs">Tidak ada foto Clock In</div>
                        </template>
                    </div>
                    <div class="p-2.5 text-[11px] font-mono text-slate-600 space-y-0.5">
                        <div>GPS: <strong x-text="activeRow ? activeRow.in_coords : '-'"></strong></div>
                        <div>Jarak: <strong x-text="activeRow ? `${activeRow.in_dist}m` : '-'"></strong> &bull; Face Match: <strong x-text="activeRow ? `${Math.round(activeRow.in_face || 0)}%` : '-'"></strong></div>
                    </div>
                </div>

                <!-- Clock Out Card -->
                <div class="border border-blue-200 rounded-xl overflow-hidden bg-slate-50">
                    <div class="px-3 py-2 bg-blue-50 border-b border-blue-200 d-flex justify-content-between align-items-center text-xs">
                        <span class="fw-bold text-blue-800"><i class="fa-solid fa-right-from-bracket me-1"></i> CLOCK OUT</span>
                        <span class="font-mono fw-bold text-blue-700" x-text="activeRow && activeRow.out_time !== '-' ? activeRow.out_time + ' WIB' : 'Belum Clock Out'"></span>
                    </div>
                    <div class="p-2 bg-slate-950 text-center">
                        <template x-if="activeRow && activeRow.out_photo">
                            <img :src="activeRow.out_photo" class="img-fluid rounded-lg mx-auto" style="max-height: 320px;">
                        </template>
                        <template x-if="!activeRow || !activeRow.out_photo">
                            <div class="py-10 text-slate-400 text-xs">Belum melakukan Clock Out</div>
                        </template>
                    </div>
                    <div class="p-2.5 text-[11px] font-mono text-slate-600 space-y-0.5">
                        <div>GPS: <strong x-text="activeRow ? activeRow.out_coords : '-'"></strong></div>
                        <div>Jarak: <strong x-text="activeRow && activeRow.out_dist !== null ? `${activeRow.out_dist}m` : '-'"></strong> &bull; Face Match: <strong x-text="activeRow && activeRow.out_face !== null ? `${Math.round(activeRow.out_face)}%` : '-'"></strong></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
