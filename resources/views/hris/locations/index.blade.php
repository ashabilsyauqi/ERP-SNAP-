@extends('layouts.app')

@section('title', 'Pengaturan Lokasi Absensi Cabang (Google Maps)')
@section('page-title', 'Lokasi Cabang (Google Maps)')

@section('action-buttons')
<span class="badge bg-teal-50 text-teal-800 border border-teal-200 px-2.5 py-1.5 text-xs fw-semibold text-nowrap">
    <i class="fa-solid fa-location-dot me-1"></i> Geofence Radius Absensi Cabang
</span>
@endsection

@section('content')
<div class="space-y-4">
    <div class="bg-white border border-slate-200 rounded-xl p-3.5 shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-teal-50 text-teal-700 border border-teal-200 d-flex align-items-center justify-content-center flex-shrink-0">
                <i class="fa-solid fa-location-dot fs-5"></i>
            </div>
            <div>
                <h6 class="fw-bold text-slate-900 mb-0">Titik Lokasi Geofencing Absensi (Google Maps)</h6>
                <p class="text-xs text-slate-500 mb-0 mt-0.5">
                    Tempel link Google Maps toko (mis. <code>https://maps.app.goo.gl/...</code> atau URL Google Maps) untuk menentukan titik pusat radius <strong>100 meter</strong> validasi absensi.
                </p>
            </div>
        </div>
        <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 px-3 py-1.5 text-xs fw-semibold text-nowrap">
            <i class="fa-solid fa-shield-halved me-1"></i> Validasi Radius Otomatis Server + GPS
        </span>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        @foreach($branches as $branch)
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden"
                 x-data="{
                     mapsUrl: @js($branch->maps_url ?? ''),
                     lat: @js($branch->latitude ?? ''),
                     lng: @js($branch->longitude ?? ''),
                     radius: @js($branch->attendance_radius_m ?: 100),
                     parsing: false,
                     parseMsg: '',
                     parseOk: false,
                     async parseLink() {
                         if (!this.mapsUrl || !this.mapsUrl.trim()) {
                             this.parseOk = false;
                             this.parseMsg = 'Tempel link Google Maps terlebih dahulu.';
                             return;
                         }
                         this.parsing = true;
                         this.parseMsg = 'Membaca koordinat dari Google Maps...';
                         this.parseOk = false;
                         try {
                             const res = await fetch('{{ route('hris.locations.parse-maps') }}', {
                                 method: 'POST',
                                 headers: {
                                     'Content-Type': 'application/json',
                                     'Accept': 'application/json',
                                     'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                 },
                                 body: JSON.stringify({ maps_url: this.mapsUrl })
                             });
                             const data = await res.json();
                             if (res.ok && data.success) {
                                 this.lat = data.latitude;
                                 this.lng = data.longitude;
                                 this.parseOk = true;
                                 this.parseMsg = data.message;
                             } else {
                                 this.parseOk = false;
                                 this.parseMsg = data.message || 'Gagal membaca koordinat dari link.';
                             }
                         } catch (err) {
                             this.parseOk = false;
                             this.parseMsg = 'Koneksi gagal saat membaca link Google Maps.';
                         } finally {
                             this.parsing = false;
                         }
                     },
                     useCurrentGps() {
                         if (!navigator.geolocation) {
                             this.parseOk = false;
                             this.parseMsg = 'Browser tidak mendukung GPS / Geolocation.';
                             return;
                         }
                         this.parseMsg = 'Mengambil koordinat GPS perangkat saat ini...';
                         this.parseOk = false;
                         navigator.geolocation.getCurrentPosition(
                             (pos) => {
                                 this.lat = Number(pos.coords.latitude.toFixed(7));
                                 this.lng = Number(pos.coords.longitude.toFixed(7));
                                 this.mapsUrl = `https://www.google.com/maps?q=${this.lat},${this.lng}`;
                                 this.parseOk = true;
                                 this.parseMsg = `Koordinat perangkat diambil (akurasi ±${Math.round(pos.coords.accuracy)}m). Klik Simpan Titik Lokasi.`;
                             },
                             (err) => {
                                 this.parseOk = false;
                                 this.parseMsg = 'Gagal membaca GPS perangkat: ' + err.message;
                             },
                             { enableHighAccuracy: true, timeout: 10000 }
                         );
                     }
                 }">
                <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="fw-bold text-slate-900 text-sm">{{ $branch->nama_cabang }}</div>
                        <div class="text-[11px] text-slate-500">{{ $branch->alamat ?: '-' }} &bull; {{ $branch->employees_count }} karyawan aktif</div>
                    </div>
                    @if($branch->hasValidGeofence())
                        <span class="badge bg-emerald-50 text-emerald-700 border border-emerald-200 px-2.5 py-1 text-[11px] fw-semibold text-nowrap">
                            <i class="fa-solid fa-circle-check me-1"></i> Aktif ({{ $branch->attendance_radius_m ?: 100 }}m)
                        </span>
                    @else
                        <span class="badge bg-amber-50 text-amber-800 border border-amber-300 px-2.5 py-1 text-[11px] fw-semibold text-nowrap">
                            <i class="fa-solid fa-triangle-exclamation me-1"></i> Belum Diatur
                        </span>
                    @endif
                </div>

                <form method="POST" action="{{ route('hris.locations.update', $branch->id) }}" class="p-4 space-y-3">
                    @csrf
                    @method('PUT')

                    <div>
                        <label class="form-label text-xs fw-bold text-slate-700 mb-1">Link Google Maps Toko</label>
                        <div class="input-group input-group-sm">
                            <input type="text" name="maps_url" x-model="mapsUrl"
                                   placeholder="https://maps.app.goo.gl/... atau https://www.google.com/maps/place/..."
                                   class="form-control text-xs">
                            <button type="button" @click="parseLink()" :disabled="parsing"
                                    class="btn btn-primary text-xs fw-semibold text-nowrap">
                                <i class="fa-solid" :class="parsing ? 'fa-spinner fa-spin' : 'fa-wand-magic-sparkles'"></i>
                                <span class="ms-1">Ambil Koordinat</span>
                            </button>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-1.5">
                            <span class="text-[11px] text-slate-400">Mendukung link <code>share.google</code>, <code>maps.app.goo.gl</code>, URL browser, atau teks <code>lat, lng</code>.</span>
                            <button type="button" @click="useCurrentGps()" class="btn btn-link p-0 text-[11px] fw-semibold text-teal-700 text-decoration-none text-nowrap">
                                <i class="fa-solid fa-crosshairs me-0.5"></i> Pakai GPS Perangkat Ini
                            </button>
                        </div>
                        <template x-if="parseMsg">
                            <div class="mt-2 px-2.5 py-1.5 rounded-lg text-[11px] fw-semibold border"
                                 :class="parseOk ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'"
                                 x-text="parseMsg"></div>
                        </template>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label class="form-label text-[11px] fw-bold text-slate-600 mb-1">Latitude</label>
                            <input type="text" name="latitude" x-model="lat" required placeholder="-6.2835123"
                                   class="form-control form-control-sm font-mono text-xs">
                        </div>
                        <div>
                            <label class="form-label text-[11px] fw-bold text-slate-600 mb-1">Longitude</label>
                            <input type="text" name="longitude" x-model="lng" required placeholder="107.0431234"
                                   class="form-control form-control-sm font-mono text-xs">
                        </div>
                        <div>
                            <label class="form-label text-[11px] fw-bold text-slate-600 mb-1">Radius Valid (Meter)</label>
                            <input type="number" name="attendance_radius_m" x-model="radius" min="10" max="5000" required
                                   class="form-control form-control-sm font-mono text-xs fw-bold">
                        </div>
                    </div>

                    <template x-if="lat && lng">
                        <div class="rounded-lg overflow-hidden border border-slate-200 bg-slate-100">
                            <iframe :src="`https://maps.google.com/maps?q=${lat},${lng}&z=17&output=embed`"
                                    width="100%" height="170" style="border:0;" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                        </div>
                    </template>

                    <div class="d-flex align-items-center justify-content-between pt-2 border-t border-slate-100">
                        <template x-if="lat && lng">
                            <a :href="`https://www.google.com/maps?q=${lat},${lng}`" target="_blank"
                               class="text-xs text-blue-700 fw-semibold text-decoration-none hover:underline">
                                <i class="fa-solid fa-up-right-from-square me-1"></i> Cek di Google Maps
                            </a>
                        </template>
                        <template x-if="!lat || !lng">
                            <span class="text-[11px] text-slate-400">Belum ada koordinat</span>
                        </template>
                        <button type="submit" class="btn-odoo-primary border-0 text-xs fw-semibold px-3 py-1.5">
                            <i class="fa-solid fa-floppy-disk me-1"></i> Simpan Titik Lokasi
                        </button>
                    </div>
                </form>
            </div>
        @endforeach
    </div>
</div>
@endsection
