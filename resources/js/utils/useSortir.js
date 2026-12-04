import { useState } from 'react';

/**
 * Sortir baris tabel. Klik judul kolom: naik, turun, lalu kembali ke urutan asli.
 * kolom = { nama: (baris) => nilai }
 */
export default function useSortir(baris, kolom) {
  const [urut, setUrut] = useState(null);

  const ganti = (key) => setUrut((lama) => {
    if (lama?.key !== key) return { key, arah: 'asc' };
    return lama.arah === 'asc' ? { key, arah: 'desc' } : null;
  });

  if (!urut) return { baris, urut, ganti };

  const nilai = kolom[urut.key];
  const faktor = urut.arah === 'asc' ? 1 : -1;
  const hasil = [...baris].sort((a, b) => {
    const x = nilai(a) ?? '';
    const y = nilai(b) ?? '';
    return faktor * (typeof x === 'number' ? x - y : String(x).localeCompare(String(y), 'id', { numeric: true, sensitivity: 'base' }));
  });

  return { baris: hasil, urut, ganti };
}
