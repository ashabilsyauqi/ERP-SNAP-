@extends('layouts.app')

@section('title', 'Absensi Kiosk Face Recognition & Live Cam Stamp')
@section('page-title', 'Absensi Kiosk (Face Recognition)')

@section('action-buttons')
<div class="d-flex flex-wrap align-items-center gap-2">
    @if($isOwnerOrSuper)
    <form method="GET" action="{{ route('hris.attendance.kiosk') }}" class="d-inline-flex align-items-center m-0">
        <select name="branch_id" onchange="this.form.submit()" class="form-select form-select-sm bg-white shadow-sm text-xs fw-bold text-slate-700 text-nowrap" style="width: auto; border-radius: 6px;">
            @foreach($branches as $b)
                <option value="{{ $b->id }}" {{ ($activeBranch && $activeBranch->id === $b->id) ? 'selected' : '' }}>
                    {{ $b->nama_cabang }}
                </option>
            @endforeach
        </select>
    </form>
    @else
    <span class="badge bg-teal-50 text-teal-800 border border-teal-200 px-2.5 py-1.5 text-xs fw-bold text-nowrap">
        <i class="fa-solid fa-store me-1"></i>{{ $activeBranch->nama_cabang ?? '-' }}
    </span>
    @endif
</div>
@endsection

