import { useState, useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import LayoutTemplate from "@/Layouts/LayoutTemplate";
import { Pencil, Trash2, Plus, X, Upload, Search, Filter, ChevronLeft, ChevronRight, RefreshCw } from 'lucide-react';
import { ArrowDown, ArrowUp, ArrowUpDown } from 'lucide-react';
import { flexRender, getCoreRowModel, useReactTable } from '@tanstack/react-table';
import { toast } from 'react-toastify';

const tableColumns = [
  { id: 'rowNumber', header: 'No', enableSorting: false },
  { accessorKey: 'name', header: 'Nama' },
  { accessorKey: 'email', header: 'Email' },
  { accessorKey: 'divisi', header: 'Divisi' },
  { accessorKey: 'jabatan', header: 'Jabatan' },
  { accessorKey: 'tower', header: 'Tower' },
  { accessorKey: 'active', header: 'Status' },
];

function Pegawai({ flash, filterDivisi }) {
    const [isModalOpen, setIsModalOpen] = useState(false);
  const [isEditing, setIsEditing] = useState(false);
  const [currentUser, setCurrentUser] = useState(null);
  const [isFilterOpen, setIsFilterOpen] = useState(false);
  const [users, setUsers] = useState({ data: [], links: [], total: 0, from: 0, to: 0, last_page: 1 });
const [divisiList, setDivisiList] = useState([]);
const [jabatanList, setJabatanList] = useState([]);
const [loading, setLoading] = useState(false);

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
  }, 30000); // Refresh every 30 seconds
  
  return () => clearInterval(interval);
}, [sorting]);
useEffect(() => {
  if (flash?.success) {
    toast.success(flash.success, {
      position: "top-right",
      autoClose: 3000,
    });
  }
  
  if (flash?.error) {
    toast.error(flash.error, {
      position: "top-right",
      autoClose: 4000,
    });
  }
}, [flash]);


  const [formData, setFormData] = useState({
  id: '',  // ✅ TAMBAHKAN INI
  name: '',
  email: '',
  password: '',
  role: 'pegawai',
  active: true,
  tmk: '',
  divisi: '',
  jabatan: '',
  tower: '',
  keterangan: '',
  ttd: null
});
  const [ttdPreview, setTtdPreview] = useState(null);
// Debounced effect untuk semua filter changes
useEffect(() => {
  const timer = setTimeout(() => {
    fetchData(1); // Selalu fetch dari page 1 ketika filter berubah
  }, 500); // 500ms debounce
  
  return () => clearTimeout(timer);
}, [searchTerm, selectedDivisi, selectedJabatan, selectedTower]);


const resetFilters = () => {
  setSearchTerm('');
  setSelectedDivisi('');
  setSelectedJabatan('');
  setSelectedTower('');
  toast.info('Filter telah direset', {
    position: "top-right",
    autoClose: 2000,
  });
};

const fetchData = async (page = 1) => {
  setLoading(true);
  try {
    const params = new URLSearchParams();
    
    if (filterDivisi) {
      params.append('filterDivisi', filterDivisi);
    }
    
    if (searchTerm) params.append('search', searchTerm);
    
    // ✅ GANTI divisiFilter jadi filterDivisi
    if (selectedDivisi && !filterDivisi) {
      params.append('divisi', selectedDivisi);
    }
    
    if (selectedJabatan) params.append('jabatan', selectedJabatan);
    if (selectedTower) params.append('tower', selectedTower);
    params.append('sortBy', sorting[0]?.id || 'id');
    params.append('sortDirection', sorting[0]?.desc ? 'desc' : 'asc');
    params.append('page', page);

    const response = await fetch(`/head/api/pegawai?${params.toString()}`, {
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      }
    });
    
    if (!response.ok) throw new Error('Failed to fetch data');
    
    const data = await response.json();
    setUsers(data.users);
    setDivisiList(data.divisiList || []);
    setJabatanList(data.jabatanList || []);
    setCurrentPage(page);
  } catch (error) {
    console.error('Error fetching data:', error);
    toast.error('Gagal memuat data. Silakan refresh halaman.', {
      position: "top-right",
      autoClose: 4000,
    });
  } finally {
    setLoading(false);
  }
};


  const resetForm = () => {
    setFormData({
      id: '',  
      name: '',
      email: '',
      password: '',
      role: 'pegawai',
      active: true,
      tmk: '',
      divisi: '',
      jabatan: '',
      tower: '',
      keterangan: '',
      ttd: null
    });
    setTtdPreview(null);
    setIsEditing(false);
    setCurrentUser(null);
  };

  const openAddModal = () => {
    resetForm();
    setIsModalOpen(true);
  };

  const openEditModal = (user) => {
    setFormData({
      id: user.id,
      name: user.name,
      email: user.email,
      password: '',
      role: user.role,
      active: user.active,
      tmk: user.tmk || '',
      divisi: user.divisi || '',
      jabatan: user.jabatan || '',
      tower: user.tower || '',
      keterangan: user.keterangan || '',
      ttd: null
    });
    setTtdPreview(user.ttd ? `/storage/ttd/${user.ttd}` : null);
    setCurrentUser(user);
    setIsEditing(true);
    setIsModalOpen(true);
  };

  const closeModal = () => {
    setIsModalOpen(false);
    resetForm();
  };

