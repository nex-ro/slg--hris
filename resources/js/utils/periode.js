const dua = (n) => String(n).padStart(2, '0');

export const periodeSekarang = () => {
  const sekarang = new Date();
  return { tahun: sekarang.getFullYear(), bulan: sekarang.getMonth() };
};

export const namaPeriode = ({ tahun, bulan }) =>
  bulan === null ? 'Semua data' : new Date(tahun, bulan, 1).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });

/** Rentang tanggal (YYYY-MM-DD) bersinggungan dengan bulan terpilih. */
export const dalamPeriode = (mulai, selesai, { tahun, bulan }) => {
  if (bulan === null) return true;
  const awal = `${tahun}-${dua(bulan + 1)}-01`;
  const akhir = `${tahun}-${dua(bulan + 1)}-${dua(new Date(tahun, bulan + 1, 0).getDate())}`;
  return String(mulai).slice(0, 10) <= akhir && String(selesai || mulai).slice(0, 10) >= awal;
};
