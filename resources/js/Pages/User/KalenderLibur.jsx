import React, { useMemo, useState } from 'react';
import { Head } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, CalendarDays } from 'lucide-react';
import LayoutTemplate from '@/Layouts/LayoutTemplate';

const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const NAMA_HARI = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
const JENIS = { tanggal_merah: 'Tanggal Merah', cuti_bersama: 'Cuti Bersama' };

const kunci = (t, b, h) => `${t}-${String(b).padStart(2, '0')}-${String(h).padStart(2, '0')}`;

// Halaman hanya untuk melihat hari libur. Tambah/ubah/hapus libur dilakukan HRD di "Atur Hari Libur".
export default function KalenderLibur({ holidays = {}, tahun, bulan }) {
  const sekarang = new Date();
  const [thn, setThn] = useState(Number(tahun) || sekarang.getFullYear());
  const [bln, setBln] = useState(Number(bulan) || sekarang.getMonth() + 1);
  const hariIni = kunci(sekarang.getFullYear(), sekarang.getMonth() + 1, sekarang.getDate());

  const geser = (n) => {
    const d = new Date(thn, bln - 1 + n, 1);
    setThn(d.getFullYear());
    setBln(d.getMonth() + 1);
  };

  const sel = useMemo(() => {
    const awal = new Date(thn, bln - 1, 1).getDay();
    const jumlah = new Date(thn, bln, 0).getDate();
    return [...Array(awal).fill(null), ...Array.from({ length: jumlah }, (_, i) => i + 1)];
  }, [thn, bln]);

  const daftarBulan = useMemo(
    () => Object.entries(holidays)
      .filter(([tgl]) => tgl.startsWith(`${thn}-${String(bln).padStart(2, '0')}-`))
      .sort(([a], [b]) => a.localeCompare(b)),
    [holidays, thn, bln],
  );

  return (
    <LayoutTemplate>
      <Head title="Kalender Kantor" />
      <div className="p-4 sm:p-6 max-w-5xl mx-auto">
        <div className="flex items-center gap-3 mb-5">
          <CalendarDays className="w-7 h-7 text-blue-600" />
          <div>
            <h1 className="text-xl sm:text-2xl font-bold text-gray-900">Kalender Kantor</h1>
            <p className="text-sm text-gray-500">Daftar tanggal merah dan cuti bersama perusahaan.</p>
          </div>
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-3 gap-5">
          <div className="lg:col-span-2 bg-white rounded-xl border border-gray-200 p-4 sm:p-5">
            <div className="flex items-center justify-between mb-4">
              <button type="button" onClick={() => geser(-1)} className="p-2 rounded-lg hover:bg-gray-100" aria-label="Bulan sebelumnya">
                <ChevronLeft className="w-5 h-5" />
              </button>
              <h2 className="font-semibold text-gray-900">{NAMA_BULAN[bln - 1]} {thn}</h2>
              <button type="button" onClick={() => geser(1)} className="p-2 rounded-lg hover:bg-gray-100" aria-label="Bulan berikutnya">
                <ChevronRight className="w-5 h-5" />
              </button>
            </div>

            <div className="grid grid-cols-7 gap-1 mb-1 text-center text-xs font-semibold text-gray-500">
              {NAMA_HARI.map((h, i) => <div key={h} className={i === 0 ? 'text-red-500' : ''}>{h}</div>)}
            </div>
            <div className="grid grid-cols-7 gap-1">
              {sel.map((hari, i) => {
                if (!hari) return <div key={`k${i}`} />;
                const k = kunci(thn, bln, hari);
                const libur = holidays[k];
                const merah = libur?.jenis === 'tanggal_merah';
                const bersama = libur?.jenis === 'cuti_bersama';
                const minggu = i % 7 === 0;
                return (
                  <div
                    key={k}
                    title={libur ? `${libur.name} (${JENIS[libur.jenis] || 'Libur'})` : undefined}
                    className={`aspect-square flex items-center justify-center rounded-lg text-sm border ${
                      merah ? 'bg-red-100 border-red-300 text-red-700 font-semibold'
                        : bersama ? 'bg-orange-100 border-orange-300 text-orange-700 font-semibold'
                          : minggu ? 'border-transparent text-red-500'
                            : 'border-transparent text-gray-700'
                    } ${k === hariIni ? 'ring-2 ring-blue-500' : ''}`}
                  >
                    {hari}
                  </div>
                );
              })}
            </div>

            <div className="flex flex-wrap gap-4 mt-4 text-xs text-gray-600">
              <span className="flex items-center gap-1.5"><i className="w-3 h-3 rounded bg-red-200 border border-red-300" />Tanggal Merah</span>
              <span className="flex items-center gap-1.5"><i className="w-3 h-3 rounded bg-orange-200 border border-orange-300" />Cuti Bersama</span>
              <span className="flex items-center gap-1.5"><i className="w-3 h-3 rounded ring-2 ring-blue-500" />Hari ini</span>
            </div>
          </div>

          <div className="bg-white rounded-xl border border-gray-200 p-4 sm:p-5">
            <h3 className="font-semibold text-gray-900 mb-3">Libur bulan {NAMA_BULAN[bln - 1]}</h3>
            {daftarBulan.length === 0 ? (
              <p className="text-sm text-gray-500">Tidak ada atau belum ditetapkan.</p>
            ) : (
              <ul className="space-y-2">
                {daftarBulan.map(([tgl, libur]) => {
                  const d = new Date(`${tgl}T00:00:00`);
                  return (
                    <li key={tgl} className="flex items-start gap-3 text-sm">
                      <span className={`shrink-0 w-10 text-center rounded-lg py-1 font-bold ${libur.jenis === 'cuti_bersama' ? 'bg-orange-100 text-orange-700' : 'bg-red-100 text-red-700'}`}>
                        {d.getDate()}
                      </span>
                      <span>
                        <span className="block font-medium text-gray-900">{libur.name}</span>
                        <span className="block text-xs text-gray-500">
                          {['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][d.getDay()]} · {JENIS[libur.jenis] || 'Libur'}
                        </span>
                      </span>
                    </li>
                  );
                })}
              </ul>
            )}
          </div>
        </div>
      </div>
    </LayoutTemplate>
  );
}
