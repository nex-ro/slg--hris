import { useState,useRef, useEffect } from "react";
import { useForm, router, Head } from "@inertiajs/react";
import { FileText, Clock, CheckCircle, XCircle, AlertCircle, Plus ,UserCheck ,Search, ChevronDown,X} from "lucide-react";
import LayoutTemplate from "@/Layouts/LayoutTemplate";
import { usePage } from '@inertiajs/react';
import { toast } from 'react-toastify';
import { confirmToast } from '../../utils/dialog';
import 'react-toastify/dist/ReactToastify.css';

function Izin({ heads, perizinans, pendingApprovals }) {
  const [activeTab, setActiveTab] = useState('my-izin'); 
  const [isCreateModalOpen, setIsCreateModalOpen] = useState(false);
  const [isEditModalOpen, setIsEditModalOpen] = useState(false);
  const [editingIzin, setEditingIzin] = useState(null);
  const { flash } = usePage().props;
  
  const [isApprovalModalOpen, setIsApprovalModalOpen] = useState(false);
  const [selectedApproval, setSelectedApproval] = useState(null);
  const [approvalAction, setApprovalAction] = useState(null);
  const [catatan, setCatatan] = useState('');
const [loadingOverlay, setLoadingOverlay] = useState(false);


  const { data, setData, post, processing, errors, reset } = useForm({
    type_perizinan: '',
    tanggal: '',
    jam_keluar: '',
    jam_kembali: '',
    uid_diketahui: '',
    keperluan: ''
  });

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

// Auto-update permission type when time changes
useEffect(() => {
  if (data.jam_keluar && data.jam_kembali) {
    const newType = determinePermissionType(data.jam_keluar, data.jam_kembali);
    if (newType && newType !== data.type_perizinan) {
      setData('type_perizinan', newType);
    }
  }
}, [data.jam_keluar, data.jam_kembali]);
// Auto-update permission type in edit mode
// ✅ TAMBAHKAN KOMPONEN INI (Letakkan sebelum function Izin)
const SearchableSelect = ({ 
  name, 
  value, 
  onChange, 
  options, 
  placeholder = "Pilih...",
  displayKey = "name",
  valueKey = "id",
  disabled = false,
  error = null
}) => {
  const [isOpen, setIsOpen] = useState(false);
  const [searchTerm, setSearchTerm] = useState('');
  const dropdownRef = useRef(null);
  const searchInputRef = useRef(null);

  const filteredOptions = options.filter(option => 
    option[displayKey]?.toLowerCase().includes(searchTerm.toLowerCase()) ||
    option.jabatan?.toLowerCase().includes(searchTerm.toLowerCase()) ||
    option.divisi?.toLowerCase().includes(searchTerm.toLowerCase())
  );

  const selectedOption = options.find(opt => opt[valueKey] === value);

  useEffect(() => {
    const handleClickOutside = (event) => {
      if (dropdownRef.current && !dropdownRef.current.contains(event.target)) {
        setIsOpen(false);
        setSearchTerm('');
      }
    };

    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('touchstart', handleClickOutside);
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('touchstart', handleClickOutside);
    };
  }, []);

  useEffect(() => {
    if (isOpen && searchInputRef.current) {
      setTimeout(() => {
        searchInputRef.current?.focus();
      }, 100);
    }
  }, [isOpen]);

  const handleSelect = (optionValue) => {
    onChange({ target: { name, value: optionValue } });
    setIsOpen(false);
    setSearchTerm('');
  };

  const handleToggle = () => {
    if (!disabled) {
      setIsOpen(!isOpen);
      if (!isOpen) {
        setSearchTerm('');
      }
    }
  };

  return (
    <div ref={dropdownRef} className="relative">
      <button
        type="button"
        onClick={handleToggle}
        disabled={disabled}
        className={`w-full px-4 py-2 border rounded-lg text-left flex items-center justify-between focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all ${
          disabled ? 'bg-gray-100 cursor-not-allowed' : 'bg-white hover:bg-gray-50 active:bg-gray-100'
        } ${error ? 'border-red-500' : 'border-gray-300'}`}
      >
        <span className={`truncate ${selectedOption ? 'text-gray-900' : 'text-gray-500'}`}>
          {selectedOption 
            ? `${selectedOption[displayKey]}${selectedOption.jabatan ? ` - ${selectedOption.jabatan}` : ''}` 
            : placeholder}
        </span>
        <ChevronDown className={`w-4 h-4 text-gray-400 transition-transform flex-shrink-0 ml-2 ${isOpen ? 'rotate-180' : ''}`} />
      </button>

      {isOpen && (
        <div className="absolute z-50 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-xl overflow-hidden">
          {/* Search Input */}
          <div className="sticky top-0 z-10 bg-white p-3 border-b border-gray-200">
            <div className="relative">
              <Search className="absolute left-3 top-1/2 transform -translate-y-1/2 w-4 h-4 text-gray-400" />
              <input
                ref={searchInputRef}
                type="text"
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Cari nama, jabatan, atau divisi..."
                className="w-full pl-10 pr-10 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm transition-all"
                onClick={(e) => e.stopPropagation()}
                autoComplete="off"
              />
              {searchTerm && (
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation();
                    setSearchTerm('');
                    searchInputRef.current?.focus();
                  }}
                  className="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 p-1"
                >
                  <X className="w-4 h-4" />
                </button>
              )}
            </div>
            {searchTerm && (
              <p className="text-xs text-gray-500 mt-1">
                Ditemukan {filteredOptions.length} hasil
              </p>
            )}
          </div>
          
          {/* Options List */}
          <div className="overflow-y-auto max-h-60" style={{ maxHeight: '240px' }}>
            {filteredOptions.length > 0 ? (
              filteredOptions.map((option) => (
                <button
                  key={option[valueKey]}
                  type="button"
                  onClick={() => handleSelect(option[valueKey])}
                  className={`w-full px-4 py-3 text-left hover:bg-blue-50 active:bg-blue-100 transition-colors border-b border-gray-100 last:border-b-0 ${
                    value === option[valueKey] ? 'bg-blue-50 text-blue-700' : 'text-gray-900'
                  }`}
                >
                  <div className={`text-sm font-medium ${value === option[valueKey] ? 'text-blue-700' : 'text-gray-900'}`}>
                    {option[displayKey]}
                  </div>
                  {(option.jabatan || option.divisi) && (
                    <div className="text-xs text-gray-600 mt-0.5">
                      {option.jabatan}
                      {option.divisi && ` • ${option.divisi}`}
                    </div>
                  )}
                </button>
              ))
            ) : (
              <div className="px-4 py-8 text-center">
                <div className="text-gray-400 mb-2">
                  <AlertCircle className="w-8 h-8 mx-auto" />
                </div>
                <p className="text-sm text-gray-500 font-medium">Tidak ada hasil ditemukan</p>
                {searchTerm && (
                  <p className="text-xs text-gray-400 mt-1">
                    Coba kata kunci lain
                  </p>
                )}
              </div>
            )}
          </div>
        </div>
      )}

      {error && (
        <p className="text-red-500 text-xs mt-1.5 flex items-center gap-1">
          <AlertCircle className="w-3 h-3" />
          {error}
        </p>
      )}
    </div>
  );
};

 const handleSubmit = (e) => {
  e.preventDefault();
  setLoadingOverlay(true);
  
  post(route('izin.store'), {
    onSuccess: () => {
      reset();
      setIsCreateModalOpen(false);
      setLoadingOverlay(false);
    },
    onError: (errors) => {
      toast.error('Gagal mengajukan izin. Periksa kembali form Anda.', {
        position: "top-right",
        autoClose: 4000,
      });
      setLoadingOverlay(false);
    }
  });
};