@section('content')
<div x-data="hrisAttendanceKiosk()" x-init="init()" class="space-y-3">

    <!-- Top Stat Bar & Live Server Clock -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2 overflow-x-auto pb-1">
            <div class="o_stat_button bg-white shadow-sm">
                <i class="fa-solid fa-users text-indigo-600 fs-5"></i>
                <div>
                    <div class="o_stat_value text-slate-900 text-nowrap" x-text="`${employees.length} Orang`"></div>
                    <div class="o_stat_text text-nowrap">Karyawan Cabang</div>
                </div>
            </div>
            <div class="o_stat_button bg-white shadow-sm">
                <i class="fa-solid fa-face-smile text-teal-600 fs-5"></i>
                <div>
                    <div class="o_stat_value text-teal-700 text-nowrap" x-text="`${faceReadyCount} Siap`"></div>
                    <div class="o_stat_text text-nowrap">Wajah Terdaftar</div>
                </div>
            </div>
            <div class="o_stat_button bg-white shadow-sm">
                <i class="fa-solid fa-stopwatch text-emerald-600 fs-5"></i>
                <div>
                    <div class="o_stat_value text-emerald-700 text-nowrap" x-text="`${workingList.length} Bekerja`"></div>
                    <div class="o_stat_text text-nowrap">Sedang Clock In</div>
                </div>
            </div>
            <div class="o_stat_button bg-white shadow-sm">
                <i class="fa-solid fa-circle-check text-blue-600 fs-5"></i>
                <div>
                    <div class="o_stat_value text-blue-700 text-nowrap" x-text="`${completedList.length} Selesai`"></div>
                    <div class="o_stat_text text-nowrap">Sudah Clock Out</div>
                </div>
            </div>
        </div>

        <!-- Live Server Clock WIB -->
        <div class="bg-slate-900 text-white rounded-xl px-4 py-2 shadow-sm d-flex align-items-center gap-3">
            <div>
                <div class="text-[10px] text-teal-300 text-uppercase fw-bold tracking-wider">Waktu Live Server (WIB)</div>
                <div class="font-mono fw-black text-lg leading-tight text-nowrap" x-text="liveTimeStr"></div>
                <div class="text-[11px] text-slate-300 text-nowrap" x-text="liveDateStr"></div>
            </div>
            <div class="w-2.5 h-2.5 rounded-circle bg-emerald-400 animate-pulse" title="Live Sync Server"></div>
        </div>
    </div>

    <!-- Geofence GPS Status Strip -->
    <div class="rounded-xl p-3 border shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2"
         :class="!branch.has_geofence ? 'bg-amber-50 border-amber-300 text-amber-900' : (gpsValid ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-rose-50 border-rose-200 text-rose-900')">
        <div class="d-flex align-items-center gap-2.5">
            <div class="w-9 h-9 rounded-lg d-flex align-items-center justify-content-center flex-shrink-0"
                 :class="!branch.has_geofence ? 'bg-amber-200 text-amber-900' : (gpsValid ? 'bg-emerald-200 text-emerald-900' : 'bg-rose-200 text-rose-900')">
                <i class="fa-solid" :class="!branch.has_geofence ? 'fa-map-location-dot' : (gpsValid ? 'fa-location-crosshairs' : 'fa-location-pin-lock')"></i>
            </div>
            <div class="text-xs">
                <div class="fw-bold d-flex flex-wrap align-items-center gap-2">
                    <span x-text="branch.name"></span>
                    <template x-if="!branch.has_geofence">
                        <span class="badge bg-amber-600 text-white text-[10px]">Titik Google Maps Belum Diatur</span>
                    </template>
                    <template x-if="branch.has_geofence && gpsValid">
                        <span class="badge bg-emerald-600 text-white text-[10px]" x-text="`✓ VALID DALAM RADIUS (${distanceM}m / Maks ${branch.radius_m}m)`"></span>
                    </template>
                    <template x-if="branch.has_geofence && !gpsValid && gpsReady">
                        <span class="badge bg-rose-600 text-white text-[10px]" x-text="`✗ DI LUAR RADIUS (${distanceM}m / Maks ${branch.radius_m}m)`"></span>
                    </template>
                    <template x-if="branch.has_geofence && !gpsReady">
                        <span class="badge bg-slate-600 text-white text-[10px]" x-text="gpsStatusText"></span>
                    </template>
                </div>
                <div class="text-[11px] opacity-85 font-mono mt-0.5">
                    <template x-if="branch.has_geofence">
                        <span>
                            Titik Toko: <strong x-text="`${branch.lat}, ${branch.lng}`"></strong>
                            &bull; GPS PC Saat Ini:
                            <strong x-text="gpsReady ? `${gpsLat.toFixed(6)}, ${gpsLng.toFixed(6)} (±${Math.round(gpsAccuracy)}m)` : 'Menunggu izin lokasi...'"></strong>
                        </span>
                    </template>
                    <template x-if="!branch.has_geofence">
                        <span>Admin/Kepala Toko harus mengatur link Google Maps cabang terlebih dahulu agar absensi radius 100m aktif.</span>
                    </template>
                </div>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            @if(!$activeBranch || !$activeBranch->hasValidGeofence())
                <a href="{{ route('hris.locations.index') }}" class="btn btn-warning btn-sm fw-bold text-xs text-nowrap">
                    <i class="fa-solid fa-map-pin me-1"></i> Atur Link Google Maps
                </a>
            @endif
            <button type="button" @click="refreshGps()" class="btn btn-sm btn-light border shadow-2xs text-xs fw-semibold text-nowrap">
                <i class="fa-solid fa-arrows-rotate me-1"></i> Refresh GPS
            </button>
        </div>
    </div>

    <!-- Main 2-Column Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">

        <!-- LEFT: Live Webcam Face Recognition (On-Demand Scan & Auto-Stop) & Cam Stamp Station (7 cols) -->
        <div class="lg:col-span-7 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
            <div class="px-4 py-2.5 bg-slate-900 text-white d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-face-viewfinder text-teal-400"></i>
                    <span class="fw-bold text-xs">Kamera Absensi Live (On-Demand Face Scan + Cam Stamp)</span>
                </div>
                <div class="d-flex align-items-center gap-1.5">
                    <span class="badge text-[10px] font-mono"
                          :class="scanState === 'scanning' ? 'bg-sky-500 text-white' : (scanState === 'matched' ? 'bg-emerald-600 text-white' : 'bg-slate-700 text-slate-200')"
                          x-text="scanState === 'scanning' ? 'SCANNING...' : (scanState === 'matched' ? 'TERKUNCI · AI PAUSED' : 'STANDBY · HEMAT CPU')"></span>
                    <span class="badge text-[10px] font-mono"
                          :class="aiReady ? 'bg-teal-600 text-white' : 'bg-amber-500 text-dark'"
                          x-text="aiStatusText"></span>
                </div>
            </div>

            <div class="p-3 space-y-3">
                <!-- Live Video + Overlay + HUD Cam Stamp Preview -->
                <div class="position-relative rounded-xl overflow-hidden bg-slate-950 border border-slate-800" style="aspect-ratio: 16/10;">
                    <video id="kioskVideo" autoplay muted playsinline class="w-full h-full object-cover" style="transform: scaleX(-1);"></video>
                    <canvas id="kioskOverlay" class="position-absolute top-0 start-0 w-full h-full object-cover" style="pointer-events: none;"></canvas>

                    <!-- Camera Off Fallback (wrapped in template x-if so Bootstrap flex never overrides hidden state) -->
                    <template x-if="!cameraReady">
                        <div class="position-absolute inset-0 flex flex-col items-center justify-center text-slate-300 p-4 text-center" style="background: rgba(2, 6, 23, 0.85);">
                            <i class="fa-solid fa-camera fs-1 mb-2 text-slate-400"></i>
                            <div class="text-sm fw-bold mb-1" x-text="cameraError || 'Mengaktifkan webcam...'"></div>
                            <button type="button" @click="startCamera()" class="btn btn-sm btn-primary mt-2">
                                <i class="fa-solid fa-video me-1"></i> Aktifkan Kamera
                            </button>
                        </div>
                    </template>

                    <!-- Scanning Pulse Overlay -->
                    <template x-if="scanState === 'scanning'">
                        <div class="position-absolute top-3 start-3 d-flex align-items-center gap-2 px-3 py-1.5 rounded-pill text-xs fw-bold text-white shadow"
                             style="background: rgba(2, 132, 199, 0.92);">
                            <i class="fa-solid fa-spinner fa-spin"></i>
                            <span>Memindai wajah karyawan...</span>
                        </div>
                    </template>

                    <!-- Live Top-Right Status Badge -->
                    <template x-if="cameraReady">
                        <div class="position-absolute top-3 end-3 d-flex align-items-center gap-1.5 px-2.5 py-1 rounded-pill text-[11px] fw-bold text-white"
                             style="background: rgba(15, 23, 42, 0.82);">
                            <span class="w-2 h-2 rounded-circle bg-rose-500 animate-ping"></span>
                            <span>LIVE CAM STAMP</span>
                        </div>
                    </template>

                    <!-- Live Bottom Watermark Preview (mirrors actual stamped photo) -->
                    <template x-if="cameraReady">
                        <div class="position-absolute bottom-0 start-0 end-0 px-3 py-2 text-white"
                             style="background: linear-gradient(180deg, rgba(15,23,42,0) 0%, rgba(15,23,42,0.88) 45%, rgba(15,23,42,0.96) 100%);">
                            <div class="d-flex flex-wrap align-items-end justify-content-between gap-2">
                                <div>
                                    <div class="fw-bold text-xs d-flex align-items-center gap-1.5">
                                        <i class="fa-solid fa-user-check text-teal-400"></i>
                                        <span x-text="matchedEmployee ? `${matchedEmployee.full_name} (${matchedEmployee.employee_code})` : 'Klik tombol Scan Wajah untuk identifikasi'"></span>
                                        <template x-if="matchedEmployee">
                                            <span class="badge bg-emerald-600 text-white text-[9px]" x-text="`Match ${matchedScore}%`"></span>
                                        </template>
                                    </div>
                                    <div class="text-[10px] font-mono text-slate-200 mt-0.5">
                                        <i class="fa-solid fa-location-dot text-amber-400 me-1"></i>
                                        <span x-text="branch.name"></span>
                                        &bull;
                                        <span x-text="gpsReady ? `${gpsLat.toFixed(6)}, ${gpsLng.toFixed(6)} (${distanceM}m)` : 'GPS belum siap'"></span>
                                        <span x-show="gpsValid" class="text-emerald-400 fw-bold ms-1">✓ VALID &le;<span x-text="branch.radius_m"></span>m</span>
                                    </div>
                                </div>
                                <div class="text-end font-mono">
                                    <div class="fw-black text-xs text-teal-300" x-text="liveTimeStr + ' WIB'"></div>
                                    <div class="text-[10px] text-slate-300" x-text="liveDateStr"></div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Primary Scan Control Bar (On-Demand, Stops Immediately After Result) -->
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button"
                            @click="scanFaceNow()"
                            :disabled="!aiReady || !cameraReady || scanState === 'scanning' || faceReadyCount === 0"
                            class="btn btn-primary fw-bold px-4 py-2.5 flex-grow-1 shadow-sm d-flex align-items-center justify-content-center gap-2">
                        <i class="fa-solid" :class="scanState === 'scanning' ? 'fa-spinner fa-spin' : 'fa-face-viewfinder'"></i>
                        <span x-text="scanState === 'scanning' ? 'Sedang Mengenali Wajah...' : (matchedEmployee ? 'Scan Ulang / Karyawan Berikutnya' : 'SCAN WAJAH SEKARANG')"></span>
                    </button>

                    <template x-if="matchedEmployee || scanState === 'not_found'">
                        <button type="button" @click="resetScan()" class="btn btn-outline-secondary fw-semibold px-3 py-2.5 text-xs text-nowrap">
                            <i class="fa-solid fa-rotate-left me-1"></i> Reset
                        </button>
                    </template>
                </div>

                <!-- Feedback Toast / Alert Banner -->
                <template x-if="feedbackMsg">
                    <div class="p-3 rounded-xl border text-xs fw-semibold d-flex align-items-center justify-content-between gap-2"
                         :class="feedbackOk ? 'bg-emerald-50 border-emerald-300 text-emerald-900' : 'bg-rose-50 border-rose-300 text-rose-900'">
                        <div class="d-flex align-items-center gap-2">
                            <i class="fa-solid fs-5" :class="feedbackOk ? 'fa-circle-check text-emerald-600' : 'fa-circle-exclamation text-rose-600'"></i>
                            <span x-text="feedbackMsg"></span>
                        </div>
                        <button type="button" @click="feedbackMsg = ''" class="btn-close btn-sm"></button>
                    </div>
                </template>

                <!-- Scan Result / Detected Employee Action Card -->
                <div class="p-3.5 rounded-xl border"
                     :class="matchedEmployee ? 'bg-emerald-50/40 border-emerald-300' : (scanState === 'not_found' ? 'bg-amber-50/70 border-amber-300' : 'bg-slate-50/70 border-slate-200')">

                    <!-- State: Idle -->
                    <template x-if="!matchedEmployee && scanState !== 'not_found'">
                        <div class="d-flex align-items-center gap-3 text-slate-600">
                            <div class="w-11 h-11 rounded-xl bg-indigo-50 text-indigo-600 border border-indigo-200 d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="fa-solid fa-hand-pointer fs-5"></i>
                            </div>
                            <div class="text-xs">
                                <div class="fw-bold text-slate-800" x-text="scanState === 'scanning' ? 'Mencocokkan wajah dengan database karyawan...' : 'Siap Memindai (Mode Hemat CPU — Tidak Loop)'"></div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    Minta karyawan menghadap kamera, lalu klik <strong>SCAN WAJAH SEKARANG</strong>. Setelah wajah dikenali, sistem otomatis berhenti memindai dan langsung menampilkan tombol Clock In / Clock Out.
                                    <template x-if="faceReadyCount === 0">
                                        <span class="text-amber-700 fw-semibold d-block mt-1">
                                            ⚠ Belum ada karyawan dengan foto wajah terdaftar di cabang ini.
                                            <a href="{{ route('hris.employees.index') }}" class="text-primary fw-bold text-decoration-underline">Daftar wajah karyawan di sini</a>.
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- State: Not Found -->
                    <template x-if="!matchedEmployee && scanState === 'not_found'">
                        <div class="d-flex align-items-center gap-3 text-amber-900">
                            <div class="w-11 h-11 rounded-xl bg-amber-100 text-amber-700 border border-amber-300 d-flex align-items-center justify-content-center flex-shrink-0">
                                <i class="fa-solid fa-user-xmark fs-5"></i>
                            </div>
                            <div class="text-xs">
                                <div class="fw-bold">Hasil Scan: Wajah Tidak Dikenali (Sistem Berhenti)</div>
                                <div class="text-[11px] text-amber-800 mt-0.5" x-text="scanHint"></div>
                            </div>
                        </div>
                    </template>

                    <!-- State: Matched & Paused -->
                    <template x-if="matchedEmployee">
                        <div class="space-y-3">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                <div class="d-flex align-items-center gap-3">
                                    <img :src="matchedEmployee.face_photo_url" x-show="matchedEmployee.face_photo_url"
                                         class="rounded-xl border-2 border-emerald-400 object-cover flex-shrink-0" style="width: 54px; height: 54px;">
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="fw-black text-slate-900 fs-6" x-text="matchedEmployee.full_name"></span>
                                            <span class="badge bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-mono"
                                                  x-text="`Face Match ${matchedScore}%`"></span>
                                            <span class="badge bg-slate-200 text-slate-700 text-[10px]">Scan Terhenti</span>
                                        </div>
                                        <div class="text-xs text-slate-500">
                                            <span class="font-mono" x-text="matchedEmployee.employee_code"></span> &bull;
                                            <span x-text="matchedEmployee.position"></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Running Timer if already Clocked In -->
                                <template x-if="matchedEmployee.attendance && matchedEmployee.attendance.status === 'clocked_in'">
                                    <div class="px-3 py-1.5 rounded-xl bg-emerald-900 text-white text-end">
                                        <div class="text-[9px] text-emerald-300 text-uppercase fw-bold">Running Tracking Time</div>
                                        <div class="font-mono fw-black fs-5 text-nowrap" x-text="formatElapsed(matchedEmployee.attendance.clock_in_iso)"></div>
                                        <div class="text-[10px] text-emerald-200 font-mono" x-text="`Masuk: ${matchedEmployee.attendance.clock_in_time} WIB`"></div>
                                    </div>
                                </template>
                            </div>

                            <!-- Action Buttons based on Today's Attendance State -->
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <!-- Case 1: Belum Clock In -->
                                <template x-if="!matchedEmployee.attendance">
                                    <button type="button"
                                            @click="submitAttendance('clock_in')"
                                            :disabled="submitting || !gpsValid || !cameraReady"
                                            class="btn btn-success fw-bold px-4 py-2.5 flex-grow-1 shadow-sm d-flex align-items-center justify-content-center gap-2">
                                        <i class="fa-solid" :class="submitting ? 'fa-spinner fa-spin' : 'fa-right-to-bracket'"></i>
                                        <span x-text="submitting ? 'Memproses Cam Stamp...' : 'CLOCK IN SEKARANG (LIVE CAM STAMP)'"></span>
                                    </button>
                                </template>

                                <!-- Case 2: Sudah Clock In -> Siap Clock Out -->
                                <template x-if="matchedEmployee.attendance && matchedEmployee.attendance.status === 'clocked_in'">
                                    <button type="button"
                                            @click="submitAttendance('clock_out')"
                                            :disabled="submitting || !gpsValid || !cameraReady"
                                            class="btn btn-warning text-dark fw-bold px-4 py-2.5 flex-grow-1 shadow-sm d-flex align-items-center justify-content-center gap-2">
                                        <i class="fa-solid" :class="submitting ? 'fa-spinner fa-spin' : 'fa-right-from-bracket'"></i>
                                        <span x-text="submitting ? 'Memproses Cam Stamp...' : 'CLOCK OUT SEKARANG (SELESAI KERJA)'"></span>
                                    </button>
                                </template>

                                <!-- Case 3: Sudah Selesai Hari Ini -->
                                <template x-if="matchedEmployee.attendance && matchedEmployee.attendance.status === 'completed'">
                                    <div class="w-100 p-2.5 rounded-lg bg-blue-50 border border-blue-200 text-blue-900 text-xs d-flex align-items-center justify-content-between">
                                        <div>
                                            <i class="fa-solid fa-circle-check text-blue-600 me-1"></i>
                                            <strong>Absensi Hari Ini Selesai:</strong>
                                            Masuk <span class="font-mono fw-bold" x-text="matchedEmployee.attendance.clock_in_time"></span>
                                            &rarr; Pulang <span class="font-mono fw-bold" x-text="matchedEmployee.attendance.clock_out_time"></span>
                                        </div>
                                        <span class="badge bg-blue-600 text-white font-mono" x-text="matchedEmployee.attendance.duration_formatted"></span>
                                    </div>
                                </template>
                            </div>

                            <template x-if="!gpsValid">
                                <div class="text-[11px] text-rose-700 fw-semibold">
                                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                                    Tombol absen terkunci karena lokasi perangkat belum valid dalam radius <span x-text="branch.radius_m"></span> meter dari titik cabang.
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                <!-- Last Saved Cam Stamp Preview -->
                <template x-if="lastStampPhoto">
                    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 d-flex align-items-center gap-3">
                        <img :src="lastStampPhoto" @click="previewPhotoUrl = lastStampPhoto"
                             class="rounded-lg border border-emerald-300 object-cover cursor-pointer" style="width: 112px; height: 74px;">
                        <div class="text-xs">
                            <div class="fw-bold text-emerald-900">Bukti Cam Stamp Tersimpan</div>
                            <div class="text-[11px] text-emerald-700 mt-0.5" x-text="lastStampCaption"></div>
                            <button type="button" @click="previewPhotoUrl = lastStampPhoto" class="btn btn-link p-0 text-[11px] fw-bold text-emerald-800 mt-1">
                                <i class="fa-solid fa-magnifying-glass-plus me-0.5"></i> Perbesar Bukti Foto
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- RIGHT: Live Running Tracking Board Hari Ini (5 cols) -->
        <div class="lg:col-span-5 space-y-3">

            <!-- Panel 1: Sedang Bekerja (Live Running Tracking Time) -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-4 py-2.5 bg-emerald-50 border-b border-emerald-200 d-flex align-items-center justify-content-between">
                    <div class="fw-bold text-emerald-900 text-xs d-flex align-items-center gap-1.5">
                        <i class="fa-solid fa-stopwatch text-emerald-600"></i>
                        <span>Sedang Bekerja (Running Tracking Time)</span>
                    </div>
                    <span class="badge bg-emerald-600 text-white rounded-pill text-[10px]" x-text="workingList.length"></span>
                </div>

                <div class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                    <template x-if="workingList.length === 0">
                        <div class="p-4 text-center text-xs text-slate-400">
                            Belum ada karyawan yang sedang Clock In hari ini.
                        </div>
                    </template>
                    <template x-for="emp in workingList" :key="emp.id">
                        <div class="px-3.5 py-2.5 d-flex align-items-center justify-content-between gap-2 hover:bg-slate-50">
                            <div class="d-flex align-items-center gap-2.5 min-w-0">
                                <img x-show="emp.attendance.clock_in_photo_url" :src="emp.attendance.clock_in_photo_url"
                                     loading="lazy" decoding="async"
                                     @click="previewPhotoUrl = emp.attendance.clock_in_photo_url"
                                     class="rounded-lg border border-emerald-200 object-cover cursor-pointer flex-shrink-0" style="width: 44px; height: 34px;"
                                     title="Klik untuk lihat foto Cam Stamp Clock In">
                                <div class="min-w-0">
                                    <div class="fw-bold text-slate-800 text-xs text-truncate" x-text="emp.full_name"></div>
                                    <div class="text-[10px] text-slate-500 font-mono">
                                        In <strong x-text="emp.attendance.clock_in_time"></strong>
                                        &bull; <span x-text="emp.attendance.clock_in_distance_m + 'm'"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <div class="font-mono fw-black text-sm text-emerald-700" x-text="formatElapsed(emp.attendance.clock_in_iso)"></div>
                                <div class="text-[9px] text-emerald-600 fw-semibold">LIVE RUNNING</div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Panel 2: Selesai Shift Hari Ini -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-4 py-2.5 bg-blue-50 border-b border-blue-200 d-flex align-items-center justify-content-between">
                    <div class="fw-bold text-blue-900 text-xs d-flex align-items-center gap-1.5">
                        <i class="fa-solid fa-circle-check text-blue-600"></i>
                        <span>Selesai Shift Hari Ini (Clocked Out)</span>
                    </div>
                    <span class="badge bg-blue-600 text-white rounded-pill text-[10px]" x-text="completedList.length"></span>
                </div>

                <div class="divide-y divide-slate-100 max-h-64 overflow-y-auto">
                    <template x-if="completedList.length === 0">
                        <div class="p-4 text-center text-xs text-slate-400">
                            Belum ada karyawan yang Clock Out hari ini.
                        </div>
                    </template>
                    <template x-for="emp in completedList" :key="emp.id">
                        <div class="px-3.5 py-2.5 d-flex align-items-center justify-content-between gap-2">
                            <div class="min-w-0">
                                <div class="fw-bold text-slate-800 text-xs text-truncate" x-text="emp.full_name"></div>
                                <div class="text-[10px] text-slate-500 font-mono">
                                    <span x-text="emp.attendance.clock_in_time"></span> &rarr; <span x-text="emp.attendance.clock_out_time"></span>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-1.5 flex-shrink-0">
                                <span class="badge bg-blue-50 text-blue-800 border border-blue-200 font-mono text-[10px]"
                                      x-text="emp.attendance.duration_formatted"></span>
                                <button type="button" x-show="emp.attendance.clock_in_photo_url"
                                        @click="previewPhotoUrl = emp.attendance.clock_in_photo_url"
                                        class="btn btn-xs btn-light border text-[10px] px-1.5 py-0.5" title="Foto Masuk">In</button>
                                <button type="button" x-show="emp.attendance.clock_out_photo_url"
                                        @click="previewPhotoUrl = emp.attendance.clock_out_photo_url"
                                        class="btn btn-xs btn-light border text-[10px] px-1.5 py-0.5" title="Foto Pulang">Out</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- Panel 3: Belum Absen Hari Ini -->
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 d-flex align-items-center justify-content-between">
                    <div class="fw-bold text-slate-700 text-xs">Belum Absen Hari Ini</div>
                    <span class="badge bg-slate-200 text-slate-700 rounded-pill text-[10px]" x-text="pendingList.length"></span>
                </div>
                <div class="p-2.5 d-flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">
                    <template x-if="pendingList.length === 0">
                        <span class="text-xs text-emerald-700 fw-semibold px-1">Semua karyawan aktif sudah absen hari ini!</span>
                    </template>
                    <template x-for="emp in pendingList" :key="emp.id">
                        <span class="badge border text-[11px] fw-semibold px-2 py-1 d-inline-flex align-items-center gap-1"
                              :class="emp.has_face ? 'bg-white text-slate-700 border-slate-200' : 'bg-amber-50 text-amber-800 border-amber-200'">
                            <span x-text="emp.full_name"></span>
                            <template x-if="!emp.has_face">
                                <i class="fa-solid fa-triangle-exclamation text-amber-500" title="Belum registrasi wajah"></i>
                            </template>
                        </span>
                    </template>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Preview Foto Cam Stamp -->
    <div x-show="previewPhotoUrl" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         style="background-color: rgba(15,23,42,0.78);"
         @click.self="previewPhotoUrl = null">
        <div class="bg-white rounded-xl shadow-2xl overflow-hidden max-w-3xl w-full" @click.stop>
            <div class="px-4 py-2.5 bg-slate-900 text-white d-flex align-items-center justify-content-between">
                <span class="fw-bold text-xs"><i class="fa-solid fa-image me-1.5 text-teal-400"></i>Bukti Foto Live Cam Stamp</span>
                <button type="button" @click="previewPhotoUrl = null" class="btn btn-sm btn-outline-light rounded-circle" style="width: 28px; height: 28px; padding: 0;">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="p-2 bg-slate-950 text-center">
                <img :src="previewPhotoUrl" class="img-fluid rounded-lg mx-auto" style="max-height: 75vh;">
            </div>
        </div>
    </div>
