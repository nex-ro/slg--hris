import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Plus, Search, Trash2 } from 'lucide-react';
import { toast } from 'react-toastify';
import { confirmToast } from '../../utils/dialog';

const CONFIG = {
  divisi: { title: 'Divisi', extraHeader: 'Head', extraKey: 'heads', extraEmpty: 'Belum ada head' },
  jabatan: { title: 'Jabatan', extraHeader: 'Dipakai di Divisi', extraKey: 'divisions', extraEmpty: '-' },
};

export default function OrgOptions({ type, options = [] }) {
  const { title, extraHeader, extraKey, extraEmpty } = CONFIG[type];
  const [name, setName] = useState('');
  const [search, setSearch] = useState('');
  const [saving, setSaving] = useState(false);

  const items = options.filter((o) => o.type === type);
  const visible = items.filter((o) => o.name.toLowerCase().includes(search.trim().toLowerCase()));

  const handleAdd = (e) => {
    e.preventDefault();
    router.post(route('org-options.store'), { type, name }, {
      preserveScroll: true,
      onStart: () => setSaving(true),
      onFinish: () => setSaving(false),
      onSuccess: () => {
        setName('');
        toast.success(`${title} ditambahkan.`);
      },
      onError: (errors) => toast.error(Object.values(errors)[0] || `Gagal menambah ${title}.`),
    });
  };

  const handleDelete = async (option) => {
    if (!await confirmToast(`Hapus ${title.toLowerCase()} '${option.name}'?`)) return;
    router.delete(route('org-options.destroy', option.id), {
      preserveScroll: true,
      onSuccess: () => toast.success(`${title} dihapus.`),
      onError: (errors) => toast.error(errors.error || `Gagal menghapus ${title}.`),
    });
  };

  return (
    <div className="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
      <div className="flex flex-col lg:flex-row lg:items-center justify-between gap-3 p-4 sm:p-5 border-b border-gray-100">
        <div className="relative lg:w-72">
          <Search className="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-gray-400" />
          <input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder={`Cari ${title.toLowerCase()}`}
            aria-label={`Cari ${title.toLowerCase()}`}
            className="w-full pl-9 pr-3 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500"
          />
        </div>
        <form onSubmit={handleAdd} className="flex gap-2">
          <input
            type="text"
            required
            value={name}
            onChange={(e) => setName(e.target.value)}
            placeholder={`Nama ${title.toLowerCase()} baru`}
            aria-label={`Nama ${title.toLowerCase()} baru`}
            className="min-w-0 flex-1 lg:w-64 px-3.5 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500"
          />
          <button
            type="submit"
            disabled={saving}
            className="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl disabled:opacity-50 whitespace-nowrap"
          >
            <Plus className="w-4 h-4" /> Tambah
          </button>
        </form>
      </div>

      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 text-xs font-semibold text-gray-500 uppercase tracking-wide">
            <tr>
              <th className="w-16 px-5 py-3 text-left">No</th>
              <th className="px-5 py-3 text-left">Nama {title}</th>
              <th className="px-5 py-3 text-left">{extraHeader}</th>
              <th className="px-5 py-3 text-center">Jumlah Pegawai</th>
              <th className="w-24 px-5 py-3 text-center">Aksi</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-gray-100">
            {visible.map((option, index) => (
              <tr key={option.id} className="hover:bg-gray-50/70">
                <td className="px-5 py-3 text-gray-400">{index + 1}</td>
                <td className="px-5 py-3 font-semibold text-gray-900">{option.name}</td>
                <td className="px-5 py-3">
                  {option[extraKey]?.length ? (
                    <div className="flex flex-wrap gap-1.5">
                      {option[extraKey].map((value, i) => (
                        <span key={`${value}-${i}`} className="px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 text-xs font-medium">
                          {value}
                        </span>
                      ))}
                    </div>
                  ) : (
                    <span className="text-gray-400">{extraEmpty}</span>
                  )}
                </td>
                <td className="px-5 py-3 text-center text-gray-700">{option.users_count}</td>
                <td className="px-5 py-3 text-center">
                  <button
                    type="button"
                    onClick={() => handleDelete(option)}
                    disabled={option.users_count > 0}
                    title={option.users_count > 0 ? 'Masih dipakai pegawai' : 'Hapus'}
                    aria-label={`Hapus ${option.name}`}
                    className="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg disabled:opacity-30 disabled:pointer-events-auto disabled:cursor-not-allowed"
                  >
                    <Trash2 className="w-4 h-4" />
                  </button>
                </td>
              </tr>
            ))}
            {visible.length === 0 && (
              <tr>
                <td colSpan={5} className="px-5 py-10 text-center text-gray-400">
                  {items.length === 0 ? `Belum ada ${title.toLowerCase()}.` : 'Tidak ada yang cocok.'}
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
