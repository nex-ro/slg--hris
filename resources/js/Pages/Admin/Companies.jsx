import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, Search, Trash2 } from 'lucide-react';
import { toast } from 'react-toastify';
import { confirmToast } from '../../utils/dialog';

const EMPTY = { initial: '', name: '', location: '' };
const inputClass = 'min-w-0 w-full px-3.5 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500';

export default function Companies({ companies = [] }) {
  const [form, setForm] = useState(EMPTY);
  const [search, setSearch] = useState('');
  const [saving, setSaving] = useState(false);

  const keyword = search.trim().toLowerCase();
  const visible = companies.filter((c) => `${c.initial} ${c.name} ${c.location || ''}`.toLowerCase().includes(keyword));
  const change = (field) => (e) => setForm((prev) => ({ ...prev, [field]: e.target.value }));

  const handleAdd = (e) => {
    e.preventDefault();
    router.post(route('companies.store'), form, {
      preserveScroll: true,
      onStart: () => setSaving(true),
      onFinish: () => setSaving(false),
      onSuccess: () => {
        setForm(EMPTY);
        toast.success('PT ditambahkan.');
      },
      onError: (errors) => toast.error(Object.values(errors)[0] || 'Gagal menambah PT.'),
    });
  };

  const handleDelete = async (company) => {
    if (!await confirmToast(`Hapus PT '${company.initial}'?`)) return;
    router.delete(route('companies.destroy', company.id), {
      preserveScroll: true,
      onSuccess: () => toast.success('PT dihapus.'),
      onError: () => toast.error('Gagal menghapus PT.'),
    });
  };

  return (
    <div className="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
      <div className="p-4 sm:p-5 space-y-3 border-b border-gray-100">
        <form onSubmit={handleAdd} className="grid grid-cols-1 md:grid-cols-[140px_1fr_1fr_auto] gap-2">
          <input required maxLength={20} value={form.initial} onChange={change('initial')} placeholder="Singkatan" aria-label="Singkatan" className={inputClass} />
          <input required value={form.name} onChange={change('name')} placeholder="Nama PT" aria-label="Nama PT" className={inputClass} />
          <input value={form.location} onChange={change('location')} placeholder="Lokasi" aria-label="Lokasi" className={inputClass} />
          <button type="submit" disabled={saving} className="inline-flex items-center justify-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl disabled:opacity-50">
            <Plus className="w-4 h-4" /> Tambah
          </button>
        </form>
        <div className="relative md:w-72">
          <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" />
          <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari PT" aria-label="Cari PT" className={`${inputClass} pl-9`} />
        </div>
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wide">
            <tr>
              <th className="w-16 px-5 py-3 text-left">No</th>
              <th className="px-5 py-3 text-left">Singkatan</th>
              <th className="px-5 py-3 text-left">Nama PT</th>
              <th className="px-5 py-3 text-left">Lokasi</th>
              <th className="w-24 px-5 py-3 text-center">Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-100">
            {visible.map((company, index) => (
              <tr key={company.id} className="hover:bg-gray-50/70">
                <td className="px-5 py-3 text-gray-400">{index + 1}</td>
                <td className="px-5 py-3 font-semibold text-gray-900">{company.initial}</td>
                <td className="px-5 py-3 text-gray-700">{company.name}</td>
                <td className="px-5 py-3 text-gray-700">{company.location || '-'}</td>
                <td className="px-5 py-3 text-center">
                  <button type="button" onClick={() => handleDelete(company)} title="Hapus" aria-label={`Hapus ${company.initial}`} className="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg">
                    <Trash2 className="w-4 h-4" />
                  </button>
                </td>
              </tr>
            ))}
            {visible.length === 0 && (
              <tr>
                <td colSpan={5} className="px-5 py-10 text-center text-gray-400">
                  {companies.length === 0 ? 'Belum ada PT.' : 'Tidak ada yang cocok.'}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