const handleSubmit = async (e) => {
  e.preventDefault();
  
  const submitData = new FormData();
  Object.keys(formData).forEach(key => {
    if (key === 'ttd' && formData[key]) {
      submitData.append('ttd', formData[key]);
    } else if (key === 'active') {
      submitData.append('active', formData[key] ? '1' : '0');
    } else if (formData[key] !== null && formData[key] !== '') {
      submitData.append(key, formData[key]);
    }
  });

  const toastId = toast.loading(isEditing ? 'Memperbarui data...' : 'Menyimpan data...', {
    position: "top-right"

  });

  if (isEditing) {
    submitData.append('_method', 'PUT');
    router.post(`/pegawai/${currentUser.id}`, submitData, {
      onSuccess: () => {
        toast.update(toastId, {
          render: 'Data pegawai berhasil diperbarui!',
          type: 'success',
          isLoading: false,
          autoClose: 3000,
        });
        closeModal();
        fetchData(currentPage);
      },
      onError: (errors) => {
        const errorMessages = Object.values(errors).flat();
        toast.update(toastId, {
          render: 'Validasi gagal!',
          type: 'error',
          isLoading: false,
          autoClose: 4000,
        });
        errorMessages.forEach((msg, idx) => {
          setTimeout(() => {
            toast.error(msg, {
              position: "top-right",
              autoClose: 3000,
            });
          }, idx * 100);
        });
      },
      forceFormData: true
    });
  } else {
    router.post('/pegawai', submitData, {
      onSuccess: () => {
        toast.update(toastId, {
          render: 'Pegawai baru berhasil ditambahkan!',
          type: 'success',
          isLoading: false,
          autoClose: 3000,
        });
        closeModal();
        fetchData(1);
      },
      onError: (errors) => {
        const errorMessages = Object.values(errors).flat();
        toast.update(toastId, {
          render: 'Validasi gagal!',
          type: 'error',
          isLoading: false,
          autoClose: 4000,
        });
        errorMessages.forEach((msg, idx) => {
          setTimeout(() => {
            toast.error(msg, {
              position: "top-right",
              autoClose: 3000,
            });
          }, idx * 100);
        });
      },
      forceFormData: true
    });
  }
};


 const handleDelete = (id) => {
  toast.warning(
    <div>
      <p className="mb-3 font-semibold">Apakah Anda yakin ingin menghapus pegawai ini?</p>
      <div className="flex gap-2 justify-end">
        <button
          onClick={() => {
            toast.dismiss();
            const deleteToast = toast.loading('Menghapus data...', {
              position: "top-right"
            });
            
            router.delete(`/pegawai/${id}`, {
              onSuccess: () => {
                toast.update(deleteToast, {
                  render: 'Pegawai berhasil dihapus!',
                  type: 'success',
                  isLoading: false,
                  autoClose: 3000,
                });
                fetchData(currentPage);
              },
              onError: () => {
                toast.update(deleteToast, {
                  render: 'Gagal menghapus pegawai!',
                  type: 'error',
                  isLoading: false,
                  autoClose: 3000,
                });
              }
            });
          }}
          className="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 text-sm font-medium"
        >
          Ya, Hapus
        </button>
        <button
          onClick={() => toast.dismiss()}
          className="px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400 text-sm font-medium"
        >
          Batal
        </button>
      </div>
    </div>,
    {
      position: "top-right",
      autoClose: false,
      closeButton: false,
      closeOnClick: false,
    }
  );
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
      toast.error('Ukuran file maksimal 2MB', {
        position: "top-right",
        autoClose: 3000,
      });
      e.target.value = '';
      return;
    }
    if (!file.type.startsWith('image/')) {
      toast.error('File harus berupa gambar', {
        position: "top-right",
        autoClose: 3000,
      });
      e.target.value = '';
      return;
    }
    setFormData(prev => ({ ...prev, ttd: file }));
    setTtdPreview(URL.createObjectURL(file));
    toast.success('File berhasil dipilih', {
      position: "top-right",
      autoClose: 2000,
    });
  }
};



  const handlePageChange = (page) => {
  fetchData(page);
  window.scrollTo({ top: 0, behavior: 'smooth' });
};
  const removeTtd = () => {
  setFormData(prev => ({ ...prev, ttd: null }));
  setTtdPreview(null);
  toast.info('Tanda tangan dihapus', {
    position: "top-right",
    autoClose: 2000,
  });
};


  const userData = users.data || [];
  const activeFilters = [searchTerm, selectedDivisi, selectedJabatan, selectedTower].filter(Boolean).length;
  const table = useReactTable({
    data: userData,
    columns: tableColumns,
    getCoreRowModel: getCoreRowModel(),
    manualSorting: true,
    state: { sorting },
    onSortingChange: setSorting,
  });

  return (
    <LayoutTemplate>
        <Head title="Pegawai" />
      <div className="">
       <div className="mb-6 flex justify-between items-center">
  <div className="flex items-center gap-4">
    <h1 className="text-2xl font-bold text-gray-800">Data Pegawai</h1>
    {/* ✅ TAMBAHKAN INI */}
   <button
      onClick={() => {
        fetchData(currentPage);
        toast.info('Data diperbarui', {
          position: "top-right",
          autoClose: 2000,
        });
      }}
      disabled={loading}
      className="flex items-center gap-2 px-3 py-2 text-sm text-gray-600 hover:text-gray-800 hover:bg-gray-100 rounded-lg transition"
      title="Refresh data"
    >
      <RefreshCw size={18} className={loading ? 'animate-spin' : ''} />
      Refresh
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
                  placeholder="Cari nama atau email..."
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
  disabled={filterDivisi} // ✅ GANTI divisiFilter jadi filterDivisi
  className={`w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 ${
    filterDivisi ? 'bg-gray-100 cursor-not-allowed' : ''
  }`}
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
{/* Tabel Data Pegawai - TAMBAHKAN INI */}
<div className="bg-white rounded-lg shadow overflow-hidden">
  {loading ? (
    <div className="p-8 text-center">
      <RefreshCw className="animate-spin mx-auto mb-2" size={24} />
      <p className="text-gray-500">Memuat data...</p>
    </div>
  ) : userData.length === 0 ? (
    <div className="p-8 text-center text-gray-500">
      <p>Tidak ada data pegawai</p>
    </div>
  ) : (
    <>
      <div className="overflow-x-auto">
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
    {table.getRowModel().rows.map(({ original: user }, index) => (
      <tr key={user.id} className="hover:bg-gray-50 transition">
        <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
          {users.from + index}
        </td>
        <td className="px-6 py-4 whitespace-nowrap">
          <div className="text-sm font-medium text-gray-900">{user.name}</div>
        </td>
        <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
          {user.email}
        </td>
        <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
          <span className="px-2 py-1 bg-blue-50 text-blue-700 rounded text-xs font-medium">
            {user.divisi || '-'}
          </span>
        </td>
        <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
          {user.jabatan || '-'}
        </td>
        <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
          {user.tower || '-'}
        </td>
        <td className="px-6 py-4 whitespace-nowrap">
          <span className={`inline-flex px-2 py-1 text-xs font-semibold rounded-full ${
            user.active 
              ? 'bg-green-100 text-green-800' 
              : 'bg-red-100 text-red-800'
          }`}>
            {user.active ? 'Aktif' : 'Nonaktif'}
          </span>
        </td>
        
      </tr>
    ))}
  </tbody>
</table>
      </div>

      {/* Pagination */}
      {users.last_page > 1 && (
        <div className="px-6 py-4 border-t flex items-center justify-between">
          <div className="text-sm text-gray-500">
            Menampilkan {users.from} sampai {users.to} dari {users.total} data
          </div>
          <div className="flex gap-2">
            <button
              onClick={() => handlePageChange(currentPage - 1)}
              disabled={currentPage === 1}
              className="px-3 py-1 border rounded-lg disabled:opacity-50 disabled:cursor-not-allowed hover:bg-gray-50"
            >
              <ChevronLeft size={20} />
            </button>
            <span className="px-4 py-1 border rounded-lg bg-blue-50 text-blue-600">
              {currentPage}
            </span>
            <button
              onClick={() => handlePageChange(currentPage + 1)}
              disabled={currentPage === users.last_page}
              className="px-3 py-1 border rounded-lg disabled:opacity-50 disabled:cursor-not-allowed hover:bg-gray-50"
            >
              <ChevronRight size={20} />
            </button>
          </div>
        </div>
      )}
    </>
  )}
</div>
        
      </div>
    </LayoutTemplate>
  );
}

export default Pegawai;