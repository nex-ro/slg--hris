import { useEffect, useState } from 'react';
import { toast } from 'react-toastify';

const KOSONG = { atasan: [], hrd: [], pimpinan: [], rekan: [], loaded: false };

/**
 * Pilihan penyetuju & penerima tugas untuk form cuti, sesuai divisi pemohon.
 * uid diisi hanya saat HRD menginput cuti karyawan lain.
 */
export function useCutiApprovers(open, uid, setFormData) {
  const [options, setOptions] = useState(KOSONG);

  useEffect(() => {
    if (!open) return undefined;

    let batal = false;
    setOptions(KOSONG);

    fetch(uid ? `/cuti/approvers?uid=${uid}` : '/cuti/approvers', { headers: { Accept: 'application/json' } })
      .then((res) => {
        if (!res.ok) throw new Error(res.status);
        return res.json();
      })
      .then((data) => {
        if (batal) return;
        setOptions({ ...data, loaded: true });
        // Isi pilihan bawaan tanpa menimpa yang sudah dipilih
        setFormData((prev) => {
          const next = { ...prev };
          Object.entries(data.default).forEach(([field, id]) => {
            if (!next[field] && id) next[field] = id;
          });
          return next;
        });
      })
      .catch(() => {
        if (!batal) toast.error('Gagal memuat data penyetuju.');
      });

    return () => { batal = true; };
  }, [open, uid]);

  return options;
}

export const labelPilihan = (o) => `${o.name} - ${o.jabatan}`;
