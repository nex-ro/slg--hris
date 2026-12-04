import { useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, ChevronDown, ChevronUp, RotateCcw } from 'lucide-react';
import LayoutTemplate from '@/Layouts/LayoutTemplate';
import ThSortir from '@/Components/ThSortir';

const LABEL = 'block text-xs font-medium text-gray-700';
const INPUT = 'mt-1 block w-full h-10 rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500';

const WARNA = {
  Login: 'bg-blue-50 text-blue-700 border-blue-200',
  Logout: 'bg-gray-100 text-gray-700 border-gray-200',
  'Login gagal': 'bg-red-50 text-red-700 border-red-200',
  Setujui: 'bg-green-50 text-green-700 border-green-200',
  Tolak: 'bg-red-50 text-red-700 border-red-200',
  Hapus: 'bg-red-50 text-red-700 border-red-200',
  Ubah: 'bg-amber-50 text-amber-700 border-amber-200',
  'Tambah/Kirim': 'bg-indigo-50 text-indigo-700 border-indigo-200',
};

const waktu = (iso) =>
  new Date(iso).toLocaleString('id-ID', {
    timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric',
    hour: '2-digit', minute: '2-digit', second: '2-digit',
  });

const peramban = (ua = '') => {
  const nama = /Edg\//.test(ua) ? 'Edge' : /OPR\//.test(ua) ? 'Opera' : /Firefox\//.test(ua) ? 'Firefox'
    : /Chrome\//.test(ua) ? 'Chrome' : /Safari\//.test(ua) ? 'Safari' : '';
  const os = /Android/.test(ua) ? 'Android' : /iPhone|iPad/.test(ua) ? 'iOS' : /Windows/.test(ua) ? 'Windows'
    : /Mac OS/.test(ua) ? 'macOS' : /Linux/.test(ua) ? 'Linux' : '';
  return [nama, os].filter(Boolean).join(' · ') || '-';
};

function LogAktivitas() {
  const { logs, urut, filter = {}, daftarUser = [], daftarAksi = [] } = usePage().props;
  const [buka, setBuka] = useState(null);
  const [isian, setIsian] = useState({ user: filter.user || '', dari: filter.dari || '', sampai: filter.sampai || '', aksi: filter.aksi || '' });
  const jeda = useRef(null);

  // Buka halaman pertama dengan filter & urutan terpilih; isian kosong tidak ikut di URL
  const muat = (nilai, urutan = urut) => {
    const query = Object.fromEntries(Object.entries(nilai).filter(([, v]) => v));
    if (urutan) Object.assign(query, { urut: urutan.key, arah: urutan.arah });
    router.get('/log-aktivitas', query, { preserveState: true, preserveScroll: true, replace: true });
  };

  const ubahFilter = (kunci, v) => {
    const nilai = { ...isian, [kunci]: v };
    setIsian(nilai);
    clearTimeout(jeda.current);
    // Nama diketik huruf demi huruf: tunggu sebentar sebelum memuat
    jeda.current = setTimeout(() => muat(nilai), kunci === 'user' ? 400 : 0);
  };

  const reset = () => {
    const kosong = { user: '', dari: '', sampai: '', aksi: '' };
    clearTimeout(jeda.current);
    setIsian(kosong);
    muat(kosong);
  };

  const adaFilter = Object.values(isian).some(Boolean);

  // Klik judul kolom: naik, turun, lalu kembali ke urutan terbaru
  const sortir = (kolom) => {
    const arah = urut?.key !== kolom ? 'asc' : urut.arah === 'asc' ? 'desc' : null;
    clearTimeout(jeda.current);
    muat(isian, arah ? { key: kolom, arah } : null);
  };

  const keHalaman = (url) => url && router.get(url, {}, { preserveState: true });

  return (
    <LayoutTemplate>
      <Head title="Log Aktivitas" />
      <div className="p-4 sm:p-6 max-w-7xl mx-auto">
        <h1 className="text-2xl sm:text-3xl font-bold text-gray-900">Log Aktivitas User</h1>
        <p className="text-sm text-gray-500 mt-1 mb-6">Login, logout, tambah, ubah, hapus, ACC/tolak, serta unduh/cetak. Waktu dalam WIB.</p>

        <div className="bg-white border border-gray-200 rounded-lg p-4 mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto] lg:items-end">
          <label className={LABEL}>
            Nama user
            <input type="search" list="daftar-user" value={isian.user} onChange={(e) => ubahFilter('user', e.target.value)} placeholder="Ketik atau pilih nama" className={INPUT} />
            <datalist id="daftar-user">
              {daftarUser.map((nama) => <option key={nama} value={nama} />)}
            </datalist>
          </label>
          <label className={LABEL}>
            Dari tanggal
            <input type="date" value={isian.dari} max={isian.sampai || undefined} onChange={(e) => ubahFilter('dari', e.target.value)} className={INPUT} />
          </label>
          <label className={LABEL}>
            Sampai tanggal
            <input type="date" value={isian.sampai} min={isian.dari || undefined} onChange={(e) => ubahFilter('sampai', e.target.value)} className={INPUT} />
          </label>
          <label className={LABEL}>
            Aksi
            <select value={isian.aksi} onChange={(e) => ubahFilter('aksi', e.target.value)} className={INPUT}>
              <option value="">Semua aksi</option>
              {daftarAksi.map((aksi) => <option key={aksi} value={aksi}>{aksi}</option>)}
            </select>
          </label>
          <button type="button" onClick={reset} disabled={!adaFilter} className="h-10 px-3 text-sm border border-gray-300 rounded-lg bg-white text-gray-700 hover:bg-gray-50 disabled:opacity-40 flex items-center justify-center gap-1">
            <RotateCcw className="w-4 h-4" /> Reset
          </button>
        </div>

        <div className="bg-white border border-gray-200 rounded-lg overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 border-b border-gray-200">
              <tr>
                {[['waktu', 'Waktu'], ['user', 'User'], ['aksi', 'Aksi']].map(([kolom, judul]) => (
                  <ThSortir key={kolom} kolom={kolom} urut={urut} onSortir={sortir}>{judul}</ThSortir>
                ))}
                {['Aktivitas', 'Hasil', 'IP / Perangkat'].map((judul) => (
                  <th key={judul} className="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">{judul}</th>
                ))}
                <th className="px-4 py-3"><span className="sr-only">Detail</span></th>
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-200">
              {logs.data.length === 0 && (
                <tr><td colSpan="7" className="px-4 py-8 text-center text-gray-500">{adaFilter ? 'Tidak ada aktivitas yang cocok dengan filter' : 'Belum ada aktivitas'}</td></tr>
              )}
              {logs.data.map((log) => (
                <Baris key={log.id} log={log} terbuka={buka === log.id} onBuka={() => setBuka(buka === log.id ? null : log.id)} />
              ))}
            </tbody>
          </table>
        </div>

        <div className="flex items-center justify-between mt-4 text-sm text-gray-600">
          <span>{logs.total} aktivitas · halaman {logs.current_page} dari {logs.last_page}</span>
          <div className="flex gap-2">
            <button type="button" disabled={!logs.prev_page_url} onClick={() => keHalaman(logs.prev_page_url)} className="px-3 py-1.5 border border-gray-300 rounded-lg bg-white disabled:opacity-40 flex items-center gap-1">
              <ChevronLeft className="w-4 h-4" /> Sebelumnya
            </button>
            <button type="button" disabled={!logs.next_page_url} onClick={() => keHalaman(logs.next_page_url)} className="px-3 py-1.5 border border-gray-300 rounded-lg bg-white disabled:opacity-40 flex items-center gap-1">
              Berikutnya <ChevronRight className="w-4 h-4" />
            </button>
          </div>
        </div>
      </div>
    </LayoutTemplate>
  );
}