</div>

@php
    $branchConfig = [
        'id' => $activeBranch?->id,
        'name' => $activeBranch?->nama_cabang ?? 'Cabang Belum Dipilih',
        'lat' => $activeBranch?->latitude,
        'lng' => $activeBranch?->longitude,
        'radius_m' => $activeBranch?->attendance_radius_m ?: 100,
        'has_geofence' => $activeBranch ? $activeBranch->hasValidGeofence() : false,
    ];
@endphp
<script>
// Non-blocking lazy loader untuk face-api.js agar halaman & kamera langsung terbuka tanpa delay
window.__snaprintKioskScriptPromise = window.__snaprintKioskScriptPromise || null;
function loadKioskFaceApiScript() {
    if (typeof window.faceapi !== 'undefined') return Promise.resolve();
    if (window.__snaprintKioskScriptPromise) return window.__snaprintKioskScriptPromise;
    window.__snaprintKioskScriptPromise = new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = '{{ asset('vendor/face-api/face-api.js') }}';
        s.async = true;
        s.onload = () => resolve();
        s.onerror = () => {
            window.__snaprintKioskScriptPromise = null;
            reject(new Error('Gagal memuat face-api.js (cek koneksi lalu refresh)'));
        };
        document.head.appendChild(s);
    });
    return window.__snaprintKioskScriptPromise;
}