// Function to calculate duration in hours
const calculateDuration = (jamKeluar, jamKembali) => {
  if (!jamKeluar || !jamKembali) return 0;
  
  const [keluarHour, keluarMinute] = jamKeluar.split(':').map(Number);
  const [kembaliHour, kembaliMinute] = jamKembali.split(':').map(Number);
  
  const keluarInMinutes = keluarHour * 60 + keluarMinute;
  const kembaliInMinutes = kembaliHour * 60 + kembaliMinute;
  
  const durationInMinutes = kembaliInMinutes - keluarInMinutes;
  return durationInMinutes / 60; // Convert to hours
};

// Function to determine permission type based on duration
const determinePermissionType = (jamKeluar, jamKembali) => {
  const duration = calculateDuration(jamKeluar, jamKembali);
  
  if (duration <= 0) return '';
  
  if (duration < 3) {
    return 'p3'; // Izin Keluar Sementara (< 3 jam)
  } else if (duration <= 6) {
    return 'p2'; // Izin Setengah Hari (3-6 jam)
  } else {
    return 'p1'; // Izin Full Day (> 6 jam)
  }
};

// Calculate duration info for display
const getDurationInfo = (jamKeluar, jamKembali) => {
  const duration = calculateDuration(jamKeluar, jamKembali);
  if (duration <= 0) return null;
  
  const hours = Math.floor(duration);
  const minutes = Math.round((duration - hours) * 60);
  
  return `${hours} jam ${minutes > 0 ? minutes + ' menit' : ''}`;
};
  const getStatusIcon = (status) => {
    switch(status) {
      case 'Diajukan':
        return <Clock className="w-5 h-5 text-yellow-500" />;
      case 'Disetujui':
        return <CheckCircle className="w-5 h-5 text-green-500" />;
      case 'Ditolak':
        return <XCircle className="w-5 h-5 text-red-500" />;
      default:
        return <AlertCircle className="w-5 h-5 text-gray-500" />;
    }
  };

  const getStatusBadge = (status) => {
    const styles = {
      'Diajukan': 'bg-yellow-100 text-yellow-800',
      'Disetujui': 'bg-green-100 text-green-800',
      'Ditolak': 'bg-red-100 text-red-800'
    };
    return styles[status] || 'bg-gray-100 text-gray-800';
  };

  const getTypeLabel = (type) => {
    const labels = {
      'p1': 'Full Day',
      'p2': 'Setengah Hari',
      'p3': 'Keluar Kantor'
    };
    return labels[type] || type;
  };

  const handleEdit = (izin) => {
    setEditingIzin(izin);
    setEditData({
      type_perizinan: izin.type_perizinan,
      tanggal: izin.tanggal,
      jam_keluar: (izin.jam_keluar && izin.jam_keluar.slice(0, 5) !== '00:00') ? izin.jam_keluar.slice(0, 5) : '',
      jam_kembali: (izin.jam_kembali && izin.jam_kembali.slice(0, 5) !== '00:00') ? izin.jam_kembali.slice(0, 5) : '',
      uid_diketahui: izin.uid_diketahui,
      keperluan: izin.keperluan
    });
    setIsEditModalOpen(true);
  };

  const { data: editData, setData: setEditData, put, processing: editProcessing, errors: editErrors } = useForm({
    type_perizinan: '',
    tanggal: '',
    jam_keluar: '',
    jam_kembali: '',
    uid_diketahui: '',
    keperluan: ''
  });

  useEffect(() => {
  if (editData.jam_keluar && editData.jam_kembali) {
    const newType = determinePermissionType(editData.jam_keluar, editData.jam_kembali);
    if (newType && newType !== editData.type_perizinan) {
      setEditData('type_perizinan', newType);
    }
  }
}, [editData.jam_keluar, editData.jam_kembali]);

 const handleEditSubmit = (e) => {
  e.preventDefault();
  
  const submitData = {
    type_perizinan: editData.type_perizinan,
    tanggal: editData.tanggal,
    uid_diketahui: editData.uid_diketahui,
    keperluan: editData.keperluan,
  };

  if (editData.type_perizinan !== 'p1') {
    if (editData.jam_keluar && editData.jam_keluar.trim() !== '') {
      submitData.jam_keluar = editData.jam_keluar;
    }
    if (editData.jam_kembali && editData.jam_kembali.trim() !== '') {
      submitData.jam_kembali = editData.jam_kembali;
    }
  }

  setLoadingOverlay(true);

  put(route('izin.update', editingIzin.id), {
    data: submitData,
    preserveScroll: true,
    onSuccess: () => {
      toast.success('Data izin berhasil diupdate!', {
        position: "top-right",
        autoClose: 3000,
      });
      setIsEditModalOpen(false);
      setEditingIzin(null);
      setLoadingOverlay(false);
      router.reload({ only: ['perizinans'] });
    },
    onError: (errors) => {
      console.error('Error updating:', errors);
      toast.error('Gagal mengupdate data izin.', {
        position: "top-right",
        autoClose: 4000,
      });
      setLoadingOverlay(false);
    }
  });
};  

  const handlePrint = (izin) => {
    window.location.href = route('izin.pdf', izin.id);
  };

  const formatDate = (date) => {
    return new Date(date).toLocaleDateString('id-ID', {
      day: 'numeric',
      month: 'long',
      year: 'numeric'
    });
  };

