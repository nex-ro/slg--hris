import React, { useState, useMemo } from 'react';
import { Head, router } from '@inertiajs/react';
import LayoutTemplate from '@/Layouts/LayoutTemplate';
import {
  Shield,
  Plus,
  Trash2,
  Save,
  X,
} from 'lucide-react';
import { toast, ToastContainer } from 'react-toastify';
import 'react-toastify/dist/ReactToastify.css';
import OrgOptions from './OrgOptions';
import Companies from './Companies';
import { confirmToast } from '../../utils/dialog';

const PERMISSION_LABELS = {
  'pegawai.manage': 'Kelola Data Pegawai',
  'absensi.view': 'Lihat Data Absensi',
  'absensi.manage': 'Kelola & Input Absensi',
  'cuti.approve.atasan': 'Approval Cuti (Atasan)',
  'cuti.approve.hrd': 'Approval Cuti (HRD)',
  'izin.approve.atasan': 'Approval Izin (Atasan)',
  'izin.approve.hrd': 'Approval Izin (HRD)',
  'sakit.manage': 'Kelola Data Sakit',
  'dinas-luar.approve.atasan': 'Approval Dinas Luar (Atasan)',
  'dinas-luar.approve.hrd': 'Approval Dinas Luar (HRD)',
  'inventaris.manage': 'Kelola Inventaris Aset',
  'katering.export': 'Export Laporan Katering',
  'zkaccess.manage': 'Kelola Mesin Fingerprint',
  'role.manage': 'Kelola Role & Permission',
};

const MODULE_ORDER = [
  { key: 'pegawai', label: 'Pegawai' },
  { key: 'absensi', label: 'Absensi' },
  { key: 'cuti', label: 'Cuti' },
  { key: 'izin', label: 'Izin' },
  { key: 'sakit', label: 'Sakit' },
  { key: 'dinas-luar', label: 'Dinas Luar' },
  { key: 'inventaris', label: 'Inventaris' },
  { key: 'katering', label: 'Katering' },
  { key: 'zkaccess', label: 'ZKAccess' },
  { key: 'role', label: 'Sistem' },
];

