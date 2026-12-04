  import { useState, useEffect, useMemo } from 'react';
  import { Head, router, Link, usePage } from '@inertiajs/react';
  import LayoutTemplate from "@/Layouts/LayoutTemplate";

  import { ToastContainer } from 'react-toastify';
  import {
    Pencil,
    Trash2,
    Plus,
    X,
    Upload,
    Search,
    Filter,
    ChevronLeft,
    ChevronRight,
    RefreshCw,
    ArrowUp,
    ArrowDown,
    ArrowUpDown,
    Users,
    UserX,
    Eye,
    EyeOff,
    Send,
    CalendarCheck,
  } from 'lucide-react';
  import { flexRender, getCoreRowModel, useReactTable } from '@tanstack/react-table';
  import { toast } from 'react-toastify';
import { confirmToast } from '../../utils/dialog';
  import 'react-toastify/dist/ReactToastify.css';

  const activeColumns = [
    { accessorKey: 'id', header: 'ID' },
    { accessorKey: 'name', header: 'Nama' },
    { accessorKey: 'role', header: 'Role' },
    { accessorKey: 'active', header: 'Status' },
    { accessorKey: 'tmk', header: 'TMK' },
    { accessorKey: 'divisi', header: 'Divisi' },
    { accessorKey: 'jabatan', header: 'Jabatan' },
    { accessorKey: 'tower', header: 'Tower' },
    { id: 'actions', header: 'Aksi', enableSorting: false },
  ];

  const resignColumns = [
    { accessorKey: 'id', header: 'ID' },
    { accessorKey: 'name', header: 'Nama' },
    { accessorKey: 'role', header: 'Role' },
    { accessorKey: 'active', header: 'Status' },
    { accessorKey: 'tanggal_keluar', header: 'Tanggal Keluar' },
    { accessorKey: 'divisi', header: 'Divisi' },
    { accessorKey: 'jabatan', header: 'Jabatan' },
    { accessorKey: 'tower', header: 'Tower' },
    { id: 'actions', header: 'Aksi', enableSorting: false },
  ];

  const inputClass = 'w-full px-3 py-2 text-sm bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500';
  const labelClass = 'block text-sm font-medium text-gray-700 mb-1.5';
  const hintClass = 'text-xs text-gray-500 mt-1.5';
  // Tingkat jabatan per baris; satu baris hanya boleh salah satu
  const levelFlags = [['is_head', 'Head'], ['is_manager', 'Manager'], ['is_spv', 'SPV']];
  const levelLabel = (p) => {
    const found = levelFlags.find(([key]) => p[key]);
    return found && found[1].toLowerCase() !== (p.jabatan || '').toLowerCase() ? ` (${found[1]})` : '';
  };
  const assignmentGrid = 'sm:grid-cols-[1fr_1fr_44px_64px_44px_56px] sm:gap-2';

  function FormSection({ title, children }) {
    return (
      <section>
        <h3 className="text-sm font-bold text-gray-900 pb-2 mb-4 border-b border-gray-100">{title}</h3>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">{children}</div>
      </section>
    );
  }

  function Pegawai({ flash }) {
    const { csrf_token: sharedCsrfToken } = usePage().props;
    const [isModalOpen, setIsModalOpen] = useState(false);
    const [isEditing, setIsEditing] = useState(false);
    const [formTab, setFormTab] = useState('akun');
    const [currentUser, setCurrentUser] = useState(null);
    const [isFilterOpen, setIsFilterOpen] = useState(false);
    const [isSubmittingForm, setIsSubmittingForm] = useState(false);
    const [showEmployeePassword, setShowEmployeePassword] = useState(false);
    const [showEmployeePasswordConfirmation, setShowEmployeePasswordConfirmation] = useState(false);

    const [users, setUsers] = useState({ data: [], links: [], total: 0, from: 0, to: 0, last_page: 1 });
    const [divisiList, setDivisiList] = useState([]);
    const [jabatanList, setJabatanList] = useState([]);
    const [loading, setLoading] = useState(false);
    const [activeTab, setActiveTab] = useState('active'); 
  const [searchTerm, setSearchTerm] = useState('');
  const [selectedDivisi, setSelectedDivisi] = useState('');
  const [selectedJabatan, setSelectedJabatan] = useState('');
  const [selectedTower, setSelectedTower] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sorting, setSorting] = useState([]);
    
useEffect(() => {
  fetchData(1);
  
  const interval = setInterval(() => {
    fetchData(currentPage);
  }, 150000);
  
  return () => clearInterval(interval);
}, [activeTab, sorting]);

