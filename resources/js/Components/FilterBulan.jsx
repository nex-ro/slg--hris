import { ChevronLeft, ChevronRight } from 'lucide-react';
import { namaPeriode } from '@/utils/periode';

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const tombolTahun = 'p-1 text-gray-600 hover:text-blue-600 bg-white hover:bg-blue-50 rounded-lg border border-blue-200 transition shadow-sm';
const tombolAksi = 'text-[11px] sm:text-xs font-semibold border px-2.5 py-1 sm:px-3 sm:py-1.5 rounded-lg transition shadow-sm';
const aksiBiasa = 'text-blue-600 hover:text-blue-700 bg-white hover:bg-blue-50 border-blue-200';

/** Pemilih periode per bulan. periode = { tahun, bulan (0-11, null = semua data) } */
export default function FilterBulan({ periode, onChange }) {
  const { tahun, bulan } = periode;
  const semua = bulan === null;
  const hariIni = () => {
    const sekarang = new Date();
    onChange({ tahun: sekarang.getFullYear(), bulan: sekarang.getMonth() });
  };
  const gantiTahun = (selisih) => onChange({ tahun: tahun + selisih, bulan: semua ? new Date().getMonth() : bulan });

  return (
    <div className="mb-6 bg-gradient-to-r from-blue-50/70 via-indigo-50/50 to-slate-50 border border-blue-100 rounded-xl sm:rounded-2xl p-2 sm:p-5 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-1.5 mb-2 sm:mb-3">
        <div className="flex items-center gap-1.5 sm:gap-2">
          <button type="button" onClick={() => gantiTahun(-1)} className={tombolTahun} title="Tahun Sebelumnya" aria-label="Tahun Sebelumnya">
            <ChevronLeft size={18} />
          </button>
          <span className="text-base sm:text-2xl font-bold tracking-tight text-gray-900 font-mono">{tahun}</span>
          <button type="button" onClick={() => gantiTahun(1)} className={tombolTahun} title="Tahun Berikutnya" aria-label="Tahun Berikutnya">
            <ChevronRight size={18} />
          </button>
        </div>

        <div className="flex items-center gap-1.5">
          <span className="text-[11px] sm:text-xs text-gray-500 font-medium hidden sm:inline">{namaPeriode(periode)}</span>
          <button
            type="button"
            onClick={() => onChange({ tahun, bulan: null })}
            aria-pressed={semua}
            className={`${tombolAksi} ${semua ? 'bg-blue-600 border-blue-600 text-white' : aksiBiasa}`}
          >
            Semua
          </button>
          <button type="button" onClick={hariIni} className={`${tombolAksi} ${aksiBiasa}`}>Hari Ini</button>
        </div>
      </div>

      <div className="bg-white/90 p-1.5 rounded-xl grid grid-cols-6 sm:flex sm:items-center gap-1 sm:gap-1.5 border border-blue-100/80 shadow-inner">
        {BULAN.map((label, index) => (
          <button
            key={label}
            type="button"
            onClick={() => onChange({ tahun, bulan: index })}
            aria-pressed={bulan === index}
            className={`w-full py-2 text-xs sm:text-sm font-semibold rounded-lg transition-all duration-150 text-center ${
              bulan === index
                ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/25 font-bold'
                : 'text-gray-600 hover:text-blue-600 hover:bg-blue-50/60'
            }`}
          >
            {label}
          </button>
        ))}
      </div>
    </div>
  );
}