export default function Roles({ roles = [], permissions = [], orgOptions = [], companies = [] }) {
  const [activeTab, setActiveTab] = useState('role');
  const [selectedRoleId, setSelectedRoleId] = useState(roles[0]?.id || null);
  const [rolePermsMap, setRolePermsMap] = useState(() => {
    const map = {};
    roles.forEach((r) => {
      map[r.id] = r.permissions || [];
    });
    return map;
  });

  const [showCreateModal, setShowCreateModal] = useState(false);
  const [newRoleName, setNewRoleName] = useState('');
  const [newRolePerms, setNewRolePerms] = useState([]);
  const [savingRole, setSavingRole] = useState(false);

  const selectedRole = useMemo(
    () => roles.find((r) => r.id === selectedRoleId) || roles[0] || null,
    [roles, selectedRoleId]
  );

  const groupedPermissions = useMemo(() => {
    const groups = [];
    MODULE_ORDER.forEach((mod) => {
      const items = permissions.filter((p) => p.startsWith(mod.key + '.'));
      if (items.length > 0) {
        groups.push({ ...mod, items });
      }
    });
    const known = new Set(groups.flatMap((g) => g.items));
    const others = permissions.filter((p) => !known.has(p));
    if (others.length > 0) {
      groups.push({ key: 'other', label: 'Lainnya', items: others });
    }
    return groups;
  }, [permissions]);

  const togglePermissionForRole = (roleId, perm) => {
    setRolePermsMap((prev) => {
      const current = prev[roleId] || [];
      const next = current.includes(perm)
        ? current.filter((p) => p !== perm)
        : [...current, perm];
      return { ...prev, [roleId]: next };
    });
  };

  const handleSaveRolePermissions = () => {
    if (!selectedRole) return;
    setSavingRole(true);
    router.put(
      route('roles.update-permissions', selectedRole.id),
      { permissions: rolePermsMap[selectedRole.id] || [] },
      {
        preserveScroll: true,
        onSuccess: () => {
          setSavingRole(false);
          toast.success(`Permission role '${selectedRole.name}' berhasil disimpan.`);
        },
        onError: () => {
          setSavingRole(false);
          toast.error('Gagal menyimpan permission.');
        },
      }
    );
  };

  const handleCreateRole = (e) => {
    e.preventDefault();
    if (!newRoleName.trim()) {
      toast.warning('Nama role wajib diisi.');
      return;
    }
    router.post(
      route('roles.store'),
      { name: newRoleName.trim().toLowerCase(), permissions: newRolePerms },
      {
        onSuccess: () => {
          setShowCreateModal(false);
          setNewRoleName('');
          setNewRolePerms([]);
          toast.success('Role baru berhasil ditambahkan.');
        },
        onError: (errs) => {
          toast.error(Object.values(errs)[0] || 'Gagal membuat role.');
        },
      }
    );
  };

  const handleDeleteRole = async (role) => {
    if (!await confirmToast(`Hapus role '${role.name}'?`)) return;
    router.delete(route('roles.destroy', role.id), {
      onSuccess: () => {
        if (selectedRoleId === role.id) {
          setSelectedRoleId(roles.find((r) => r.id !== role.id)?.id || null);
        }
        toast.success(`Role '${role.name}' dihapus.`);
      },
      onError: (errs) => {
        toast.error(errs?.error || 'Role tidak dapat dihapus.');
      },
    });
  };

  return (
    <LayoutTemplate>
      <Head title="Manajemen Role & Permission" />
      <ToastContainer position="top-right" autoClose={3000} />

      <div className="p-4 sm:p-6 max-w-7xl mx-auto space-y-6">
        {/* Header */}
        <div className="bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
          <div className="flex items-center gap-3">
            <div className="p-3 bg-indigo-50 text-indigo-600 rounded-xl">
              <Shield className="w-6 h-6" />
            </div>
            <div>
              <h1 className="text-xl sm:text-2xl font-bold text-gray-900">Manajemen Role &amp; Hak Akses</h1>
              <p className="text-xs sm:text-sm text-gray-500 mt-0.5">
                Atur hak akses role serta daftar PT, divisi, dan jabatan. Penugasan ke pegawai dilakukan di halaman Daftar Pegawai
              </p>
            </div>
          </div>

          {activeTab === 'role' && (
            <button
              type="button"
              onClick={() => setShowCreateModal(true)}
              className="inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-semibold rounded-xl shadow-sm transition"
            >
              <Plus className="w-4 h-4" />
              <span>Tambah Role Baru</span>
            </button>
          )}
        </div>

        {/* Tabs */}
        <div role="tablist" className="flex gap-1 border-b border-gray-200 overflow-x-auto">
          {[
            { key: 'role', label: 'Role', count: roles.length },
            { key: 'pt', label: 'PT', count: companies.length },
            { key: 'divisi', label: 'Divisi', count: orgOptions.filter((o) => o.type === 'divisi').length },
            { key: 'jabatan', label: 'Jabatan', count: orgOptions.filter((o) => o.type === 'jabatan').length },
          ].map((tab) => (
            <button
              key={tab.key}
              type="button"
              role="tab"
              aria-selected={activeTab === tab.key}
              onClick={() => setActiveTab(tab.key)}
              className={`inline-flex items-center gap-2 px-4 py-2.5 -mb-px text-sm font-semibold border-b-2 whitespace-nowrap transition ${
                activeTab === tab.key
                  ? 'border-indigo-600 text-indigo-700'
                  : 'border-transparent text-gray-500 hover:text-gray-800'
              }`}
            >
              {tab.label}
              <span className="px-2 py-0.5 rounded-full bg-gray-100 text-xs text-gray-600">{tab.count}</span>
            </button>
          ))}
        </div>

        {activeTab === 'role' && (
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {/* Sidebar Daftar Role */}
            <div className="lg:col-span-4 bg-white rounded-2xl shadow-sm border border-gray-100 p-4 space-y-2 h-fit">
              <h2 className="text-xs font-bold text-gray-400 uppercase tracking-wider px-2 pb-1">
                Daftar Role
              </h2>
              {roles.map((role) => {
                const isSelected = selectedRole?.id === role.id;
                const isProtected = ['admin', 'hrd', 'pegawai'].includes(role.name);
                return (
                  <div
                    key={role.id}
                    onClick={() => setSelectedRoleId(role.id)}
                    className={`flex items-center justify-between p-3 rounded-xl cursor-pointer transition border ${
                      isSelected
                        ? 'bg-indigo-50 border-indigo-200 text-indigo-900'
                        : 'bg-white border-transparent hover:bg-gray-50 text-gray-700'
                    }`}
                  >
                    <div>
                      <div className="font-semibold text-sm capitalize">{role.name}</div>
                      <div className="text-xs text-gray-500">
                        {(rolePermsMap[role.id] || []).length} permission &bull; {role.users_count} user
                      </div>
                    </div>
                    {!isProtected && !role.locked && (
                      <button
                        type="button"
                        onClick={(e) => {
                          e.stopPropagation();
                          handleDeleteRole(role);
                        }}
                        className="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition"
                        title="Hapus Role"
                      >
                        <Trash2 className="w-4 h-4" />
                      </button>
                    )}
                  </div>
                );
              })}
            </div>

            {/* Matrix Permission */}
            <div className="lg:col-span-8 bg-white rounded-2xl shadow-sm border border-gray-100 p-5 sm:p-6 space-y-5">
              {selectedRole ? (
                <>
                  <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-gray-100 pb-4">
                    <div>
                      <h2 className="text-lg font-bold text-gray-900 capitalize">
                        Permission Role: {selectedRole.name}
                      </h2>
                      <p className="text-xs text-gray-500">
                        {selectedRole.locked
                          ? 'Role ini hanya bisa diubah oleh admin'
                          : 'Centang hak akses yang diperbolehkan untuk role ini'}
                      </p>
                    </div>
                    <button
                      type="button"
                      disabled={savingRole || selectedRole.locked}
                      onClick={handleSaveRolePermissions}
                      className="inline-flex items-center justify-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs sm:text-sm font-semibold rounded-xl shadow-sm disabled:opacity-50 transition"
                    >
                      <Save className="w-4 h-4" />
                      <span>{savingRole ? 'Menyimpan...' : 'Simpan Permission'}</span>
                    </button>
                  </div>

                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {groupedPermissions.map((group) => (
                      <div
                        key={group.key}
                        className="border border-gray-100 rounded-xl p-4 bg-gray-50/60 space-y-2.5"
                      >
                        <h3 className="text-xs font-bold text-gray-700 uppercase tracking-wider">
                          {group.label}
                        </h3>
                        <div className="space-y-2">
                          {group.items.map((perm) => {
                            const checked = (rolePermsMap[selectedRole.id] || []).includes(perm);
                            return (
                              <label
                                key={perm}
                                className="flex items-center gap-2.5 cursor-pointer text-sm text-gray-700 hover:text-gray-900"
                              >
                                <input
                                  type="checkbox"
                                  checked={checked}
                                  disabled={selectedRole.locked}
                                  onChange={() => togglePermissionForRole(selectedRole.id, perm)}
                                  className="w-4 h-4 text-indigo-600 rounded border-gray-300 focus:ring-indigo-500"
                                />
                                <span>{PERMISSION_LABELS[perm] || perm}</span>
                              </label>
                            );
                          })}
                        </div>
                      </div>
                    ))}
                  </div>
                </>
              ) : (
                <div className="text-center py-12 text-gray-400 text-sm">
                  Pilih role di sebelah kiri untuk mengatur permission.
                </div>
              )}
            </div>
          </div>
        )}

        {activeTab === 'pt' && <Companies companies={companies} />}
        {['divisi', 'jabatan'].includes(activeTab) && <OrgOptions key={activeTab} type={activeTab} options={orgOptions} />}
      </div>

      {/* Modal Tambah Role Baru */}
      {showCreateModal && (
        <div className="fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl shadow-xl max-w-md w-full overflow-hidden">
            <div className="p-5 border-b border-gray-100 flex items-center justify-between">
              <h3 className="text-lg font-bold text-gray-900">Tambah Role Baru</h3>
              <button
                type="button"
                onClick={() => setShowCreateModal(false)}
                className="text-gray-400 hover:text-gray-600"
              >
                <X className="w-5 h-5" />
              </button>
            </div>
            <form onSubmit={handleCreateRole} className="p-5 space-y-4">
              <div>
                <label className="block text-xs font-semibold text-gray-700 mb-1">
                  Nama Role (huruf kecil tanpa spasi, misal: finance, supervisor)
                </label>
                <input
                  type="text"
                  required
                  value={newRoleName}
                  onChange={(e) => setNewRoleName(e.target.value)}
                  placeholder="Contoh: finance"
                  className="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500"
                />
              </div>

              <div>
                <label className="block text-xs font-semibold text-gray-700 mb-2">
                  Pilih Permission Awal (Opsional)
                </label>
                <div className="max-h-48 overflow-y-auto border border-gray-200 rounded-xl p-3 space-y-2">
                  {permissions.map((perm) => (
                    <label key={perm} className="flex items-center gap-2 text-xs text-gray-700 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={newRolePerms.includes(perm)}
                        onChange={() =>
                          setNewRolePerms((prev) =>
                            prev.includes(perm) ? prev.filter((p) => p !== perm) : [...prev, perm]
                          )
                        }
                        className="w-4 h-4 text-indigo-600 rounded border-gray-300"
                      />
                      <span>{PERMISSION_LABELS[perm] || perm}</span>
                    </label>
                  ))}
                </div>
              </div>

              <div className="flex justify-end gap-2 pt-2">
                <button
                  type="button"
                  onClick={() => setShowCreateModal(false)}
                  className="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-xl"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  className="px-4 py-2 text-xs font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl"
                >
                  Simpan Role
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </LayoutTemplate>
  );
}