function Baris({ log, terbuka, onBuka }) {
  const Ikon = terbuka ? ChevronUp : ChevronDown;
  return (
    <>
      <tr className="hover:bg-gray-50 align-top">
        <td className="px-6 py-3 whitespace-nowrap text-gray-600">{waktu(log.created_at)}</td>
        <td className="px-6 py-3 font-medium text-gray-900">{log.user_name || '-'}</td>
        <td className="px-6 py-3">
          <span className={`px-2 py-0.5 inline-block whitespace-nowrap text-xs font-semibold rounded-full border ${WARNA[log.aksi] || 'bg-slate-50 text-slate-700 border-slate-200'}`}>{log.aksi}</span>
        </td>
        <td className="px-6 py-3 text-gray-900">
          {log.deskripsi}
          {!log.berhasil && log.detail?.pesan && <p className="text-xs text-red-600 mt-0.5">{log.detail.pesan}</p>}
        </td>
        <td className={`px-4 py-3 text-xs font-semibold ${log.berhasil ? 'text-green-700' : 'text-red-700'}`}>{log.berhasil ? 'Berhasil' : 'Gagal'}</td>
        <td className="px-6 py-3 text-xs text-gray-500 whitespace-nowrap">{log.ip || '-'}<br />{peramban(log.user_agent || '')}</td>
        <td className="px-6 py-3">
          <button type="button" onClick={onBuka} aria-expanded={terbuka} title="Detail" aria-label="Detail" className="p-1 text-gray-500 hover:text-blue-600">
            <Ikon className="w-4 h-4" />
          </button>
        </td>
      </tr>
      {terbuka && (
        <tr className="bg-gray-50">
          <td colSpan="7" className="px-4 py-3">
            <p className="text-xs text-gray-600 mb-2">{log.method} {log.path}</p>
            {log.detail?.isian && Object.keys(log.detail.isian).length > 0 ? (
              <pre className="text-xs bg-white border border-gray-200 rounded p-3 overflow-x-auto whitespace-pre-wrap break-all">{JSON.stringify(log.detail.isian, null, 2)}</pre>
            ) : (
              <p className="text-xs text-gray-500">Tidak ada isian.</p>
            )}
          </td>
        </tr>
      )}
    </>
  );
}

export default LogAktivitas;