useEffect(() => {
  if (flash?.error) toast.error(flash.error);
}, [flash?.error]);

    const [formData, setFormData] = useState({
    id: '',  // ✅ TAMBAHKAN INI
    name: '',
    username: '',
    email: '',
    password: '',
    password_confirmation: '',
    role: 'pegawai',
    positions: [],
    primary_is_head: false,
    primary_is_manager: false,
    primary_is_spv: false,
    active: true,
    tmk: '',
    tanggal_keluar: '',
    divisi: '',
    jabatan: '',
    tower: '',
    keterangan: '',
    default_tidak_makan: false,
    perlu_absensi: true,
    terima_email: true,
    ttd: null
  });
    const [roleOptions, setRoleOptions] = useState([]);

    const [divisiOptions, setDivisiOptions] = useState([]);
    const [jabatanOptions, setJabatanOptions] = useState([]);

    // Eksekutif tidak perlu mengisi data kerja
    const isExecutive = (formData.role || '').toLowerCase() === 'eksekutif';
    const formTabs = [
      { key: 'akun', label: 'Akun' },
      { key: 'jabatan', label: 'Role & Jabatan' },
      ...(isExecutive ? [] : [{ key: 'kerja', label: 'Data Kerja' }]),
      { key: 'lainnya', label: 'Lainnya' },
    ];

    // Tab tempat field yang ditolak server berada
    const tabForField = (field = '') => {
      if (/^(role|positions|jabatan|divisi|primary_is_)/.test(field)) return 'jabatan';
      if (/^(tmk|tanggal_keluar|tower)/.test(field)) return isExecutive ? 'akun' : 'kerja';
      if (/^(ttd|keterangan|default_tidak_makan|perlu_absensi|terima_email)/.test(field)) return 'lainnya';
      return 'akun';
    };

    // Nilai lama yang belum ada di daftar tetap tampil agar tidak hilang saat diedit
    const withCurrent = (options, current) =>
      current && !options.includes(current) ? [current, ...options] : options;

    // Baris pertama = jabatan utama, sisanya jabatan tambahan
    const assignmentRows = [
      {
        jabatan: formData.jabatan,
        divisi: formData.divisi,
        is_head: formData.primary_is_head,
        is_manager: formData.primary_is_manager,
        is_spv: formData.primary_is_spv,
      },
      ...formData.positions,
    ];

    const updateAssignment = (index, field, value) => {
      if (index > 0) {
        updatePosition(index - 1, field, value);
        return;
      }
      const key = field.startsWith('is_') ? `primary_${field}` : field;
      setFormData((prev) => ({ ...prev, [key]: value }));
    };

    // Mencentang satu tingkat melepas tingkat lain pada baris yang sama
    const toggleLevel = (index, field, checked) => {
      levelFlags.forEach(([key]) => {
        if (key === field) updateAssignment(index, key, checked);
        else if (checked) updateAssignment(index, key, false);
      });
    };

    const addPosition = () => {
      setFormData((prev) => ({
        ...prev,
        positions: [...prev.positions, { jabatan: '', divisi: '', is_head: false, is_manager: false, is_spv: false }],
      }));
    };

    const updatePosition = (index, field, value) => {
      setFormData((prev) => ({
        ...prev,
        positions: prev.positions.map((p, i) => (i === index ? { ...p, [field]: value } : p)),
      }));
    };

    const removePosition = (index) => {
      setFormData((prev) => ({ ...prev, positions: prev.positions.filter((_, i) => i !== index) }));
    };

    const [ttdPreview, setTtdPreview] = useState(null);
  // Debounced effect untuk semua filter changes
  useEffect(() => {
    const timer = setTimeout(() => {
      fetchData(1); // Selalu fetch dari page 1 ketika filter berubah
    }, 500); // 500ms debounce
    
    return () => clearTimeout(timer);
  }, [searchTerm, selectedDivisi, selectedJabatan, selectedTower]);


  const [invitingId, setInvitingId] = useState(null);

  const getXsrfTokenFromCookie = () => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
  };

  const fetchFreshCsrfToken = async () => {
    try {
      const response = await fetch(window.location.href, {
        method: 'GET',
        credentials: 'same-origin',
      });
      if (response.ok) {
        const html = await response.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const newToken = doc.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (newToken) {
          const metaTag = document.querySelector('meta[name="csrf-token"]');
          if (metaTag) {
            metaTag.setAttribute('content', newToken);
          }
          return newToken;
        }
      }
    } catch (error) {
      console.error('Error refreshing CSRF token:', error);
    }
    return null;
  };

  const handleSendInvite = async (user) => {
    if (!user.email) {
      toast.warning('Pegawai ini tidak memiliki alamat email!');
      return;
    }

    if (!await confirmToast(`Kirim link undangan aktivasi akun & buat password ke email ${user.email} (${user.name})?`)) {
      return;
    }

    setInvitingId(user.id);
    try {
      const buildHeaders = (csrfOverride = null) => {
        const headers = {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        };
        const xsrfCookie = getXsrfTokenFromCookie();
        const csrfToken = csrfOverride || sharedCsrfToken || document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (csrfOverride && csrfOverride !== '') {
          headers['X-CSRF-TOKEN'] = csrfOverride;
        } else if (xsrfCookie) {
          headers['X-XSRF-TOKEN'] = xsrfCookie;
        } else if (csrfToken) {
          headers['X-CSRF-TOKEN'] = csrfToken;
        }
        return headers;
      };

      let response = await fetch(`/pegawai/${user.id}/invite`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: buildHeaders(),
      });

      if (response.status === 419) {
        const freshToken = await fetchFreshCsrfToken();
        response = await fetch(`/pegawai/${user.id}/invite`, {
          method: 'POST',
          credentials: 'same-origin',
          headers: buildHeaders(freshToken),
        });
      }

      const result = await response.json().catch(() => ({}));
      if (response.ok && result.success) {
        toast.success(result.message || 'Link undangan berhasil dikirim!');
      } else {
        toast.error(result.message || 'Gagal mengirim email undangan');
      }
    } catch (err) {
      console.error(err);
      toast.error('Terjadi kesalahan saat mengirim undangan.');
    } finally {
      setInvitingId(null);
    }
  };

  const resetFilters = () => {
    setSearchTerm('');
    setSelectedDivisi('');
    setSelectedJabatan('');
    setSelectedTower('');
    // Data akan otomatis di-fetch karena useEffect akan trigger
  };



  const fetchData = async (page = 1) => {
  setLoading(true);
  try {
    const params = new URLSearchParams();
    if (searchTerm) params.append('search', searchTerm);
    if (selectedDivisi) params.append('divisi', selectedDivisi);
    if (selectedJabatan) params.append('jabatan', selectedJabatan);
    if (selectedTower) params.append('tower', selectedTower);
    const defaultSortField = activeTab === 'resign' ? 'tanggal_keluar' : 'id';
    const defaultSortDir = activeTab === 'resign' ? 'desc' : 'asc';
    params.append('sortBy', sorting[0]?.id || defaultSortField);
    params.append('sortDirection', sorting[0] ? (sorting[0].desc ? 'desc' : 'asc') : defaultSortDir);
    params.append('page', page);
    params.append('status', activeTab); // ✅ TAMBAHKAN INI

    const response = await fetch(`/api/pegawai?${params.toString()}`, {
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      }
    });
    
    if (!response.ok) throw new Error('Failed to fetch data');
    
    const data = await response.json();
    setUsers(data.users);
    setRoleOptions(data.roleOptions || []);
    setDivisiOptions(data.divisiOptions || []);
    setJabatanOptions(data.jabatanOptions || []);
    setDivisiList(data.divisiList || []);
    setJabatanList(data.jabatanList || []);
    setCurrentPage(page);
  } catch (error) {
    console.error('Error fetching data:', error);
    toast.error('Gagal memuat data pegawai. Silakan coba lagi.');
  } finally {
    setLoading(false);
  }
};


    const resetForm = () => {
      setFormData({
        id: '',  
        name: '',
        username: '',
        email: '',
        password: '',
        password_confirmation: '',
        role: 'pegawai',
        positions: [],
        primary_is_head: false,
        primary_is_manager: false,
        primary_is_spv: false,
        active: true,
        tmk: '',
        tanggal_keluar: '',
        divisi: '',
        jabatan: '',
        tower: '',
        keterangan: '',
        default_tidak_makan: false,
        perlu_absensi: true,
        terima_email: true,
        ttd: null
      });
      setTtdPreview(null);
      setIsEditing(false);
      setCurrentUser(null);
      setShowEmployeePassword(false);
      setShowEmployeePasswordConfirmation(false);
    };

    const openAddModal = () => {
      resetForm();
      setFormTab('akun');
      setIsModalOpen(true);
    };

    const openEditModal = (user) => {
      setFormData({
        id: user.id,
        name: user.name,
        username: user.username || '',
        email: user.email,
        password: '',
        password_confirmation: '',
        role: user.role,
        // Data lama: status head bisa berasal dari role, termasuk role tambahan yang akan dilepas
        primary_is_head: Boolean(user.primary_is_head ?? (
          ['head', 'atasan'].includes((user.role || '').toLowerCase())
          || ((user.extra_roles || []).some((r) => ['head', 'atasan'].includes(r)) && !(user.positions || []).some((p) => p.is_head))
        )),
        primary_is_manager: Boolean(user.primary_is_manager),
        primary_is_spv: Boolean(user.primary_is_spv),
        positions: (user.positions || []).map(({ jabatan, divisi, is_head, is_manager, is_spv }) => ({
          jabatan, divisi, is_head: Boolean(is_head), is_manager: Boolean(is_manager), is_spv: Boolean(is_spv),
        })),
        active: user.active,
        tmk: user.tmk || '',
          tanggal_keluar: user.tanggal_keluar || '', 
        divisi: user.divisi || '',
        jabatan: user.jabatan || '',
        tower: user.tower || '',
        keterangan: user.keterangan || '',
        default_tidak_makan: Boolean(user.default_tidak_makan),
        perlu_absensi: Boolean(user.perlu_absensi ?? true),
        terima_email: Boolean(user.terima_email ?? true),
        ttd: null
      });
      setTtdPreview(user.ttd ? `/storage/ttd/${user.ttd}` : null);
      setCurrentUser(user);
      setIsEditing(true);
      setShowEmployeePassword(false);
      setShowEmployeePasswordConfirmation(false);
      setFormTab('akun');
      setIsModalOpen(true);
    };

    const closeModal = () => {
      setIsModalOpen(false);
      resetForm();
    };

    const handleSubmit = (e) => {
      e.preventDefault();

      if (isSubmittingForm) return;

      // Field wajib bisa berada di tab yang tersembunyi: buka tabnya dulu, baru tampilkan pesannya
      const invalid = e.currentTarget.querySelector('input:invalid, select:invalid, textarea:invalid');
      if (invalid) {
        setFormTab(invalid.closest('[data-tab]')?.dataset.tab || 'akun');
        setTimeout(() => invalid.reportValidity(), 50);
        return;
      }
      if (formData.password && formData.password !== formData.password_confirmation) {
        toast.error('Konfirmasi password tidak cocok.');
        return;
      }
      if (!formData.password && formData.password_confirmation) {
        toast.error('Masukkan password terlebih dahulu.');
        return;
      }

      const submitData = new FormData();
      Object.entries(formData).forEach(([key, value]) => {
        if (key === 'ttd' && value) {
          submitData.append('ttd', value);
        } else if (['active', 'default_tidak_makan', 'perlu_absensi', 'terima_email'].includes(key)) {
          submitData.append(key, value ? '1' : '0');
        } else if (key === 'tanggal_keluar' || key === 'username') {
          submitData.append(key, value || '');
        } else if (key.startsWith('primary_is_')) {
          submitData.append(key, value ? '1' : '0');
        } else if (key === 'positions') {
          // Selalu dikirim (termasuk daftar kosong) supaya bisa dihapus
          submitData.append(key, JSON.stringify(value));
        } else if (key === 'password_confirmation' && !formData.password) {
          return;
        } else if (value !== null && value !== '') {
          submitData.append(key, value);
        }
      });

      if (isEditing) {
        submitData.append('_method', 'PUT');
      }

      router.post(isEditing ? `/pegawai/${currentUser.id}` : '/pegawai', submitData, {
        onStart: () => setIsSubmittingForm(true),
        onFinish: () => setIsSubmittingForm(false),
        onSuccess: () => {
          closeModal();
          fetchData(isEditing ? currentPage : 1);
        },
        onError: (errors) => {
          setFormTab(tabForField(Object.keys(errors)[0]));
          const errorMessage = (Array.isArray(errors.id) ? errors.id[0] : errors.id)
            || Object.values(errors).flat().find(Boolean);
          toast.error(errorMessage || 'Gagal menyimpan data pegawai.', {
            containerId: 'hrd-pegawai-form'
          });
        },
        onException: () => toast.error('Gagal menyimpan data pegawai. Silakan coba lagi.', {
          containerId: 'hrd-pegawai-form'
        }),
        forceFormData: true
      });
    };

    const handleDelete = async (id) => {
    if (await confirmToast('Apakah Anda yakin ingin menghapus pegawai ini?')) {
      router.delete(`/pegawai/${id}`, {
        onSuccess: () => {
          fetchData(currentPage); 
        },
        onError: () => toast.error('Gagal menghapus data pegawai.')
      });
    }
  };

    const handleChange = (e) => {
      const { name, value, type, checked } = e.target;
      setFormData(prev => ({
        ...prev,
        [name]: type === 'checkbox' ? checked : value
      }));
    };

    const handleFileChange = (e) => {
      const file = e.target.files[0];
      if (file) {
        if (file.size > 2048000) {
          toast.error('Ukuran file maksimal 2MB.');
          e.target.value = '';
          return;
        }
        if (!file.type.startsWith('image/')) {
          toast.error('File harus berupa gambar.');
          e.target.value = '';
          return;
        }
        setFormData(prev => ({ ...prev, ttd: file }));
        setTtdPreview(URL.createObjectURL(file));
      }
    };

    const handlePageChange = (page) => {
    fetchData(page);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };
    const removeTtd = () => {
      setFormData(prev => ({ ...prev, ttd: null }));
      setTtdPreview(null);
    };

    const userData = users.data || [];
    const activeFilters = [searchTerm, selectedDivisi, selectedJabatan, selectedTower].filter(Boolean).length;
    const currentColumns = useMemo(() => {
      return activeTab === 'resign' ? resignColumns : activeColumns;
    }, [activeTab]);

    const table = useReactTable({
      data: userData,
      columns: currentColumns,
      getCoreRowModel: getCoreRowModel(),
      manualSorting: true,
      state: { sorting },
      onSortingChange: setSorting,
    });

    return (
      <LayoutTemplate>
          <ToastContainer
            containerId="hrd-pegawai-form"
            position="top-right"
            autoClose={5000}
            style={{ zIndex: 10000 }}
          />
          <Head title="Pegawai" />
        <div className="">
        <div className="mb-6 flex justify-between items-center">
    <div className="flex items-center gap-4">
      <h1 className="text-2xl font-bold text-gray-800">Data Pegawai</h1>
      {/* ✅ TAMBAHKAN INI */}
      <button
        onClick={() => fetchData(currentPage)}
        disabled={loading}
        className="flex items-center gap-2 px-3 py-2 text-sm text-gray-600 hover:text-gray-800 hover:bg-gray-100 rounded-lg transition"
        title="Refresh data"
      >
        <RefreshCw size={18} className={loading ? 'animate-spin' : ''} />
        Refresh
      </button>
    </div>
    <button
      onClick={openAddModal}
      className="flex items-center gap-2 bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700 transition"
    >
      <Plus size={20} />
      Tambah Pegawai
    </button>
  </div>

          {flash?.success && (
            <div className="mb-4 p-4 bg-green-100 text-green-700 rounded-lg">
              {flash.success}
            </div>
          )}

          {/* Tab Navigation - Updated Design */}
          <div className="bg-white rounded-lg shadow overflow-hidden">
            <div className="flex border-b">
              <button
                onClick={() => {
                  setActiveTab('active');
                  setSorting([]);
                  setCurrentPage(1);
                }}
                className={`flex-1 flex items-center justify-center gap-3 px-6 py-4 font-medium transition relative ${
                  activeTab === 'active'
                    ? 'text-blue-600 bg-blue-50'
                    : 'text-gray-600 hover:bg-gray-50'
                }`}
              >
                <Users size={20} />
                <span>Pegawai Aktif</span>
                {activeTab === 'active' && (
                  <div className="absolute bottom-0 left-0 right-0 h-1 bg-blue-600"></div>
                )}
              </button>
              
              <button
                onClick={() => {
                  setActiveTab('resign');
                  setSorting([]);
                  setCurrentPage(1);
                }}
                className={`flex-1 flex items-center justify-center gap-3 px-6 py-4 font-medium transition relative ${
                  activeTab === 'resign'
                    ? 'text-red-600 bg-red-50'
                    : 'text-gray-600 hover:bg-gray-50'
                }`}
              >
                <UserX size={20} />
                <span>Pegawai Resign</span>
                {activeTab === 'resign' && (
                  <div className="absolute bottom-0 left-0 right-0 h-1 bg-red-600"></div>
                )}
              </button>
            </div>
          </div>

          {/* Search & Filter Section */}
          <div className="bg-white rounded-lg shadow p-4 mb-4">
            <div className="flex flex-col md:flex-row gap-4">
              {/* Search */}
              <div className="flex-1">
                <div className="relative">
                  <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 text-gray-400" size={20} />
                  <input
                    type="text"
                    placeholder="Cari nama, username, atau email..."
                    value={searchTerm}
                    onChange={(e) => setSearchTerm(e.target.value)}
                    className="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
                  />
                </div>
              </div>

              {/* Filter Button */}
              <button
                onClick={() => setIsFilterOpen(!isFilterOpen)}
                className="flex items-center gap-2 px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition relative"
              >
                <Filter size={20} />
                Filter
                {activeFilters > 0 && (
                  <span className="absolute -top-2 -right-2 bg-blue-600 text-white text-xs rounded-full w-5 h-5 flex items-center justify-center">
                    {activeFilters}
                  </span>
                )}
              </button>
            </div>

            {/* Filter Dropdown */}
            {isFilterOpen && (
              <div className="mt-4 pt-4 border-t grid grid-cols-1 md:grid-cols-3 gap-4">
  <select
    value={selectedDivisi}
    onChange={(e) => setSelectedDivisi(e.target.value)}
    className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
  >
    <option value="">Semua Divisi</option>
    {divisiList.map((divisi, idx) => (
      <option key={idx} value={divisi}>{divisi}</option>
    ))}
  </select>

  <select
    value={selectedJabatan}
    onChange={(e) => setSelectedJabatan(e.target.value)}
    className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
  >
    <option value="">Semua Jabatan</option>
    {jabatanList.map((jabatan, idx) => (
      <option key={idx} value={jabatan}>{jabatan}</option>
    ))}
  </select>
  <select
    value={selectedTower}
    onChange={(e) => setSelectedTower(e.target.value)}
    className="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500"
  >
    <option value="">Semua Tower</option>
    <option value="Eiffel">Eiffel</option>
    <option value="Liberty">Liberty</option>
  </select>

                {activeFilters > 0 && (
                  <div className="md:col-span-3 flex justify-end">
                    <button
                      onClick={resetFilters}
                      className="text-sm text-blue-600 hover:text-blue-800 font-medium"
                    >
                      Reset Filter
                    </button>
                  </div>
                )}
              </div>
            )}
          </div>

          <div className="bg-white rounded-lg shadow overflow-hidden relative" aria-busy={loading}>
            {loading && (
      <div className="absolute inset-0 bg-white bg-opacity-75 flex items-center justify-center z-10">
        <RefreshCw className="animate-spin text-blue-600" size={32} />
      </div>
    )}

            {/* Tampilan Khusus Mobile: Card List (Tanpa Scroll Horizontal) */}
            <div className="block md:hidden">
              {table.getRowModel().rows.length > 0 ? (
                <div className="divide-y divide-gray-100">
                  {table.getRowModel().rows.map(({ original: user }) => (
                    <div key={user.id} className="p-3.5 hover:bg-gray-50/80 transition-colors space-y-2.5">
                      {/* Baris 1: ID, Nama, Status */}
                      <div className="flex items-start justify-between gap-2">
                        <div className="min-w-0">
                          <div className="flex items-center gap-2">
                            <span className="text-[11px] font-mono font-bold text-gray-500 bg-gray-100 px-1.5 py-0.5 rounded">
                              #{user.id}
                            </span>
                            <h3 className="text-sm font-bold text-gray-900 truncate">
                              {user.name}
                            </h3>
                          </div>
                          <p className="text-xs text-gray-700 truncate mt-0.5">
                            Username: <span className="font-medium">{user.username || '-'}</span>
                          </p>
                          <p className="text-xs text-gray-500 truncate">
                            {user.email || '-'}
                          </p>
                        </div>

                        <div className="flex items-center gap-1.5 flex-shrink-0">
                          <span className={`px-2 py-0.5 text-[10px] font-semibold rounded-full ${
                            user.active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'
                          }`}>
                            {user.active ? 'Aktif' : 'Non-Aktif'}
                          </span>
                          <span className="px-2 py-0.5 text-[10px] font-semibold rounded-full bg-purple-100 text-purple-800">
                            {user.role}
                          </span>
                        {(user.extra_roles || []).map((r) => (
                          <span key={r} className="ml-1 px-2 py-1 text-xs font-semibold rounded-full bg-indigo-50 text-indigo-700">{r}</span>
                        ))}
                        </div>
                      </div>

                      {/* Baris 2: Info Grid (Divisi, Jabatan, Tower, TMK) */}
                      <div className="grid grid-cols-2 gap-2 text-xs bg-gray-50/80 p-2.5 rounded-xl border border-gray-100 text-gray-600">
                        <div className="truncate">
                          <span className="text-gray-400 block text-[10px] uppercase font-semibold">Divisi</span>
                          <span className="font-medium text-gray-900">{user.divisi || '-'}</span>
                          {(user.positions || []).map((p) => (
                            <span key={p.id} className="block text-gray-500">{p.divisi}</span>
                          ))}
                        </div>
                        <div className="truncate">
                          <span className="text-gray-400 block text-[10px] uppercase font-semibold">Jabatan</span>
                          <span className="font-medium text-gray-900 truncate block" title={user.jabatan}>{user.jabatan || '-'}</span>
                          {(user.positions || []).map((p) => (
                            <span key={p.id} className="block text-gray-500 truncate">{p.jabatan}{levelLabel(p)}</span>
                          ))}
                        </div>
                        <div className="truncate">
                          <span className="text-gray-400 block text-[10px] uppercase font-semibold">Tower</span>
                          <span className="font-medium text-gray-900">{user.tower || '-'}</span>
                        </div>
                        <div className="truncate">
                          <span className="text-gray-400 block text-[10px] uppercase font-semibold">
                            {activeTab === 'resign' ? 'Tgl Keluar' : 'TMK'}
                          </span>
                          <span className="font-medium text-gray-900">
                            {activeTab === 'resign' ? (user.tanggal_keluar || '-') : (user.tmk || '-')}
                          </span>
                        </div>
                      </div>

                      {/* Baris 3: Tombol Aksi Lengkap & Mudah Ditekan */}
                      <div className="flex items-center justify-between pt-1">
                        <Link
                          href={`/pegawai/detail-absensi/${user.id}`}
                          className="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 px-3 py-1.5 rounded-lg transition"
                        >
                          <CalendarCheck size={15} />
                          <span>Lihat Absensi</span>
                        </Link>

                        <div className="flex items-center gap-1">
                          <button
                            onClick={() => handleSendInvite(user)}
                            disabled={invitingId === user.id || !user.email}
                            className={`p-1.5 rounded-lg transition ${
                              invitingId === user.id
                                ? 'bg-amber-100 text-amber-600 animate-pulse'
                                : 'text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50'
                            } disabled:opacity-40 disabled:cursor-not-allowed`}
                            title={user.email ? `Kirim Link Undangan (${user.email})` : 'Email tidak tersedia'}
                          >
                            <Send size={16} className={invitingId === user.id ? 'animate-spin' : ''} />
                          </button>
                          {user.bisa_diubah !== false && (
                            <button
                              onClick={() => openEditModal(user)}
                              className="p-1.5 text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition"
                              title="Edit Pegawai"
                            >
                              <Pencil size={16} />
                            </button>
                          )}
                          {user.bisa_diubah !== false && (
                            <button
                              onClick={() => handleDelete(user.id)}
                              className="p-1.5 text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition"
                              title="Hapus Pegawai"
                            >
                              <Trash2 size={16} />
                            </button>
                          )}
                        </div>
                      </div>
                    </div>
                  ))}
                </div>
              ) : (
                <div className="p-8 text-center text-xs text-gray-500">
                  {activeFilters > 0 ? 'Tidak ada data sesuai filter' : 'Belum ada data pegawai'}
                </div>
              )}
            </div>

            {/* Tampilan Desktop: Tabel Lengkap */}
            <div className="hidden md:block overflow-x-auto">
              <table className="w-full">
                <thead className="bg-gray-50 border-b">
                  {table.getHeaderGroups().map(headerGroup => (
                    <tr key={headerGroup.id}>
                      {headerGroup.headers.map(header => {
                        const direction = header.column.getIsSorted();

                        return (
                          <th key={header.id} className="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            <button
                              type="button"
                              disabled={!header.column.getCanSort()}
                              onClick={header.column.getToggleSortingHandler()}
                              className="inline-flex items-center gap-1 disabled:cursor-default"
                              aria-sort={direction === 'asc' ? 'ascending' : direction === 'desc' ? 'descending' : 'none'}
                            >
                              {flexRender(header.column.columnDef.header, header.getContext())}
                              {direction === 'asc' ? <ArrowUp size={14} /> : direction === 'desc' ? <ArrowDown size={14} /> : header.column.getCanSort() ? <ArrowUpDown size={14} className="opacity-40" /> : null}
                            </button>
                          </th>
                        );
                      })}
                    </tr>
                  ))}
                </thead>
                <tbody className="bg-white divide-y divide-gray-200">
                  {table.getRowModel().rows.length > 0 ? table.getRowModel().rows.map(({ original: user }) => (
                    <tr key={user.id} className="hover:bg-gray-50">
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{user.id}</td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <div className="text-sm font-medium text-gray-900">{user.name}</div>
                        <div className="text-sm text-gray-700">Username: <span className="font-medium">{user.username || '-'}</span></div>
                        <div className="text-sm text-gray-500">{user.email}</div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span className="px-2 py-1 text-xs font-semibold rounded-full bg-purple-100 text-purple-800">
                          {user.role}
                        </span>
                        {(user.extra_roles || []).map((r) => (
                          <span key={r} className="ml-1 px-2 py-1 text-xs font-semibold rounded-full bg-indigo-50 text-indigo-700">{r}</span>
                        ))}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span className={`px-2 py-1 text-xs font-semibold rounded-full ${
                          user.active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'
                        }`}>
                          {user.active ? 'Aktif' : 'Non-Aktif'}
                        </span>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        {activeTab === 'resign' ? (user.tanggal_keluar || '-') : (user.tmk || '-')}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">{user.divisi || '-'}
                        {(user.positions || []).map((p) => (
                          <div key={p.id} className="text-xs text-gray-500">{p.divisi}</div>
                        ))}</td>
                        <td className="px-6 py-4 text-sm text-gray-900">
                          <div className="max-w-[150px] truncate" title={user.jabatan}>
                            {user.jabatan || '-'}
                          </div>
                          {(user.positions || []).map((p) => (
                            <div key={p.id} className="max-w-[150px] truncate text-xs text-gray-500">{p.jabatan}{levelLabel(p)}</div>
                          ))}
                        </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        <span className={`px-2 py-1 text-xs font-semibold rounded-full ${
                          user.tower === 'Eiffel' ? 'bg-blue-100 text-blue-800' : 'bg-orange-100 text-orange-800'
                        }`}>
                          {user.tower || '-'}
                        </span>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm font-medium">
                        <div className="flex items-center gap-1.5">
                          <Link
                            href={`/pegawai/detail-absensi/${user.id}`}
                            className="p-1.5 text-indigo-600 hover:text-indigo-800 hover:bg-indigo-50 rounded-lg transition"
                            title="Lihat Absensi Pegawai"
                          >
                            <CalendarCheck size={17} />
                          </Link>
                          <button
                            onClick={() => handleSendInvite(user)}
                            disabled={invitingId === user.id || !user.email}
                            className={`p-1.5 rounded-lg transition ${
                              invitingId === user.id
                                ? 'bg-amber-100 text-amber-600 animate-pulse'
                                : 'text-emerald-600 hover:text-emerald-800 hover:bg-emerald-50'
                            } disabled:opacity-40 disabled:cursor-not-allowed`}
                            title={user.email ? `Kirim Link Undangan (${user.email})` : 'Email tidak tersedia'}
                          >
                            <Send size={17} className={invitingId === user.id ? 'animate-spin' : ''} />
                          </button>
                          {user.bisa_diubah !== false && (
                            <button
                              onClick={() => openEditModal(user)}
                              className="p-1.5 text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition"
                              title="Edit Pegawai"
                            >
                              <Pencil size={17} />
                            </button>
                          )}
                          {user.bisa_diubah !== false && (
                            <button
                              onClick={() => handleDelete(user.id)}
                              className="p-1.5 text-red-600 hover:text-red-800 hover:bg-red-50 rounded-lg transition"
                              title="Hapus Pegawai"
                            >
                              <Trash2 size={17} />
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  )) : (
                    <tr>
                      <td colSpan="9" className="px-6 py-8 text-center text-gray-500">
                        {activeFilters > 0 ? 'Tidak ada data sesuai filter' : 'Belum ada data pegawai'}
                      </td>
                    </tr>
                  )}
                </tbody>
              </table>
            </div>

            {/* Pagination */}
            {/* Pagination */}
  {users.last_page > 1 && (
    <div className="px-6 py-4 border-t flex items-center justify-between">
      <div className="text-sm text-gray-700">
        Menampilkan {users.from || 0} - {users.to || 0} dari {users.total} data
      </div>
      <div className="flex gap-2">
        <button
          onClick={() => handlePageChange(currentPage - 1)}
          disabled={currentPage === 1}
          className={`px-3 py-1 rounded-lg text-sm font-medium transition ${
            currentPage === 1
              ? 'bg-gray-100 text-gray-400 cursor-not-allowed'
              : 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50'
          }`}
        >
          <ChevronLeft size={16} />
        </button>
        
        {Array.from({ length: users.last_page }, (_, i) => i + 1).map((page) => (
          <button
            key={page}
            onClick={() => handlePageChange(page)}
            className={`px-3 py-1 rounded-lg text-sm font-medium transition ${
              currentPage === page
                ? 'bg-blue-600 text-white cursor-default'
                : 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50'
            }`}
          >
            {page}
          </button>
        ))}
        
        <button
          onClick={() => handlePageChange(currentPage + 1)}
          disabled={currentPage === users.last_page}
          className={`px-3 py-1 rounded-lg text-sm font-medium transition ${
            currentPage === users.last_page
              ? 'bg-gray-100 text-gray-400 cursor-not-allowed'
              : 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50'
          }`}
        >
          <ChevronRight size={16} />
        </button>
      </div>
    </div>
  )}
          </div>

          {/* Modal Form */}
          {isModalOpen && (
            <div className="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center z-50 p-3 sm:p-6">
              <div role="dialog" aria-modal="true" aria-labelledby="pegawai-modal-title" className="bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] flex flex-col overflow-hidden">
                <div className="flex items-start justify-between gap-4 px-5 sm:px-6 py-4 border-b border-gray-200">
                  <div>
                    <h2 id="pegawai-modal-title" className="text-lg font-bold text-gray-900">
                      {isEditing ? 'Edit Pegawai' : 'Tambah Pegawai'}
                    </h2>
                    <p className="text-sm text-gray-500 mt-0.5">
                      {isEditing ? `Perbarui data ${currentUser?.name || 'pegawai'}` : 'Lengkapi data pegawai baru'}
                    </p>
                  </div>
                  <button type="button" onClick={closeModal} aria-label="Tutup" className="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100">
                    <X size={20} />
                  </button>
                </div>

                <form onSubmit={handleSubmit} noValidate aria-busy={isSubmittingForm} className="flex flex-col min-h-0">
                  <div role="tablist" className="flex gap-1 px-5 sm:px-6 border-b border-gray-200 overflow-x-auto shrink-0">
                    {formTabs.map((tab) => (
                      <button
                        key={tab.key}
                        type="button"
                        role="tab"
                        aria-selected={formTab === tab.key}
                        onClick={() => setFormTab(tab.key)}
                        className={`px-4 py-3 -mb-px text-sm font-semibold whitespace-nowrap border-b-2 transition ${formTab === tab.key ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-800'}`}
                      >
                        {tab.label}
                      </button>
                    ))}
                  </div>
                  <div className="overflow-y-auto px-5 sm:px-6 py-5 h-[460px]">
                    <div data-tab="akun" hidden={formTab !== 'akun'}>
                    <FormSection title="Informasi Akun">
                      <div>
                        <label className={labelClass}>
                          ID Pegawai <span className="text-red-500">*</span>
                        </label>
                        <input
                          type="number"
                          name="id"
                          value={formData.id}
                          onChange={handleChange}
                          required
                          placeholder="Contoh: 101"
                          disabled={isEditing}
                          className={`${inputClass} ${isEditing ? 'bg-gray-100 cursor-not-allowed' : ''}`}
                        />
                      </div>
                      <div>
                        <label className={labelClass}>
                          Nama <span className="text-red-500">*</span>
                        </label>
                        <input type="text" name="name" value={formData.name} onChange={handleChange} required className={inputClass} />
                      </div>
                      <div className="sm:col-span-2">
                        <label className={labelClass}>Username (untuk login)</label>
                        <input
                          type="text"
                          name="username"
                          value={formData.username}
                          onChange={handleChange}
                          maxLength={100}
                          autoComplete="off"
                          placeholder={formData.name ? `Kosongkan = ${formData.name}` : 'Kosongkan = sama dengan nama'}
                          className={inputClass}
                        />
                      </div>
                      <div className="sm:col-span-2">
                        <label className={labelClass}>
                          Email <span className="text-red-500">*</span>
                        </label>
                        <input type="email" name="email" value={formData.email} onChange={handleChange} required className={inputClass} />
                      </div>
                      <div>
                        <label className={labelClass}>
                          Password {!isEditing && <span className="text-red-500">*</span>}
                        </label>
                        <div className="relative">
                          <input
                            type={showEmployeePassword ? 'text' : 'password'}
                            name="password"
                            value={formData.password}
                            onChange={handleChange}
                            required={!isEditing}
                            minLength={8}
                            placeholder={isEditing ? 'Kosongkan jika tidak diubah' : 'Minimal 8 karakter'}
                            className={`${inputClass} pr-10`}
                          />
                          <button
                            type="button"
                            onClick={() => setShowEmployeePassword(!showEmployeePassword)}
                            aria-label={showEmployeePassword ? 'Sembunyikan password' : 'Tampilkan password'}
                            className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                          >
                            {showEmployeePassword ? <EyeOff size={16} /> : <Eye size={16} />}
                          </button>
                        </div>
                      </div>
                      <div>
                        <label className={labelClass}>
                          Konfirmasi Password {!isEditing && <span className="text-red-500">*</span>}
                        </label>
                        <div className="relative">
                          <input
                            type={showEmployeePasswordConfirmation ? 'text' : 'password'}
                            name="password_confirmation"
                            value={formData.password_confirmation}
                            onChange={handleChange}
                            required={!isEditing || Boolean(formData.password)}
                            minLength={8}
                            placeholder={isEditing ? 'Isi jika mengubah password' : 'Ulangi password'}
                            className={`${inputClass} pr-10`}
                          />
                          <button
                            type="button"
                            onClick={() => setShowEmployeePasswordConfirmation(!showEmployeePasswordConfirmation)}
                            aria-label={showEmployeePasswordConfirmation ? 'Sembunyikan konfirmasi password' : 'Tampilkan konfirmasi password'}
                            className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
                          >
                            {showEmployeePasswordConfirmation ? <EyeOff size={16} /> : <Eye size={16} />}
                          </button>
                        </div>
                      </div>
                      <div className="sm:col-span-2">
                        <span className={labelClass}>Status Pegawai</span>
                        <label className="flex items-center justify-between gap-3 h-[42px] px-3 border border-gray-300 rounded-lg cursor-pointer">
                          <span className="text-sm text-gray-700">{formData.active ? 'Aktif' : 'Tidak aktif'}</span>
                          <input
                            type="checkbox"
                            name="active"
                            checked={formData.active}
                            onChange={handleChange}
                            className="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                          />
                        </label>
                      </div>
                    </FormSection>
                    </div>

                    <div data-tab="jabatan" hidden={formTab !== 'jabatan'} className="space-y-7">
                    <FormSection title="Role Akses">
                      <div className="sm:col-span-2">
                        <label className={labelClass}>
                          Role <span className="text-red-500">*</span>
                        </label>
                        <select
                          name="role"
                          required
                          value={(formData.role || '').toLowerCase()}
                          onChange={(e) => setFormData((prev) => ({ ...prev, role: e.target.value }))}
                          className="w-full min-h-[42px] px-3 py-2 text-sm bg-white border border-gray-300 rounded-lg capitalize focus:outline-none focus:ring-2 focus:ring-blue-500"
                        >
                          <option value="">-- Pilih Role --</option>
                          {withCurrent(roleOptions, (formData.role || '').toLowerCase()).map((r) => (
                            <option key={r} value={r}>{r === 'hrd' ? 'HRD' : r === 'it' ? 'IT' : r}</option>
                          ))}
                        </select>
                        <p className={hintClass}>Satu pegawai satu role. Head, Manager, dan SPV diatur lewat centang di bawah.{isExecutive && ' Eksekutif tidak perlu mengisi data kerja.'}</p>
                        {isEditing && currentUser?.extra_roles?.length > 0 && (
                          <p className="mt-2 text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                            Pegawai ini masih punya role tambahan: <strong>{currentUser.extra_roles.join(', ')}</strong>. Saat disimpan, hanya role yang dipilih di atas yang dipakai.
                          </p>
                        )}
                      </div>
                    </FormSection>

                    <FormSection title="Jabatan & Divisi">
                      <div className="sm:col-span-2">
                        <div className="border border-gray-200 rounded-xl overflow-hidden">
                          <div className={`hidden sm:grid ${assignmentGrid} px-3 py-2 bg-gray-50 border-b border-gray-200 text-xs font-semibold text-gray-500 uppercase tracking-wide`}>
                            <span>Jabatan</span>
                            <span>Divisi</span>
                            {levelFlags.map(([key, label]) => <span key={key} className="text-center">{label}</span>)}
                            <span className="sr-only">Aksi</span>
                          </div>
                          <div className="divide-y divide-gray-100">
                            {assignmentRows.map((row, index) => (
                              <div key={index} className={`grid grid-cols-1 gap-2 sm:gap-3 ${assignmentGrid} sm:items-center p-3`}>
                                {['jabatan', 'divisi'].map((field) => (
                                  <select
                                    key={field}
                                    value={row[field]}
                                    onChange={(e) => updateAssignment(index, field, e.target.value)}
                                    required
                                    aria-label={`${field === 'jabatan' ? 'Jabatan' : 'Divisi'} baris ${index + 1}`}
                                    className={inputClass}
                                  >
                                    <option value="">-- Pilih {field === 'jabatan' ? 'Jabatan' : 'Divisi'} --</option>
                                    {withCurrent(field === 'jabatan' ? jabatanOptions : divisiOptions, row[field]).map((name) => (
                                      <option key={name} value={name}>{name}</option>
                                    ))}
                                  </select>
                                ))}
                                <div className="flex items-center gap-5 sm:contents">
                                  {levelFlags.map(([key, label]) => (
                                    <label key={key} className="flex items-center sm:justify-center gap-2 text-sm text-gray-700">
                                      <input
                                        type="checkbox"
                                        checked={Boolean(row[key])}
                                        onChange={(e) => toggleLevel(index, key, e.target.checked)}
                                        aria-label={`${label} baris ${index + 1}`}
                                        className="w-4 h-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                                      />
                                      <span className="sm:hidden">{label}</span>
                                    </label>
                                  ))}
                                </div>
                                <div className="flex sm:justify-center">
                                  {index === 0 ? (
                                    <span className="px-2 py-0.5 rounded-md bg-gray-100 text-xs font-medium text-gray-500">Utama</span>
                                  ) : (
                                    <button
                                      type="button"
                                      onClick={() => removePosition(index - 1)}
                                      aria-label={`Hapus jabatan baris ${index + 1}`}
                                      title="Hapus"
                                      className="p-1.5 rounded-lg text-gray-400 hover:text-red-600 hover:bg-red-50"
                                    >
                                      <Trash2 size={16} />
                                    </button>
                                  )}
                                </div>
                              </div>
                            ))}
                          </div>
                          <button
                            type="button"
                            onClick={addPosition}
                            className="w-full flex items-center justify-center gap-1.5 px-3 py-2.5 border-t border-dashed border-gray-300 text-sm font-semibold text-blue-600 hover:bg-blue-50"
                          >
                            <Plus size={16} /> Tambah jabatan
                          </button>
                        </div>
                        <p className={hintClass}>Daftar pilihan dikelola di halaman Role &amp; Akses.</p>
                      </div>
                    </FormSection>
                    </div>

                    {!isExecutive && (
                    <div data-tab="kerja" hidden={formTab !== 'kerja'}>
                    <FormSection title="Data Kerja">
                      <div>
                        <label className={labelClass}>
                          Tanggal Mulai Kerja (TMK) <span className="text-red-500">*</span>
                        </label>
                        <input type="date" name="tmk" value={formData.tmk} onChange={handleChange} required className={inputClass} />
                      </div>
                      <div>
                        <label className={labelClass}>Tanggal Keluar (Opsional)</label>
                        <div className="flex gap-2">
                          <input type="date" name="tanggal_keluar" value={formData.tanggal_keluar} onChange={handleChange} className={`${inputClass} min-w-0 flex-1`} />
                          <button
                            type="button"
                            onClick={() => setFormData((previous) => ({ ...previous, tanggal_keluar: '' }))}
                            disabled={!formData.tanggal_keluar}
                            className="px-3 py-2 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50 disabled:opacity-50"
                          >
                            Hapus
                          </button>
                        </div>
                        <p className={hintClass}>Isi jika pegawai sudah resign.</p>
                      </div>
                      <div>
                        <label className={labelClass}>
                          Tower <span className="text-red-500">*</span>
                        </label>
                        <select name="tower" value={formData.tower} onChange={handleChange} required className={inputClass}>
                          <option value="">-- Pilih Tower --</option>
                          <option value="Eiffel">Eiffel</option>
                          <option value="Liberty">Liberty</option>
                        </select>
                      </div>
                    </FormSection>
                    </div>
                    )}

                    <div data-tab="lainnya" hidden={formTab !== 'lainnya'}>
                    <FormSection title="Lainnya">
                      <div className="sm:col-span-2 space-y-3">
                        {[
                          ['perlu_absensi', 'Perlu absensi', 'Jika tidak dicentang, hari kerja tanpa catatan absensi otomatis menjadi FP-TR.'],
                          ['terima_email', 'Terima email', 'Jika tidak dicentang, notifikasi izin, cuti, sakit, dan keterlambatan tidak dikirim. Email dinas luar, klaim, undangan, dan reset password tetap dikirim.'],
                          ['default_tidak_makan', 'Default tidak makan', 'Saat print katering tidak tercentang, tetapi tetap tampil dan bisa dipilih.'],
                        ].map(([key, label, hint]) => (
                          <label key={key} className="flex items-start gap-3 p-3 border border-gray-200 rounded-lg cursor-pointer hover:bg-gray-50">
                            <input
                              type="checkbox"
                              name={key}
                              checked={Boolean(formData[key])}
                              onChange={(e) => setFormData((prev) => ({ ...prev, [key]: e.target.checked }))}
                              className="mt-0.5 h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500"
                            />
                            <span>
                              <span className="block text-sm font-medium text-gray-800">{label}</span>
                              <span className="block text-xs text-gray-500">{hint}</span>
                            </span>
                          </label>
                        ))}
                      </div>
                      <div className="sm:col-span-2">
                        <label className={labelClass}>Keterangan</label>
                        <textarea name="keterangan" value={formData.keterangan} onChange={handleChange} rows={5} className={inputClass} />
                      </div>
                      <div className="sm:col-span-2">
                        <span className={labelClass}>Tanda Tangan Digital</span>
                        {ttdPreview ? (
                          <div className="relative">
                            <img src={ttdPreview} alt="TTD Preview" className="w-full h-32 object-contain border border-gray-300 rounded-lg bg-gray-50 p-2" />
                            <button
                              type="button"
                              onClick={removeTtd}
                              aria-label="Hapus tanda tangan"
                              className="absolute top-2 right-2 bg-red-500 text-white rounded-full p-1 hover:bg-red-600 transition"
                            >
                              <X size={14} />
                            </button>
                          </div>
                        ) : (
                          <label className="flex flex-col items-center justify-center gap-1 h-32 border-2 border-dashed border-gray-300 rounded-lg cursor-pointer text-gray-500 hover:border-blue-400 hover:bg-blue-50 transition">
                            <Upload size={20} />
                            <span className="text-sm font-medium">Upload TTD</span>
                            <span className="text-xs">Maks. 2MB (JPG, PNG)</span>
                            <input type="file" accept="image/*" onChange={handleFileChange} className="hidden" />
                          </label>
                        )}
                      </div>
                    </FormSection>
                    </div>
                  </div>

                  <div className="flex gap-3 justify-end px-5 sm:px-6 py-4 border-t border-gray-200 bg-gray-50">
                    <button
                      type="button"
                      onClick={closeModal}
                      className="px-4 py-2 text-sm font-semibold bg-white border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-100 transition"
                    >
                      Batal
                    </button>
                    <button
                      type="submit"
                      disabled={isSubmittingForm}
                      className="px-5 py-2 text-sm font-semibold bg-blue-600 text-white rounded-lg shadow-sm hover:bg-blue-700 transition disabled:opacity-50"
                    >
                      {isSubmittingForm ? 'Menyimpan...' : isEditing ? 'Simpan Perubahan' : 'Simpan Pegawai'}
                    </button>
                  </div>
                </form>
              </div>
            </div>
          )}

        </div>
      </LayoutTemplate>
    );
  }

  export default Pegawai;