const handleDelete = async (id) => {
  if (await confirmToast('Yakin ingin membatalkan pengajuan ini?')) {
    setLoadingOverlay(true);
    
    router.delete(route('izin.destroy', id), {
      onSuccess: () => {
        toast.success('Pengajuan berhasil dibatalkan!', {
          position: "top-right",
          autoClose: 3000,
        });
        setLoadingOverlay(false);
        router.reload({ only: ['perizinans'] });
      },
      onError: (errors) => {
        toast.error('Gagal membatalkan pengajuan.', {
          position: "top-right",
          autoClose: 4000,
        });
        setLoadingOverlay(false);
      }
    });
  }
};

    const handleApprovalAction = (izin, action) => {
    setSelectedApproval(izin);
    setApprovalAction(action);
    setIsApprovalModalOpen(true);
  };
    // Keyboard shortcut Enter (Yes) & Escape (No/Batal/Keluar) untuk SEMUA Modal
    useEffect(() => {
      const handleKeyDown = (e) => {
        if (loadingOverlay) return;

        // 1. Modal Approval (Setujui / Tolak)
        if (isApprovalModalOpen) {
          if (e.key === 'Escape') {
            e.preventDefault();
            setIsApprovalModalOpen(false);
          } else if (e.key === 'Enter') {
            if (e.shiftKey && e.target.tagName === 'TEXTAREA') return;
            if (approvalAction === 'reject' && !catatan.trim()) return;
            e.preventDefault();
            submitApproval();
          }
          return;
        }

        // 2. Modal Create (Tambah Pengajuan Izin)
        if (isCreateModalOpen) {
          if (e.key === 'Escape') {
            e.preventDefault();
            setIsCreateModalOpen(false);
          }
          return;
        }

        // 3. Modal Edit (Edit Pengajuan Izin)
        if (isEditModalOpen) {
          if (e.key === 'Escape') {
            e.preventDefault();
            setIsEditModalOpen(false);
          }
          return;
        }
      };

      if (isApprovalModalOpen || isCreateModalOpen || isEditModalOpen) {
        window.addEventListener('keydown', handleKeyDown);
      }
      return () => {
        window.removeEventListener('keydown', handleKeyDown);
      };
    }, [isApprovalModalOpen, isCreateModalOpen, isEditModalOpen, approvalAction, catatan, loadingOverlay, selectedApproval]);

    const submitApproval = () => {
  if (!selectedApproval) return;

  if (approvalAction === 'reject' && !catatan.trim()) {
    toast.error('Catatan alasan penolakan harus diisi!', {
      position: "top-right",
      autoClose: 3000,
    });
    return;
  }

  setLoadingOverlay(true);

  const endpoint = approvalAction === 'approve' 
    ? route('izin.approve', selectedApproval.id)
    : route('izin.reject', selectedApproval.id);

  router.post(endpoint, {
    catatan: catatan
  }, {
    onSuccess: () => {
      toast.success(
        approvalAction === 'approve' 
          ? 'Perizinan berhasil disetujui!' 
          : 'Perizinan berhasil ditolak!',
        {
          position: "top-right",
          autoClose: 3000,
        }
      );
      setIsApprovalModalOpen(false);
      setSelectedApproval(null);
      setCatatan('');
      setLoadingOverlay(false);
      router.reload({ only: ['pendingApprovals'] });
    },
    onError: (errors) => {
      toast.error('Gagal memproses persetujuan.', {
        position: "top-right",
        autoClose: 4000,
      });
      setLoadingOverlay(false);
    }
  });
};

  const showTimeFields = data.type_perizinan === 'p2' || data.type_perizinan === 'p3';

  return (
    <LayoutTemplate>
      <Head title="Izin Keluar Kantor" />
      
      {/* Modal Create Pengajuan */}
      {isCreateModalOpen && (
        <div style={{padding:"0px",margin:'0px'}} className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div className="p-6">
              <div className="flex justify-between items-center mb-4">
                <h2 className="text-xl font-bold text-gray-800">Pengajuan Izin Baru</h2>
                <button
                  onClick={() => setIsCreateModalOpen(false)}
                  className="text-gray-400 hover:text-gray-600"
                >
                  <XCircle className="w-6 h-6" />
                </button>
              </div>

              <form onSubmit={handleSubmit}>
                

                {/* Tanggal */}
                <div className="mb-4">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Tanggal <span className="text-red-500">*</span>
                  </label>
                  <input
                    type="date"
                    value={data.tanggal}
                    onChange={(e) => setData('tanggal', e.target.value)}
                    min={new Date().toISOString().split('T')[0]}
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    required
                  />
                  {errors.tanggal && (
                    <p className="text-red-500 text-xs mt-1">{errors.tanggal}</p>
                  )}
                </div>
                
                <div className="grid grid-cols-2 gap-4 mb-4">
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">
                      Jam Keluar <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="time"
                      value={data.jam_keluar}
                      onChange={(e) => setData('jam_keluar', e.target.value)}
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                      required
                    />
                    {errors.jam_keluar && (
                      <p className="text-red-500 text-xs mt-1">{errors.jam_keluar}</p>
                    )}
                  </div>
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">
                      Jam Kembali <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="time"
                      value={data.jam_kembali}
                      onChange={(e) => setData('jam_kembali', e.target.value)}
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                      required
                    />
                    {errors.jam_kembali && (
                      <p className="text-red-500 text-xs mt-1">{errors.jam_kembali}</p>
                    )}
                  </div>
                </div>
                {/* TAMBAHKAN: Auto-detected Permission Type Display */}
                {data.jam_keluar && data.jam_kembali && data.type_perizinan && (
                  <div className="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                    <div className="flex items-start gap-3">
                      <AlertCircle className="w-5 h-5 text-blue-600 mt-0.5" />
                      <div className="flex-1">
                        <p className="text-sm font-semibold text-blue-800 mb-1">
                          Tipe Izin Terdeteksi: {getTypeLabel(data.type_perizinan)}
                        </p>
                        <p className="text-xs text-blue-700">
                          Durasi: {getDurationInfo(data.jam_keluar, data.jam_kembali)}
                        </p>
                        <p className="text-xs text-blue-600 mt-1">
                          {data.type_perizinan === 'p3' && '< 3 jam: Izin Keluar Kantor Sementara'}
                          {data.type_perizinan === 'p2' && '3-6 jam: Izin Setengah Hari'}
                          {data.type_perizinan === 'p1' && '> 6 jam: Izin Full Day'}
                        </p>
                      </div>
                    </div>
                  </div>
                )}
              <div className="mb-4">
                <label className="block text-sm font-medium text-gray-700 mb-2">
                  Diketahui Oleh (Head/SPV/Manager Divisi) <span className="text-red-500">*</span>
                </label>
                <SearchableSelect
                  name="uid_diketahui"
                  value={data.uid_diketahui}
                  onChange={(e) => setData('uid_diketahui', e.target.value)}
                  options={heads || []}
                  placeholder="Pilih Head/SPV/Manager divisi Anda"
                  error={errors.uid_diketahui}
                />
              </div>

                {/* Keperluan */}
                <div className="mb-6">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Keperluan <span className="text-red-500">*</span>
                  </label>
                  <textarea
                    value={data.keperluan}
                    onChange={(e) => setData('keperluan', e.target.value)}
                    rows="4"
                    placeholder="Jelaskan keperluan izin Anda..."
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 resize-none"
                    required
                  />
                  {errors.keperluan && (
                    <p className="text-red-500 text-xs mt-1">{errors.keperluan}</p>
                  )}
                </div>

                {/* Buttons */}
                <div className="flex justify-end gap-3">
                  <button
                    type="button"
                    onClick={() => {
                      reset();
                      setIsCreateModalOpen(false);
                    }}
                    className="px-6 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={processing}
                    className="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50"
                  >
                    {processing ? 'Mengajukan...' : 'Ajukan Izin'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}

      {/* Modal Edit */}
      {isEditModalOpen && editingIzin && (
        <div style={{padding:"0px",margin:'0px'}} className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
          <div className="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
            <div className="p-6">
              <div className="flex justify-between items-center mb-4">
                <h2 className="text-xl font-bold text-gray-800">Edit Pengajuan Izin</h2>
                <button
                  onClick={() => setIsEditModalOpen(false)}
                  className="text-gray-400 hover:text-gray-600"
                >
                  <XCircle className="w-6 h-6" />
                </button>
              </div>

              <form onSubmit={handleEditSubmit}>
                {/* Type Perizinan */}
                <div className="mb-4">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Tipe Perizinan <span className="text-red-500">*</span>
                  </label>
                  <select
                    value={editData.type_perizinan}
                    onChange={(e) => {
                      const newType = e.target.value;
                      setEditData({
                        ...editData,
                        type_perizinan: newType,
                        jam_keluar: newType === 'p1' ? '' : editData.jam_keluar,
                        jam_kembali: newType === 'p1' ? '' : editData.jam_kembali
                      });
                    }}
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    required
                  >
                    <option value="p1">Izin Full Day (P1)</option>
                    <option value="p2">Izin Setengah Hari (P2)</option>
                    <option value="p3">Izin Keluar Kantor Sementara (P3)</option>
                  </select>
                  {editErrors.type_perizinan && (
                    <p className="text-red-500 text-xs mt-1">{editErrors.type_perizinan}</p>
                  )}
                </div>

                {/* Tanggal */}
                <div className="mb-4">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Tanggal <span className="text-red-500">*</span>
                  </label>
                  <input
                    type="date"
                    value={editData.tanggal}
                    onChange={(e) => setEditData('tanggal', e.target.value)}
                    min={new Date().toISOString().split('T')[0]}
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                    required
                  />
                  {editErrors.tanggal && (
                    <p className="text-red-500 text-xs mt-1">{editErrors.tanggal}</p>
                  )}
                </div>

                {/* Jam Keluar & Kembali */}
                {(editData.type_perizinan === 'p2' || editData.type_perizinan === 'p3') && (
                  <div className="grid grid-cols-2 gap-4 mb-4">
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-2">
                        Jam Keluar <span className="text-red-500">*</span>
                      </label>
                      <input
                        type="time"
                        value={editData.jam_keluar}
                        onChange={(e) => setEditData('jam_keluar', e.target.value)}
                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                        required
                      />
                    </div>
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-2">
                        Jam Kembali <span className="text-red-500">*</span>
                      </label>
                      <input
                        type="time"
                        value={editData.jam_kembali}
                        onChange={(e) => setEditData('jam_kembali', e.target.value)}
                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500"
                        required
                      />
                    </div>
                  </div>
                )}

                <div className="mb-4">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Diketahui Oleh (Head/SPV/Manager Divisi) <span className="text-red-500">*</span>
                  </label>
                  <SearchableSelect
                    name="uid_diketahui"
                    value={editData.uid_diketahui}
                    onChange={(e) => setEditData('uid_diketahui', e.target.value)}
                    options={heads || []}
                    placeholder="Pilih Head/SPV/Manager divisi Anda"
                    error={editErrors.uid_diketahui}
                  />
                </div>
                {/* Keperluan */}
                <div className="mb-6">
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Keperluan <span className="text-red-500">*</span>
                  </label>
                  <textarea
                    value={editData.keperluan}
                    onChange={(e) => setEditData('keperluan', e.target.value)}
                    rows="4"
                    placeholder="Jelaskan keperluan izin Anda..."
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 resize-none"
                    required
                  />
                  {editErrors.keperluan && (
                    <p className="text-red-500 text-xs mt-1">{editErrors.keperluan}</p>
                  )}
                </div>

                {/* Buttons */}
                <div className="flex justify-end gap-3">
                  <button
                    type="button"
                    onClick={() => setIsEditModalOpen(false)}
                    className="px-6 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50"
                  >
                    Batal
                  </button>
                  <button
                    type="submit"
                    disabled={editProcessing}
                    className="px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:opacity-50"
                  >
                    {editProcessing ? 'Menyimpan...' : 'Simpan Perubahan'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      )}
<div className="">
  {/* Header dengan Button Pengajuan */}
  <div className="mb-6 flex justify-between items-center">
    <div>
      <h1 className="text-2xl font-bold text-gray-800">Tracking Pengajuan Izin</h1>
      <p className="text-gray-600 mt-1">Pantau status pengajuan izin Anda</p>
    </div>
    <button
      onClick={() => setIsCreateModalOpen(true)}
      className="flex items-center gap-2 px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors shadow-md hover:shadow-lg"
    >
      <Plus className="w-5 h-5" />
      Ajukan Izin Baru
    </button>
  </div>

  {/* TAMBAHAN BARU: Tab Navigation */}
  {/* Tab Navigation */}
<div className="mb-6 border-b border-gray-200">
  <nav className="flex gap-4">
    <button
      onClick={() => setActiveTab('my-izin')}
      className={`px-6 py-3 font-semibold border-b-2 transition-colors ${
        activeTab === 'my-izin'
          ? 'border-blue-600 text-blue-600'
          : 'border-transparent text-gray-500 hover:text-gray-700'
      }`}
    >
      <span className="flex items-center gap-2">
        <FileText className="w-5 h-5" />
        Pengajuan Saya
      </span>
    </button>
    
    {/* Tampilkan tab approval selalu, tapi beri badge jika ada pending */}
    <button
      onClick={() => setActiveTab('approval')}
      className={`px-6 py-3 font-semibold border-b-2 transition-colors relative ${
        activeTab === 'approval'
          ? 'border-blue-600 text-blue-600'
          : 'border-transparent text-gray-500 hover:text-gray-700'
      }`}
    >
      <span className="flex items-center gap-2">
        <UserCheck className="w-5 h-5" />
        Perlu Persetujuan
        {pendingApprovals && pendingApprovals.length > 0 && (
          <span className="ml-1 px-2 py-0.5 text-xs bg-red-500 text-white rounded-full">
            {pendingApprovals.length}
          </span>
        )}
      </span>
    </button>
  </nav>
</div>

  {activeTab === 'my-izin' ? (
      <div className="bg-white rounded-lg shadow-md">
          {perizinans && perizinans.data && perizinans.data.length > 0 ? (
            <div className="divide-y divide-gray-200">
              {perizinans.data.map((izin) => (
                <div key={izin.id} className="p-6 hover:bg-gray-50 transition-colors">
                  <div className="flex items-start justify-between mb-4">
                    <div className="flex-1">
                      <div className="flex items-center gap-3 mb-3">
                        {getStatusIcon(izin.status)}
                        <h3 className="text-xl font-bold text-gray-800">
                          {getTypeLabel(izin.type_perizinan)}
                        </h3>
                        <span className={`px-4 py-1.5 rounded-full text-sm font-semibold ${getStatusBadge(izin.status)}`}>
                          {izin.status}
                        </span>
                      </div>
                      
                      {/* Info Dasar */}
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div className="space-y-3">
                          <div className="flex items-start gap-2">
                            <span className="font-semibold text-gray-700 min-w-[120px]">Tanggal:</span>
                            <span className="text-gray-600">{formatDate(izin.tanggal)}</span>
                          </div>
                          <div className="flex items-start gap-2">
                            <span className="font-semibold text-gray-700 min-w-[120px]">Diketahui:</span>
                            <span className="text-gray-600">{izin.diketahui_oleh?.name || '-'}</span>
                          </div>
                          <div className="flex items-start gap-2">
                            <span className="font-semibold text-gray-700 min-w-[120px]">Keperluan:</span>
                            <span className="text-gray-600">{izin.keperluan}</span>
                          </div>
                        </div>

                        <div className="space-y-3">
                          {izin.jam_keluar !== '00:00' && izin.jam_kembali !== '00:00' && (
                            <div className="flex items-start gap-2">
                              <span className="font-semibold text-gray-700 min-w-[120px]">Waktu:</span>
                              <span className="text-gray-600">{izin.jam_keluar} - {izin.jam_kembali}</span>
                            </div>
                          )}
                          
                          {izin.disetujui_oleh && (
                            <div className="flex items-start gap-2">
                              <span className="font-semibold text-gray-700 min-w-[120px]">Disetujui:</span>
                              <span className="text-gray-600">{izin.disetujui_oleh.name}</span>
                            </div>
                          )}
                        </div>
                      </div>

                      {/* Status Detail Section */}
                      <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        {/* Status Diketahui */}
                        <div className="border rounded-lg p-4 bg-gray-50">
                          <div className="flex items-center gap-2 mb-2">
                            <span className="font-semibold text-gray-700">Status Diketahui (Head):</span>
                          </div>
                          {izin.status_diketahui ? (
                            <div className="flex items-center gap-2">
                              {izin.status_diketahui === 'Disetujui' ? (
                                <CheckCircle className="w-5 h-5 text-green-500" />
                              ) : (
                                <XCircle className="w-5 h-5 text-red-500" />
                              )}
                              <span className={`px-3 py-1 rounded-full text-xs font-semibold ${
                                izin.status_diketahui === 'Disetujui' 
                                  ? 'bg-green-100 text-green-800' 
                                  : 'bg-red-100 text-red-800'
                              }`}>
                                {izin.status_diketahui}
                              </span>
                            </div>
                          ) : (
                            <div className="flex items-center gap-2">
                              <Clock className="w-5 h-5 text-yellow-500" />
                              <span className="px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800">
                                Menunggu Persetujuan
                              </span>
                            </div>
                          )}
                        </div>

                        {/* Status Disetujui */}
                        <div className="border rounded-lg p-4 bg-gray-50">
                          <div className="flex items-center gap-2 mb-2">
                            <span className="font-semibold text-gray-700">Status Disetujui (HRD):</span>
                          </div>
                          {izin.status_disetujui ? (
                            <div className="flex items-center gap-2">
                              {izin.status_disetujui === 'Disetujui' ? (
                                <CheckCircle className="w-5 h-5 text-green-500" />
                              ) : (
                                <XCircle className="w-5 h-5 text-red-500" />
                              )}
                              <span className={`px-3 py-1 rounded-full text-xs font-semibold ${
                                izin.status_disetujui === 'Disetujui' 
                                  ? 'bg-green-100 text-green-800' 
                                  : 'bg-red-100 text-red-800'
                              }`}>
                                {izin.status_disetujui}
                              </span>
                            </div>
                          ) : (
                            <div className="flex items-center gap-2">
                              <Clock className="w-5 h-5 text-yellow-500" />
                              <span className="px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800">
                                Menunggu Persetujuan
                              </span>
                            </div>
                          )}
                        </div>
                      </div>
                      
                      {/* Catatan */}
                      {izin.catatan && (
                        <div className="p-4 bg-amber-50 rounded-lg border border-amber-200">
                          <div className="flex items-start gap-2">
                            <AlertCircle className="w-5 h-5 text-amber-600 mt-0.5" />
                            <div className="flex-1">
                              <span className="font-semibold text-amber-800 block mb-1">Catatan:</span>
                              <p className="text-amber-700">{izin.catatan}</p>
                            </div>
                          </div>
                        </div>
                      )}
                    </div>
                  </div>
                  
                  {/* Action Buttons */}
                  <div className="flex flex-wrap gap-3 mt-4 pt-4 border-t border-gray-200">
                    {izin.status === 'Diajukan' && (
                      <>
                        <button
                          onClick={() => handleEdit(izin)}
                          className="flex-1 min-w-[140px] px-6 py-3 text-sm font-semibold text-blue-600 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors border border-blue-200"
                        >
                          <span className="flex items-center justify-center gap-2">
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            Edit
                          </span>
                        </button>
                        <button
                          onClick={() => handleDelete(izin.id)}
                          className="flex-1 min-w-[140px] px-6 py-3 text-sm font-semibold text-red-600 bg-red-50 hover:bg-red-100 rounded-lg transition-colors border border-red-200"
                        >
                          <span className="flex items-center justify-center gap-2">
                            <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M6 18L18 6M6 6l12 12" />
                            </svg>
                            Batalkan
                          </span>
                        </button>
                      </>
                    )}
                    <button
                      onClick={() => handlePrint(izin)}
                      className="flex-1 min-w-[140px] px-6 py-3 text-sm font-semibold text-green-600 bg-green-50 hover:bg-green-100 rounded-lg transition-colors border border-green-200"
                    >
                      <span className="flex items-center justify-center gap-2">
                        <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                        </svg>
                        Print Dokumen
                      </span>
                    </button>
                  </div>
                </div>
              ))}
            </div>
          ) : (
            <div className="p-12 text-center">
              <FileText className="w-16 h-16 mx-auto text-gray-300 mb-4" />
              <h3 className="text-lg font-medium text-gray-900 mb-2">Belum Ada Pengajuan</h3>
              <p className="text-gray-500 mb-4">Anda belum memiliki pengajuan izin</p>
              <button
                onClick={() => setIsCreateModalOpen(true)}
                className="inline-flex items-center gap-2 px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors"
              >
                <Plus className="w-5 h-5" />
                Ajukan Izin Sekarang
              </button>
            </div>
          )}
        </div>
  ) : (
    <div className="bg-white rounded-lg shadow-md">
      {pendingApprovals && pendingApprovals.length > 0 ? (
        <div className="divide-y divide-gray-200">
          {pendingApprovals.map((izin) => (
            <div key={izin.id} className="p-6 hover:bg-gray-50 transition-colors">
              <div className="flex items-start justify-between mb-4">
                <div className="flex-1">
                  <div className="flex items-center gap-3 mb-3">
                    <Clock className="w-5 h-5 text-yellow-500" />
                    <h3 className="text-xl font-bold text-gray-800">
                      {getTypeLabel(izin.type_perizinan)}
                    </h3>
                    <span className="px-4 py-1.5 rounded-full text-sm font-semibold bg-yellow-100 text-yellow-800">
                      Menunggu Persetujuan Anda
                    </span>
                  </div>
                  
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div className="space-y-3">
                      <div className="flex items-start gap-2">
                        <span className="font-semibold text-gray-700 min-w-[120px]">Dari:</span>
                        <span className="text-gray-600">{izin.user.name} - {izin.user.jabatan}</span>
                      </div>
                      <div className="flex items-start gap-2">
                        <span className="font-semibold text-gray-700 min-w-[120px]">Tanggal:</span>
                        <span className="text-gray-600">{formatDate(izin.tanggal)}</span>
                      </div>
                      {izin.jam_keluar !== '00:00' && izin.jam_kembali !== '00:00' && (
                        <div className="flex items-start gap-2">
                          <span className="font-semibold text-gray-700 min-w-[120px]">Waktu:</span>
                          <span className="text-gray-600">{izin.jam_keluar} - {izin.jam_kembali}</span>
                        </div>
                      )}
                    </div>
                    <div className="space-y-3">
                      <div className="flex items-start gap-2">
                        <span className="font-semibold text-gray-700 min-w-[120px]">Keperluan:</span>
                        <span className="text-gray-600">{izin.keperluan}</span>
                      </div>
                      <div className="flex items-start gap-2">
                        <span className="font-semibold text-gray-700 min-w-[120px]">Divisi:</span>
                        <span className="text-gray-600">{izin.user.divisi || '-'}</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
              
              <div className="flex gap-3 mt-4 pt-4 border-t border-gray-200">
                <button
                  onClick={() => handleApprovalAction(izin, 'approve')}
                  className="flex-1 px-6 py-3 text-sm font-semibold text-white bg-green-600 hover:bg-green-700 rounded-lg transition-colors"
                >
                  <span className="flex items-center justify-center gap-2">
                    <CheckCircle className="w-5 h-5" />
                    Setujui
                  </span>
                </button>
                <button
                  onClick={() => handleApprovalAction(izin, 'reject')}
                  className="flex-1 px-6 py-3 text-sm font-semibold text-white bg-red-600 hover:bg-red-700 rounded-lg transition-colors"
                >
                  <span className="flex items-center justify-center gap-2">
                    <XCircle className="w-5 h-5" />
                    Tolak
                  </span>
                </button>
              </div>
            </div>
          ))}
        </div>
      ) : (
        <div className="p-12 text-center">
          <UserCheck className="w-16 h-16 mx-auto text-gray-300 mb-4" />
          <h3 className="text-lg font-medium text-gray-900 mb-2">Tidak Ada Perizinan</h3>
          <p className="text-gray-500">Tidak ada perizinan yang perlu persetujuan Anda saat ini</p>
        </div>
      )}
    </div>
  )}
</div>
    
      {/* Modal Approval - TAMBAHAN BARU */}
{isApprovalModalOpen && selectedApproval && (
  <div style={{padding:"0px",margin:'0px'}} className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
    <div className="bg-white rounded-lg shadow-xl max-w-lg w-full">
      <div className="p-6">
        <div className="flex justify-between items-center mb-4">
          <h2 className="text-xl font-bold text-gray-800">
            {approvalAction === 'approve' ? 'Setujui' : 'Tolak'} Perizinan
          </h2>
          <button
            onClick={() => setIsApprovalModalOpen(false)}
            className="text-gray-400 hover:text-gray-600"
          >
            <XCircle className="w-6 h-6" />
          </button>
        </div>

        <div className="mb-4 p-4 bg-gray-50 rounded-lg">
          <div className="space-y-2">
            <div><strong>Nama:</strong> {selectedApproval.user.name}</div>
            <div><strong>Tipe:</strong> {getTypeLabel(selectedApproval.type_perizinan)}</div>
            <div><strong>Tanggal:</strong> {formatDate(selectedApproval.tanggal)}</div>
            <div><strong>Keperluan:</strong> {selectedApproval.keperluan}</div>
          </div>
        </div>

        <div className="mb-6">
          <label className="block text-sm font-medium text-gray-700 mb-2">
            Catatan {approvalAction === 'reject' && <span className="text-red-500">*</span>}
          </label>
          <textarea
            value={catatan}
            onChange={(e) => setCatatan(e.target.value)}
            rows="4"
            placeholder={approvalAction === 'approve' ? 'Catatan (opsional)' : 'Alasan penolakan'}
            className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 resize-none"
            required={approvalAction === 'reject'}
          />
        </div>

        <div className="flex justify-end gap-3">
          <button
            type="button"
            onClick={() => setIsApprovalModalOpen(false)}
            className="px-6 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50"
          >
            Batal
          </button>
          <button
            onClick={submitApproval}
            disabled={approvalAction === 'reject' && !catatan.trim()}
            className={`px-6 py-2 text-white rounded-lg disabled:opacity-50 ${
              approvalAction === 'approve' 
                ? 'bg-green-600 hover:bg-green-700' 
                : 'bg-red-600 hover:bg-red-700'
            }`}
          >
            {approvalAction === 'approve' ? 'Setujui' : 'Tolak'}
          </button>
        </div>
      </div>
    </div>
  </div>
)}
{loadingOverlay && (
  <div style={{margin:"0px", padding:"0px"}} className="fixed inset-0 bg-black bg-opacity-50 z-[99999] flex items-center justify-center">
    <div className="bg-white rounded-2xl p-8 shadow-2xl flex flex-col items-center space-y-4">
      <div className="relative">
        <div className="w-20 h-20 border-4 border-blue-200 rounded-full"></div>
        <div className="w-20 h-20 border-4 border-blue-600 rounded-full border-t-transparent animate-spin absolute top-0 left-0"></div>
      </div>
      <div className="text-center">
        <p className="text-lg font-semibold text-gray-800 mb-1">Loading</p>
        <p className="text-sm text-gray-600">Mohon tunggu sebentar...</p>
      </div>
    </div>
  </div>
)}
    </LayoutTemplate>
  );
}

export default Izin;