function hrisAttendanceKiosk() {
    const serverInitialMs = {{ (int) round($serverNow->valueOf()) }};
    const clientOffsetMs = serverInitialMs - Date.now();

    return {
        branch: @json($branchConfig),
        employees: @json($kioskEmployees),

        // Live server-synced clock
        serverOffsetMs: clientOffsetMs,
        nowMs: serverInitialMs,
        liveTimeStr: '{{ $serverNow->format('H:i:s') }}',
        liveDateStr: '{{ $serverNow->translatedFormat('l, d M Y') }}',

        // GPS Geofence state
        gpsReady: false,
        gpsLat: 0,
        gpsLng: 0,
        gpsAccuracy: 0,
        distanceM: 999999,
        gpsStatusText: 'Mencari sinyal GPS...',
        gpsWatchId: null,

        // Camera & On-Demand Face Recognition state (Ringan, Cepat, NO background loop)
        cameraReady: false,
        cameraError: '',
        aiReady: false,
        aiStatusText: 'Memuat AI...',
        mediaStream: null,
        labeledFaces: [],
        scanState: 'idle', // 'idle' | 'scanning' | 'matched' | 'not_found'
        scanHint: '',
        matchedEmployee: null,
        matchedScore: 0,
        submitting: false,
        feedbackMsg: '',
        feedbackOk: false,
        lastStampPhoto: null,
        lastStampCaption: '',
        previewPhotoUrl: null,

        // Kalibrasi Face Recognition (sinkron dengan AttendanceController)
        MAX_FACE_DISTANCE: 0.43,   // Wajib kemiripan >= 57%
        MIN_MATCH_MARGIN: 0.06,    // Selisih minimal vs karyawan terdekat kedua
        MIN_SCORE_PCT: 57,

        get faceReadyCount() {
            return this.employees.filter(e => e.has_face).length;
        },
        get gpsValid() {
            return this.branch.has_geofence && this.gpsReady && this.distanceM <= this.branch.radius_m;
        },
        get workingList() {
            return this.employees.filter(e => e.attendance && e.attendance.status === 'clocked_in');
        },
        get completedList() {
            return this.employees.filter(e => e.attendance && e.attendance.status === 'completed');
        },
        get pendingList() {
            return this.employees.filter(e => !e.attendance);
        },

        async init() {
            this.startClockLoop();
            this.startGpsWatch();
            window.addEventListener('beforeunload', () => this.stopCamera());
            // Buka kamera ringan & muat model AI ringan secara paralel (tidak blocking SSR)
            await Promise.all([
                this.startCamera(),
                this.loadFaceModels(),
            ]);
        },

        startClockLoop() {
            const hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            const bulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            const tick = () => {
                this.nowMs = Date.now() + this.serverOffsetMs;
                const wib = new Date(this.nowMs + (7 * 3600 * 1000));
                const hh = String(wib.getUTCHours()).padStart(2, '0');
                const mm = String(wib.getUTCMinutes()).padStart(2, '0');
                const ss = String(wib.getUTCSeconds()).padStart(2, '0');
                this.liveTimeStr = `${hh}:${mm}:${ss}`;
                this.liveDateStr = `${hari[wib.getUTCDay()]}, ${String(wib.getUTCDate()).padStart(2, '0')} ${bulan[wib.getUTCMonth()]} ${wib.getUTCFullYear()}`;
            };
            tick();
            setInterval(tick, 1000);
            // Sinkronisasi ringan setiap 5 menit (SSR sudah menyuplai jam server persis)
            setInterval(() => this.syncServerClock(), 300000);
        },

        async syncServerClock() {
            try {
                const t0 = Date.now();
                const res = await fetch('{{ route('hris.attendance.server-time') }}', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                const rtt = Date.now() - t0;
                this.serverOffsetMs = (data.timestamp_ms + Math.round(rtt / 2)) - Date.now();
            } catch (_) {}
        },

        formatElapsed(clockInIso) {
            if (!clockInIso) return '00:00:00';
            const startMs = Date.parse(clockInIso);
            const diffSec = Math.max(0, Math.floor((this.nowMs - startMs) / 1000));
            const h = String(Math.floor(diffSec / 3600)).padStart(2, '0');
            const m = String(Math.floor((diffSec % 3600) / 60)).padStart(2, '0');
            const s = String(diffSec % 60).padStart(2, '0');
            return `${h}:${m}:${s}`;
        },

        haversineMeters(lat1, lng1, lat2, lng2) {
            const R = 6371000;
            const toRad = d => d * Math.PI / 180;
            const dLat = toRad(lat2 - lat1);
            const dLng = toRad(lng2 - lng1);
            const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
            return Math.round(R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
        },

        startGpsWatch() {
            if (!navigator.geolocation) {
                this.gpsStatusText = 'Browser tidak mendukung GPS';
                return;
            }
            const onPos = (pos) => {
                this.gpsLat = pos.coords.latitude;
                this.gpsLng = pos.coords.longitude;
                this.gpsAccuracy = pos.coords.accuracy || 0;
                this.gpsReady = true;
                if (this.branch.has_geofence) {
                    this.distanceM = this.haversineMeters(this.gpsLat, this.gpsLng, Number(this.branch.lat), Number(this.branch.lng));
                }
            };
            const onErr = (err) => {
                this.gpsReady = false;
                this.gpsStatusText = 'Izin GPS ditolak / tidak tersedia: ' + err.message;
            };
            navigator.geolocation.getCurrentPosition(onPos, onErr, { enableHighAccuracy: true, timeout: 10000, maximumAge: 5000 });
            this.gpsWatchId = navigator.geolocation.watchPosition(onPos, onErr, { enableHighAccuracy: true, maximumAge: 5000 });
        },

        refreshGps() {
            this.gpsStatusText = 'Memperbarui posisi GPS...';
            if (this.gpsWatchId !== null && navigator.geolocation) {
                navigator.geolocation.clearWatch(this.gpsWatchId);
            }
            this.startGpsWatch();
        },

        stopCamera() {
            if (this.mediaStream) {
                try {
                    this.mediaStream.getTracks().forEach(t => t.stop());
                } catch (_) {}
                this.mediaStream = null;
            }
            this.cameraReady = false;
        },

        async startCamera() {
            this.stopCamera();
            const video = document.getElementById('kioskVideo');
            if (!video || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                this.cameraReady = false;
                this.cameraError = 'Webcam tidak terdeteksi atau halaman harus dibuka lewat HTTPS.';
                return;
            }

            // Stream ringan 640x480 @ 15fps -> anti lag, hemat RAM/GPU, tetap tajam untuk Cam Stamp
            const constraintCandidates = [
                { video: { width: { ideal: 640, max: 800 }, height: { ideal: 480, max: 600 }, frameRate: { ideal: 15, max: 24 }, facingMode: 'user' }, audio: false },
                { video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' }, audio: false },
                { video: { facingMode: 'user' }, audio: false },
                { video: true, audio: false },
            ];

            let lastErr = null;
            for (const constraints of constraintCandidates) {
                try {
                    const stream = await navigator.mediaDevices.getUserMedia(constraints);
                    this.mediaStream = stream;
                    video.srcObject = stream;

                    // Pantau jika kabel webcam tercabut / diambil alih aplikasi lain
                    const videoTrack = stream.getVideoTracks()[0];
                    if (videoTrack) {
                        videoTrack.onended = () => {
                            this.cameraReady = false;
                            this.cameraError = 'Koneksi kamera terputus. Klik Aktifkan Kamera untuk menyambung ulang.';
                        };
                    }

                    await video.play();
                    // Tunggu frame pertama siap (videoWidth > 0) maks 3 detik
                    const ready = await this.waitForVideoReady(video, 3000);
                    if (!ready) {
                        throw new Error('Webcam terbuka namun belum mengirim gambar (frame kosong).');
                    }

                    this.cameraReady = true;
                    this.cameraError = '';
                    return;
                } catch (e) {
                    lastErr = e;
                    this.stopCamera();
                    // Jika izin ditolak langsung hentikan percobaan fallback
                    if (e && (e.name === 'NotAllowedError' || e.name === 'PermissionDeniedError')) {
                        break;
                    }
                }
            }

            this.cameraReady = false;
            const msg = lastErr ? (lastErr.message || lastErr.name) : 'Tidak dapat mengakses kamera';
            this.cameraError = 'Gagal membuka webcam: ' + msg;
        },

        waitForVideoReady(video, timeoutMs = 3000) {
            return new Promise((resolve) => {
                if (video.readyState >= 2 && video.videoWidth > 0 && video.videoHeight > 0) {
                    resolve(true);
                    return;
                }
                let settled = false;
                const done = (ok) => {
                    if (settled) return;
                    settled = true;
                    video.removeEventListener('loadeddata', onReady);
                    video.removeEventListener('loadedmetadata', onReady);
                    clearInterval(poll);
                    clearTimeout(timer);
                    resolve(ok);
                };
                const onReady = () => {
                    if (video.videoWidth > 0 && video.videoHeight > 0) done(true);
                };
                video.addEventListener('loadeddata', onReady);
                video.addEventListener('loadedmetadata', onReady);
                const poll = setInterval(onReady, 80);
                const timer = setTimeout(() => done(video.videoWidth > 0 && video.videoHeight > 0), timeoutMs);
            });
        },

        isVideoHealthy(video) {
            if (!video || !this.mediaStream) return false;
            const tracks = this.mediaStream.getVideoTracks();
            const hasLiveTrack = tracks.some(t => t.readyState === 'live' && t.enabled);
            return hasLiveTrack && !video.paused && video.readyState >= 2 && video.videoWidth > 0 && video.videoHeight > 0;
        },

        async loadFaceModels() {
            try {
                this.aiStatusText = 'Memuat AI Cepat...';
                await loadKioskFaceApiScript();
                const modelUrl = '{{ asset('vendor/face-api/models') }}';

                // Gunakan TinyFaceDetector (193 KB, 29x lebih ringan dari SSD) + Full 68 Landmarks (akurat)
                await Promise.all([
                    faceapi.nets.tinyFaceDetector.loadFromUri(modelUrl),
                    faceapi.nets.faceLandmark68Net.loadFromUri(modelUrl),
                    faceapi.nets.faceRecognitionNet.loadFromUri(modelUrl),
                ]);

                this.labeledFaces = [];
                for (const emp of this.employees) {
                    if (emp.has_face && Array.isArray(emp.descriptors) && emp.descriptors.length > 0) {
                        const vecs = emp.descriptors
                            .filter(v => Array.isArray(v) && v.length === 128)
                            .map(v => new Float32Array(v));
                        if (vecs.length > 0) {
                            this.labeledFaces.push({ employee: emp, vectors: vecs });
                        }
                    }
                }

                this.aiReady = true;
                this.aiStatusText = this.labeledFaces.length > 0
                    ? `AI Siap (${this.labeledFaces.length} Wajah · Fast)`
                    : 'AI Siap (0 Wajah · Fast)';
            } catch (e) {
                this.aiReady = false;
                this.aiStatusText = 'Error AI: ' + e.message;
            }
        },

        /**
         * Tangkap frame stabil ke offscreen canvas (<= 480px) agar deteksi GPU/WebGL super cepat (~50ms) & anti-freeze.
         */
        captureAnalysisCanvas(video, maxWidth = 480) {
            const vw = video.videoWidth || 640;
            const vh = video.videoHeight || 480;
            const scale = Math.min(1, maxWidth / vw);
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(160, Math.round(vw * scale));
            canvas.height = Math.max(120, Math.round(vh * scale));
            canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
            return { canvas, scaleX: vw / canvas.width, scaleY: vh / canvas.height };
        },

        async detectFacesOnCanvas(canvas) {
            // Pass 1: 320px super cepat (~40-60ms)
            let dets = await faceapi
                .detectAllFaces(canvas, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.35 }))
                .withFaceLandmarks()
                .withFaceDescriptors();

            // Pass 2: fallback 416px hanya jika Pass 1 belum menangkap wajah (posisi agak jauh / redup)
            if (!dets || dets.length === 0) {
                dets = await faceapi
                    .detectAllFaces(canvas, new faceapi.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.30 }))
                    .withFaceLandmarks()
                    .withFaceDescriptors();
            }
            return dets || [];
        },

        /**
         * Saring wajah utama (foreground) agar poster/pelanggan jauh di belakang toko tidak memicu false multi-face,
         * namun tetap MENOLAK keras jika ada 2 orang berdiri berdampingan di depan kamera.
         */
        filterForegroundFaces(detections) {
            if (!detections || detections.length <= 1) return detections || [];
            const sorted = [...detections].sort((a, b) => {
                const areaA = a.detection.box.width * a.detection.box.height;
                const areaB = b.detection.box.width * b.detection.box.height;
                return areaB - areaA;
            });
            const primaryWidth = sorted[0].detection.box.width;
            return sorted.filter(d => d.detection.box.width >= primaryWidth * 0.48);
        },

        /**
         * Hitung kecocokan 128-d terhadap seluruh karyawan cabang + cek margin ambiguitas anti-spoof.
         */
        evaluateDescriptorMatch(liveDescriptor) {
            let best = null;
            let secondBest = null;

            for (const entry of this.labeledFaces) {
                let minDist = Infinity;
                for (const refVec of entry.vectors) {
                    const d = faceapi.euclideanDistance(liveDescriptor, refVec);
                    if (d < minDist) minDist = d;
                }
                const candidate = { employee: entry.employee, distance: minDist };
                if (!best || minDist < best.distance) {
                    secondBest = best;
                    best = candidate;
                } else if (!secondBest || minDist < secondBest.distance) {
                    secondBest = candidate;
                }
            }

            if (!best) {
                return { matched: false, employee: null, distance: 1, pct: 0, ambiguous: false, secondName: null };
            }

            const pct = Math.max(0, Math.min(99, Math.round((1 - best.distance) * 100)));
            const marginOk = !secondBest || (secondBest.distance - best.distance) >= this.MIN_MATCH_MARGIN;
            const thresholdOk = best.distance <= this.MAX_FACE_DISTANCE;

            return {
                matched: thresholdOk && marginOk,
                employee: best.employee,
                distance: best.distance,
                pct,
                ambiguous: thresholdOk && !marginOk,
                secondName: secondBest ? secondBest.employee.full_name : null,
            };
        },

        clearOverlay() {
            const overlay = document.getElementById('kioskOverlay');
            if (overlay) {
                const ctx = overlay.getContext('2d');
                ctx.clearRect(0, 0, overlay.width, overlay.height);
            }
        },

        drawBoxes(video, items) {
            const overlay = document.getElementById('kioskOverlay');
            if (!overlay || !video || !video.videoWidth) return;
            overlay.width = video.videoWidth;
            overlay.height = video.videoHeight;
            const ctx = overlay.getContext('2d');
            ctx.clearRect(0, 0, overlay.width, overlay.height);

            for (const item of items) {
                const box = item.box;
                const mirroredX = overlay.width - box.x - box.width;
                ctx.strokeStyle = item.color;
                ctx.lineWidth = 3;
                ctx.strokeRect(mirroredX, box.y, box.width, box.height);

                if (item.label) {
                    ctx.font = 'bold 14px system-ui, sans-serif';
                    const textW = ctx.measureText(item.label).width + 16;
                    const labelX = Math.max(4, Math.min(overlay.width - textW - 4, mirroredX));
                    const labelY = Math.max(4, box.y - 28);
                    ctx.fillStyle = item.color;
                    ctx.fillRect(labelX, labelY, textW, 24);
                    ctx.fillStyle = '#ffffff';
                    ctx.fillText(item.label, labelX + 8, labelY + 17);
                }
            }
        },

        scaleBox(box, scaleX, scaleY) {
            return {
                x: box.x * scaleX,
                y: box.y * scaleY,
                width: box.width * scaleX,
                height: box.height * scaleY,
            };
        },

        resetScan() {
            this.scanState = 'idle';
            this.scanHint = '';
            this.matchedEmployee = null;
            this.matchedScore = 0;
            this.feedbackMsg = '';
            this.clearOverlay();
        },

        /**
         * On-Demand Face Recognition (SSD MobileNet v1 HD + Full 68 Landmarks, Anti-Loop & Anti-Spoof):
         * - Tangkap frame stabil, deteksi maksimal 2 frame HANYA jika frame 1 kosong (TIDAK looping 5x).
         * - Saring wajah utama (foreground): tolak jika > 1 orang berdiri di depan kamera.
         * - Threshold Euclidean <= 0.43 (>= 57%) + margin anti-ambigu >= 6% antar karyawan.
         * - Langsung STOP seketika setelah hasil keluar.
         */
        async scanFaceNow() {
            if (!this.aiReady || !this.cameraReady || this.scanState === 'scanning') return;
            if (this.labeledFaces.length === 0) {
                this.scanState = 'not_found';
                this.scanHint = 'Belum ada karyawan dengan foto wajah terdaftar di cabang ini. Registrasi wajah dulu di menu Data Karyawan.';
                return;
            }

            const video = document.getElementById('kioskVideo');
            if (!this.isVideoHealthy(video)) {
                this.cameraReady = false;
                this.cameraError = 'Stream kamera terhenti. Klik Aktifkan Kamera lalu scan kembali.';
                this.scanState = 'not_found';
                this.scanHint = 'Kamera belum mengirim gambar. Klik tombol Aktifkan Kamera di layar video.';
                return;
            }

            this.scanState = 'scanning';
            this.scanHint = '';
            this.matchedEmployee = null;
            this.matchedScore = 0;
            this.feedbackMsg = '';
            this.clearOverlay();

            try {
                let foreground = [];
                let scaleX = 1;
                let scaleY = 1;

                // Beri 1 frame UI agar status "Memindai..." langsung tampil halus sebelum inferensi
                await new Promise(r => setTimeout(r, 16));

                // Maksimal 2 snapshot HANYA bila frame #1 belum menangkap wajah (tidak looping!)
                for (let attempt = 0; attempt < 2; attempt++) {
                    const snap = this.captureAnalysisCanvas(video, 480);
                    scaleX = snap.scaleX;
                    scaleY = snap.scaleY;
                    const detections = await this.detectFacesOnCanvas(snap.canvas);
                    foreground = this.filterForegroundFaces(detections);
                    if (foreground.length > 0) break;
                    if (attempt === 0) {
                        await new Promise(r => setTimeout(r, 180));
                    }
                }

                // 0 wajah -> langsung STOP
                if (foreground.length === 0) {
                    this.scanState = 'not_found';
                    this.scanHint = 'Wajah tidak terdeteksi di kamera. Pastikan pencahayaan cukup, tidak membelakangi cahaya terang, dan hadapkan 1 wajah lurus ke tengah kamera.';
                    return;
                }

                // > 1 wajah foreground -> tampilkan kotak merah di semua wajah & langsung STOP
                if (foreground.length > 1) {
                    this.drawBoxes(video, foreground.map((d, idx) => ({
                        box: this.scaleBox(d.detection.box, scaleX, scaleY),
                        label: `Wajah #${idx + 1} (Terlalu Banyak Orang)`,
                        color: '#ef4444',
                    })));
                    this.scanState = 'not_found';
                    this.scanHint = `Terdeteksi ${foreground.length} wajah di depan kamera! Pastikan HANYA 1 orang yang berdiri di depan kamera saat absensi.`;
                    return;
                }

                // Tepat 1 wajah foreground -> evaluasi kecocokan & langsung STOP
                const face = foreground[0];
                const scaledBox = this.scaleBox(face.detection.box, scaleX, scaleY);
                const result = this.evaluateDescriptorMatch(face.descriptor);

                if (result.matched && result.employee) {
                    this.matchedEmployee = result.employee;
                    this.matchedScore = Math.max(this.MIN_SCORE_PCT, result.pct);
                    this.scanState = 'matched';
                    this.drawBoxes(video, [{
                        box: scaledBox,
                        label: `${result.employee.full_name} (${this.matchedScore}%)`,
                        color: '#10b981',
                    }]);
                    return;
                }

                // Tidak cocok / ambigu -> kotak merah + info jelas & langsung STOP
                this.scanState = 'not_found';
                if (result.ambiguous) {
                    this.drawBoxes(video, [{
                        box: scaledBox,
                        label: `Ambigu (${result.pct}%)`,
                        color: '#f59e0b',
                    }]);
                    this.scanHint = `Wajah terlalu mirip antara ${result.employee.full_name} dan ${result.secondName} (${result.pct}%). Hadap kamera lebih dekat & lurus lalu coba scan sekali lagi.`;
                } else {
                    this.drawBoxes(video, [{
                        box: scaledBox,
                        label: `Tidak Dikenali (${result.pct}%)`,
                        color: '#ef4444',
                    }]);
                    this.scanHint = `Wajah tidak cocok dengan karyawan terdaftar (kemiripan tertinggi ${result.pct}%, minimal wajib ${this.MIN_SCORE_PCT}%). Jika ini karyawan baru, pastikan sudah daftar/update wajah di menu Data Karyawan.`;
                }
            } catch (e) {
                this.scanState = 'not_found';
                this.scanHint = 'Gagal memproses deteksi wajah: ' + e.message;
            }
        },

        generateCamStampPhoto(sourceCanvas, action, verifiedScore) {
            // Skala optimal maks 720px agar ukuran upload hemat (~45KB, super cepat di Wi-Fi toko) namun teks tetap tajam
            const sw = sourceCanvas.width || 640;
            const sh = sourceCanvas.height || 480;
            const scale = Math.min(1, 720 / sw);
            const w = Math.max(480, Math.round(sw * scale));
            const h = Math.max(320, Math.round(sh * scale));
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');

            ctx.drawImage(sourceCanvas, 0, 0, w, h);

            const barH = Math.max(106, Math.round(h * 0.24));
            const grad = ctx.createLinearGradient(0, h - barH - 18, 0, h);
            grad.addColorStop(0, 'rgba(15, 23, 42, 0)');
            grad.addColorStop(0.25, 'rgba(15, 23, 42, 0.85)');
            grad.addColorStop(1, 'rgba(15, 23, 42, 0.96)');
            ctx.fillStyle = grad;
            ctx.fillRect(0, h - barH - 18, w, barH + 18);

            const actionLabel = action === 'clock_in' ? 'CLOCK IN' : 'CLOCK OUT';
            const badgeColor = action === 'clock_in' ? '#10b981' : '#f59e0b';
            ctx.fillStyle = badgeColor;
            ctx.fillRect(16, h - barH + 8, 114, 24);
            ctx.fillStyle = action === 'clock_in' ? '#ffffff' : '#0f172a';
            ctx.font = 'bold 13px system-ui, sans-serif';
            ctx.fillText(actionLabel, 28, h - barH + 24);

            ctx.fillStyle = 'rgba(20, 184, 166, 0.9)';
            ctx.fillRect(138, h - barH + 8, 146, 24);
            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 12px system-ui, sans-serif';
            ctx.fillText(`FACE MATCH ${verifiedScore}%`, 148, h - barH + 24);

            ctx.fillStyle = '#ffffff';
            ctx.font = 'bold 18px system-ui, sans-serif';
            ctx.fillText(`${this.matchedEmployee.full_name} (${this.matchedEmployee.employee_code})`, 16, h - barH + 56);

            ctx.fillStyle = '#e2e8f0';
            ctx.font = '600 12px monospace';
            ctx.fillText(
                `${this.branch.name} | GPS: ${this.gpsLat.toFixed(6)}, ${this.gpsLng.toFixed(6)} | Jarak ${this.distanceM}m (VALID <= ${this.branch.radius_m}m)`,
                16,
                h - barH + 80
            );

            ctx.textAlign = 'right';
            ctx.fillStyle = '#5eead4';
            ctx.font = 'bold 22px monospace';
            ctx.fillText(`${this.liveTimeStr} WIB`, w - 16, h - barH + 46);
            ctx.fillStyle = '#f8fafc';
            ctx.font = '600 13px system-ui, sans-serif';
            ctx.fillText(this.liveDateStr, w - 16, h - barH + 66);
            ctx.fillStyle = '#94a3b8';
            ctx.font = '11px monospace';
            ctx.fillText('SNAPRINT HRIS LIVE CAM STAMP', w - 16, h - barH + 84);
            ctx.textAlign = 'left';

            return canvas.toDataURL('image/jpeg', 0.78);
        },

        async submitAttendance(action) {
            if (!this.matchedEmployee || !this.gpsValid || !this.cameraReady || this.submitting) return;
            const video = document.getElementById('kioskVideo');
            if (!this.isVideoHealthy(video)) {
                this.feedbackOk = false;
                this.feedbackMsg = 'Kamera sedang terhenti. Klik Aktifkan Kamera lalu coba lagi.';
                return;
            }

            this.submitting = true;
            this.feedbackMsg = '';
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 20000);

            try {
                await new Promise(r => setTimeout(r, 16));

                // 1. Tangkap frame live persis di detik tombol ditekan (+ 1 retry ringan jika karyawan baru menunduk melihat mouse)
                let fullCanvas = null;
                let foreground = [];

                for (let attempt = 0; attempt < 2; attempt++) {
                    fullCanvas = document.createElement('canvas');
                    fullCanvas.width = video.videoWidth || 640;
                    fullCanvas.height = video.videoHeight || 480;
                    fullCanvas.getContext('2d').drawImage(video, 0, 0, fullCanvas.width, fullCanvas.height);

                    const aiSnap = this.captureAnalysisCanvas(video, 480);
                    const liveDetections = await this.detectFacesOnCanvas(aiSnap.canvas);
                    foreground = this.filterForegroundFaces(liveDetections);
                    if (foreground.length > 0) break;
                    if (attempt === 0) {
                        await new Promise(r => setTimeout(r, 180));
                    }
                }

                if (foreground.length === 0) {
                    this.feedbackOk = false;
                    this.feedbackMsg = 'Wajah belum terlihat lurus saat tombol ditekan. Hadap ke kamera lalu klik tombol Clock In / Out sekali lagi.';
                    return;
                }
                if (foreground.length > 1) {
                    this.feedbackOk = false;
                    this.feedbackMsg = `Terdeteksi ${foreground.length} wajah di depan kamera saat absen! Pastikan HANYA ${this.matchedEmployee.full_name} yang berdiri di depan kamera.`;
                    return;
                }

                const liveDescriptor = foreground[0].descriptor;
                const liveEval = this.evaluateDescriptorMatch(liveDescriptor);

                if (!liveEval.matched || !liveEval.employee || String(liveEval.employee.id) !== String(this.matchedEmployee.id)) {
                    const targetName = this.matchedEmployee.full_name;
                    this.resetScan();
                    this.feedbackOk = false;
                    this.feedbackMsg = liveEval.ambiguous
                        ? `DITOLAK! Wajah terlalu ambigu (${liveEval.pct}%). Hadap kamera lebih jelas lalu scan ulang.`
                        : `DITOLAK! Wajah saat tombol ditekan tidak cocok dengan ${targetName} (kemiripan ${liveEval.pct}%, minimal wajib ${this.MIN_SCORE_PCT}%). Tidak bisa diwakilkan / tukar wajah.`;
                    return;
                }

                // 2. Cetak Cam Stamp terkompresi langsung (tanpa extra roundtrip clock; server menyimpan timestamp otoritatif)
                const verifiedScore = Math.max(this.MIN_SCORE_PCT, liveEval.pct);
                this.matchedScore = verifiedScore;
                const stampedBase64 = this.generateCamStampPhoto(fullCanvas, action, verifiedScore);

                const res = await fetch('{{ route('hris.attendance.record') }}', {
                    method: 'POST',
                    signal: controller.signal,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        employee_id: this.matchedEmployee.id,
                        action: action,
                        latitude: this.gpsLat,
                        longitude: this.gpsLng,
                        face_score: verifiedScore,
                        face_descriptor: Array.from(liveDescriptor),
                        photo_base64: stampedBase64,
                    })
                });

                const data = await res.json();
                if (res.ok && data.success) {
                    this.feedbackOk = true;
                    this.feedbackMsg = data.message;
                    this.lastStampPhoto = action === 'clock_in'
                        ? (data.attendance.clock_in_photo_url || stampedBase64)
                        : (data.attendance.clock_out_photo_url || stampedBase64);
                    this.lastStampCaption = `${this.matchedEmployee.full_name} · ${action === 'clock_in' ? 'CLOCK IN' : 'CLOCK OUT'} · ${this.liveDateStr} ${this.liveTimeStr} WIB`;

                    const idx = this.employees.findIndex(e => e.id === this.matchedEmployee.id);
                    if (idx !== -1) {
                        this.employees[idx].attendance = data.attendance;
                        this.matchedEmployee = this.employees[idx];
                    }
                } else {
                    this.feedbackOk = false;
                    this.feedbackMsg = data.message || 'Gagal mencatat absensi.';
                }
            } catch (e) {
                this.feedbackOk = false;
                this.feedbackMsg = e.name === 'AbortError'
                    ? 'Koneksi ke server lambat/timeout (20 detik). Klik tombol absen sekali lagi.'
                    : 'Error koneksi ke server: ' + e.message;
            } finally {
                clearTimeout(timeoutId);
                this.submitting = false;
            }
        }
    };
}
</script>
@endsection
