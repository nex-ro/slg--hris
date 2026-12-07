import React, { useState, useEffect } from 'react';
import { Calendar, Eye, Plus, Clock, AlertCircle, FileText,Download, User, X, Save, ChevronLeft ,ChevronRight ,CheckCircle, HelpCircle, ChevronDown, ChevronUp, UserCheck, CheckCircle2 } from 'lucide-react';
import LayoutTemplate from "@/Layouts/LayoutTemplate";
import { Head, router } from '@inertiajs/react';
import { toast } from 'react-toastify';
import 'react-toastify/dist/ReactToastify.css';
import { useCutiApprovers } from '../../utils/cutiApprovers';

function UserCuti({ jatahCuti = [], pemakaianCuti = {}, paginationLinks = [] }) {
  const cutiList = pemakaianCuti?.data || [];
  const [selectedCuti, setSelectedCuti] = useState(null);
  const [showModal, setShowModal] = useState(false);
  const [showFormModal, setShowFormModal] = useState(false);
  const [showPetunjuk, setShowPetunjuk] = useState(true);
  const [processing, setProcessing] = useState(false);
  const [formData, setFormData] = useState({
    jatah_cuti_id: '',
    tanggal_mulai: '',
    tanggal_selesai: '',
    cuti_setengah_hari: false,
    alasan: '',
    id_penerima_tugas: '',
    tugas: '',
    diketahui_atasan: '',
  diketahui_hrd: '',
  disetujui: ''
  });

  
  const pilihan = useCutiApprovers(showFormModal, null, setFormData);

  const [loadingOverlay, setLoadingOverlay] = useState(false);
  const handlePageChange = (url) => {
  if (url) {
    setLoadingOverlay(true);
    router.get(url, {}, {
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => {
        setLoadingOverlay(false);
      },
      onError: () => {
        toast.error('Gagal memuat data.', {
          position: "top-right",
          autoClose: 3000,
        });
        setLoadingOverlay(false);
      }
    });
  }
};

// Komponen SearchableSelect untuk mobile-friendly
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
  const dropdownRef = React.useRef(null);
  const searchInputRef = React.useRef(null); // ✅ TAMBAHKAN INI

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
    document.addEventListener('touchstart', handleClickOutside); // ✅ TAMBAHKAN INI
    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('touchstart', handleClickOutside); // ✅ TAMBAHKAN INI
    };
  }, []);

  // ✅ TAMBAHKAN useEffect INI - Auto focus search input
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

  // ✅ UBAH handleToggle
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
        onClick={handleToggle} // ✅ UBAH dari arrow function inline
        disabled={disabled}
        className={`w-full px-4 py-2 border rounded-lg text-left flex items-center justify-between focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-all ${
          disabled ? 'bg-gray-100 cursor-not-allowed' : 'bg-white hover:bg-gray-50 active:bg-gray-100' // ✅ TAMBAHKAN active:bg-gray-100
        } ${error ? 'border-red-500' : 'border-gray-300'}`}
      >
        <span className={`truncate ${selectedOption ? 'text-gray-900' : 'text-gray-500'}`}> {/* ✅ TAMBAHKAN truncate */}
          {selectedOption 
            ? `${selectedOption[displayKey]}${selectedOption.jabatan ? ` - ${selectedOption.jabatan}` : ''}` 
            : placeholder}
        </span>
        <ChevronRight className={`w-4 h-4 text-gray-400 transition-transform flex-shrink-0 ml-2 ${isOpen ? 'rotate-90' : ''}`} /> {/* ✅ TAMBAHKAN flex-shrink-0 ml-2 */}
      </button>

      {isOpen && (
        <div className="absolute z-50 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-xl overflow-hidden"> {/* ✅ UBAH shadow-lg ke shadow-xl */}
          {/* ✅ UBAH bagian input search */}
          <div className="sticky top-0 z-10 bg-white p-3 border-b border-gray-200"> {/* ✅ TAMBAHKAN sticky top-0 z-10, ubah p-2 ke p-3 */}
            <div className="relative"> {/* ✅ TAMBAHKAN wrapper div */}
              <input
                ref={searchInputRef} // ✅ TAMBAHKAN ref
                type="text"
                value={searchTerm}
                onChange={(e) => setSearchTerm(e.target.value)}
                placeholder="Cari nama, jabatan, atau divisi..."
                className="w-full pl-3 pr-3 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-sm transition-all" // ✅ UBAH class, tambahkan pr-3 py-2.5 focus:border-blue-500
                onClick={(e) => e.stopPropagation()} // ✅ TAMBAHKAN INI
                autoComplete="off" // ✅ TAMBAHKAN INI
              />
              {searchTerm && ( // ✅ TAMBAHKAN tombol clear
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
            {searchTerm && ( // ✅ TAMBAHKAN info hasil pencarian
              <p className="text-xs text-gray-500 mt-1">
                Ditemukan {filteredOptions.length} hasil
              </p>
            )}
          </div>
          
          {/* ✅ UBAH bagian daftar opsi */}
          <div className="overflow-y-auto max-h-60" style={{ maxHeight: '240px' }}> {/* ✅ UBAH max-h-48 ke max-h-60, tambahkan inline style */}
            {filteredOptions.length > 0 ? (
              filteredOptions.map((option) => (
                <button
                  key={option[valueKey]}
                  type="button"
                  onClick={() => handleSelect(option[valueKey])}
                  className={`w-full px-4 py-3 text-left hover:bg-blue-50 active:bg-blue-100 transition-colors border-b border-gray-100 last:border-b-0 ${ // ✅ UBAH py-2 ke py-3, tambahkan active:bg-blue-100, border-b, last:border-b-0
                    value === option[valueKey] ? 'bg-blue-50 text-blue-700' : 'text-gray-900' // ✅ UBAH bg-blue-100 ke bg-blue-50, hapus font-medium
                  }`}
                >
                  <div className={`text-sm font-medium ${value === option[valueKey] ? 'text-blue-700' : 'text-gray-900'}`}> {/* ✅ TAMBAHKAN conditional color */}
                    {option[displayKey]}
                  </div>
                  {(option.jabatan || option.divisi) && ( // ✅ UBAH kondisi
                    <div className="text-xs text-gray-600 mt-0.5"> {/* ✅ TAMBAHKAN mt-0.5 */}
                      {option.jabatan}
                      {option.divisi && ` • ${option.divisi}`}
                    </div>
                  )}
                </button>
              ))
            ) : (
              // ✅ UBAH bagian tidak ada hasil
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
        <p className="text-red-500 text-xs mt-1.5 flex items-center gap-1"> {/* ✅ UBAH text-sm ke text-xs, mt-1 ke mt-1.5, tambahkan flex */}
          <AlertCircle className="w-3 h-3" /> {/* ✅ TAMBAHKAN icon */}
          {error}
        </p>
      )}
    </div>
  );
};
  const MAX_PINJAM_HARI = 4;
  // Pegawai di bawah 1 tahun: server mengirim sisa dari batas 4 hari
  const batasPinjam = (jatah) => jatah?.batas_pinjam ?? MAX_PINJAM_HARI;

  const [errors, setErrors] = useState({});

const openFormModal = () => {
  // Cari periode aktif
  const periodeAktif = jatahCuti.find(j => j.is_current === true);
  // Pegawai di bawah 1 tahun belum punya jatah berjalan: langsung arahkan ke jatah pinjaman
  const pinjaman = jatahCuti.find(j => j.is_borrowable && j.batas_pinjam > 0);
  
  setFormData({
    jatah_cuti_id: periodeAktif?.id || pinjaman?.id || '',
    tanggal_mulai: '',
    tanggal_selesai: '',
    cuti_setengah_hari: false,
    alasan: '',
    id_penerima_tugas: '',
    tugas: '',
    diketahui_atasan: '',
    diketahui_hrd: '',
    disetujui: ''
  });
  setErrors({});
  setShowFormModal(true);
};
const formatHari = (hari) => {
  return Number(hari) % 1 === 0 ? Math.floor(hari) : Number(hari);
};


  const closeFormModal = () => {
    setShowFormModal(false);
    setFormData({
      jatah_cuti_id: '',
      tanggal_mulai: '',
      tanggal_selesai: '',
      cuti_setengah_hari: false,
      alasan: '',
      id_penerima_tugas: '',
      tugas: '',
    diketahui_atasan: '',
    diketahui_hrd: '',
    disetujui: ''
    });
    setErrors({});
  };


  const handleInputChange = (e) => {
    const { name, value, type, checked } = e.target;
    setFormData({
      ...formData,
      [name]: type === 'checkbox' ? checked : value
    });

    // Auto set tanggal_selesai jika setengah hari
    if (name === 'cuti_setengah_hari' && checked) {
      setFormData({
        ...formData,
        cuti_setengah_hari: true,
        tanggal_selesai: formData.tanggal_mulai
      });
    }
    
    // Clear error saat user mengetik
    if (errors[name]) {
      setErrors({ ...errors, [name]: null });
    }
  };

  const calculateWorkDays = (startDate, endDate) => {
    if (!startDate || !endDate) return 0;
    
    const start = new Date(startDate);
    const end = new Date(endDate);
    let workDays = 0;
    
    let current = new Date(start);
    while (current <= end) {
      const dayOfWeek = current.getDay();
      // 0 = Minggu, 6 = Sabtu
      if (dayOfWeek !== 0 && dayOfWeek !== 6) {
        workDays++;
      }
      current.setDate(current.getDate() + 1);
    }
    
    return formData.cuti_setengah_hari ? 0.5 : workDays;
  };

  const workDays = calculateWorkDays(formData.tanggal_mulai, formData.tanggal_selesai);
  const selectedJatah = jatahCuti.find(j => j.id === parseInt(formData.jatah_cuti_id));

  const handleSubmit = (e) => {
  e.preventDefault();
  
  if (!formData.diketahui_atasan && !formData.diketahui_hrd && !formData.disetujui) {
    toast.error('Minimal pilih satu jalur persetujuan (Atasan, HRD, atau Pimpinan)', {
      position: "top-right",
      autoClose: 3000,
    });
    setErrors({
      error: 'Minimal pilih satu jalur persetujuan (Atasan, HRD, atau Pimpinan)'
    });
    return;
  }

  // Validasi pinjaman periode depan
  const selectedJatah = jatahCuti.find(j => j.id === parseInt(formData.jatah_cuti_id));
  if (selectedJatah && !selectedJatah.is_current && selectedJatah.is_borrowable) {
    if (workDays > batasPinjam(selectedJatah)) {
      toast.error(`Maksimal peminjaman cuti dari periode depan adalah ${batasPinjam(selectedJatah)} hari`, {
        position: "top-right",
        autoClose: 3000,
      });
      setErrors({
        error: `Maksimal peminjaman cuti dari periode depan adalah ${batasPinjam(selectedJatah)} hari`
      });
      return;
    }
  }

  setProcessing(true);
  setLoadingOverlay(true);
  
  router.post('/cuti/store', formData, {
    onSuccess: () => {
      toast.success('Pengajuan cuti berhasil diajukan!', {
        position: "top-right",
        autoClose: 3000,
      });
      closeFormModal();
      setProcessing(false);
      setLoadingOverlay(false);
    },
    onError: (errors) => {
      console.error(errors);
      toast.error(errors.error || 'Gagal mengajukan cuti. Periksa kembali form Anda.', {
        position: "top-right",
        autoClose: 4000,
      });
      setErrors(errors);
      setProcessing(false);
      setLoadingOverlay(false);
    }
  });
};

    const getStatusBadge = (status) => {
    const statusConfig = {
      'diproses': { bg: 'bg-yellow-100', text: 'text-yellow-800', label: 'Menunggu' },
      'disetujui': { bg: 'bg-green-100', text: 'text-green-800', label: 'Disetujui' },
      'ditolak': { bg: 'bg-red-100', text: 'text-red-800', label: 'Ditolak' }
    };
    const config = statusConfig[status] || statusConfig['diproses'];
    return (
      <span className={`px-3 py-1 rounded-full text-xs font-semibold ${config.bg} ${config.text}`}>
        {config.label}
      </span>
    );
  };

  const getApprovalStatus = (approverUser, approvalStatus) => {
    if (!approverUser || approverUser === null) {
      return 'diproses';
    }
    if (!approvalStatus || approvalStatus === null) {
      return 'diproses';
    }

    return approvalStatus;
  };

  const formatDate = (date) => {
    if (!date) return '-';
    return new Date(date).toLocaleDateString('id-ID', { 
      day: '2-digit', 
      month: 'long', 
      year: 'numeric' 
    });
  };

  return (
    <LayoutTemplate>
      <Head title="Izin Cuti" />

      <div className="p-6 max-w-7xl mx-auto space-y-6">

        {/* Banner Panduan / Tata Cara Melakukan Izin Cuti */}
        <div className="bg-gradient-to-r from-blue-50 via-indigo-50 to-white rounded-xl border border-blue-200 shadow-sm overflow-hidden transition-all">
          <div 
            onClick={() => setShowPetunjuk(!showPetunjuk)}
            className="px-6 py-4 flex items-center justify-between cursor-pointer hover:bg-blue-100/40 transition-colors select-none"
          >
            <div className="flex items-center gap-3">
              <div className="w-9 h-9 rounded-lg bg-blue-600 text-white flex items-center justify-center shadow-sm">
                <HelpCircle className="w-5 h-5" />
              </div>
              <div>
                <h3 className="text-base font-bold text-gray-900">Tata Cara Pengajuan Izin Cuti</h3>
                <p className="text-xs text-gray-600">Pelajari alur dan langkah-langkah pengajuan cuti tahunan pegawai</p>
              </div>
            </div>
            <button 
              type="button" 
              className="flex items-center gap-1.5 text-xs font-semibold text-blue-700 bg-white border border-blue-200 px-3 py-1.5 rounded-lg hover:bg-blue-50 transition-colors"
            >
              <span>{showPetunjuk ? 'Sembunyikan' : 'Lihat Panduan'}</span>
              {showPetunjuk ? <ChevronUp className="w-4 h-4" /> : <ChevronDown className="w-4 h-4" />}
            </button>
          </div>

          {showPetunjuk && (
            <div className="px-6 pb-6 pt-2 border-t border-blue-100">
              <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mt-3">
                <div className="p-4 bg-white rounded-xl border border-blue-100 shadow-sm flex flex-col justify-between">
                  <div>
                    <div className="flex items-center gap-2 mb-2">
                      <span className="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center">1</span>
                      <h4 className="text-sm font-bold text-gray-800">Cek Sisa Cuti</h4>
                    </div>
                    <p className="text-xs text-gray-600 leading-relaxed">
                      Pastikan Anda memiliki <strong>Sisa Cuti (tersedia)</strong> yang cukup pada tabel Informasi Jatah Cuti di bawah sebelum mengajukan.
                    </p>
                  </div>
                  <div className="mt-3 pt-2 border-t border-gray-100 text-[11px] text-blue-600 font-medium">
                    ✓ Cuti bersama & pending otomatis dipotong
                  </div>
                </div>

                <div className="p-4 bg-white rounded-xl border border-blue-100 shadow-sm flex flex-col justify-between">
                  <div>
                    <div className="flex items-center gap-2 mb-2">
                      <span className="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center">2</span>
                      <h4 className="text-sm font-bold text-gray-800">Isi Form Pengajuan</h4>
                    </div>
                    <p className="text-xs text-gray-600 leading-relaxed">
                      Klik tombol <strong>"Ajukan Cuti Baru"</strong>, pilih tanggal mulai & selesai (atau cuti setengah hari), serta tuliskan alasan cuti.
                    </p>
                  </div>
                  <div className="mt-3 pt-2 border-t border-gray-100 text-[11px] text-blue-600 font-medium">
                    ✓ Hari libur/weekend tidak dihitung
                  </div>
                </div>

                <div className="p-4 bg-white rounded-xl border border-blue-100 shadow-sm flex flex-col justify-between">
                  <div>
                    <div className="flex items-center gap-2 mb-2">
                      <span className="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center">3</span>
                      <h4 className="text-sm font-bold text-gray-800">Delegasi Tugas</h4>
                    </div>
                    <p className="text-xs text-gray-600 leading-relaxed">
                      Pilih rekan kerja yang akan menerima limpahan tugas beserta rincian pekerjaan yang dialihkan selama Anda cuti.
                    </p>
                  </div>
                  <div className="mt-3 pt-2 border-t border-gray-100 text-[11px] text-blue-600 font-medium">
                    ✓ Menjaga kelancaran operasional
                  </div>
                </div>

                <div className="p-4 bg-white rounded-xl border border-blue-100 shadow-sm flex flex-col justify-between">
                  <div>
                    <div className="flex items-center gap-2 mb-2">
                      <span className="w-6 h-6 rounded-full bg-blue-600 text-white text-xs font-bold flex items-center justify-center">4</span>
                      <h4 className="text-sm font-bold text-gray-800">Alur Persetujuan</h4>
                    </div>
                    <p className="text-xs text-gray-600 leading-relaxed">
                      Pilih Atasan, HRD, dan Approver Final (Direksi/Pimpinan). Pantau status persetujuan pada tabel Riwayat Pengajuan.
                    </p>
                  </div>
                  <div className="mt-3 pt-2 border-t border-gray-100 text-[11px] text-emerald-600 font-medium flex items-center gap-1">
                    <CheckCircle2 className="w-3.5 h-3.5" />
                    <span>Dapat download PDF formulir jika disetujui</span>
                  </div>
                </div>
              </div>
            </div>
          )}
        </div>

        <div className="mb-8">
  {jatahCuti.length > 0 && jatahCuti[0] && (
    <div className="bg-white rounded-lg shadow-md overflow-hidden">
      <div className="px-6 py-4 bg-blue-600 text-white">
        <h2 className="text-xl font-semibold">Informasi Jatah Cuti</h2>
      </div>
      <div className="p-6">
        <table className="w-full">
         <tbody className="divide-y divide-gray-200">
  <tr>
    <td className="py-2 text-sm text-gray-700 w-1/3">Tahun ke</td>
    <td className="py-2 text-sm text-gray-900 font-medium">: {jatahCuti[0].tahun_ke ?? '1'}</td>
  </tr>
  
  <tr>
    <td className="py-2 text-sm text-gray-700">TMK</td>
    <td className="py-2 text-sm text-gray-900 font-medium">
      : {jatahCuti[0].tmk ? new Date(jatahCuti[0].tmk).toLocaleDateString('id-ID', { 
          day: '2-digit', 
          month: '2-digit', 
          year: 'numeric' 
        }) : '-'}
      {jatahCuti[0].tmk && (
        <span className="text-gray-600 ml-2">
          ({(() => {
            const years = jatahCuti[0].masa_kerja_tahun || 0;
            const months = jatahCuti[0].masa_kerja_bulan || 0;
            const days = Math.round(jatahCuti[0].masa_kerja_hari || 0);
          
            let result = [];
          
            if (years > 0) result.push(`${years} tahun`);
            if (months > 0) result.push(`${months} bulan`);
            if (days > 0 || result.length === 0) result.push(`${days} hari`);
          
            return result.join(' ');
          })()})
        </span>
      )}
    </td>
  </tr>

  <tr>
    <td className="py-2 text-sm text-gray-700">Hak cuti sebenarnya</td>
    <td className="py-2 text-sm text-gray-900 font-medium">
      : {formatHari(jatahCuti[0].jumlah_cuti)} hari
    </td>
  </tr>
  
  {Number(jatahCuti[0].tahun_ke) > 0 && (
    <tr>
      <td className="py-2 text-sm text-gray-700">Dipinjam untuk tahun ke {Number(jatahCuti[0].tahun_ke) - 1}</td>
      <td className="py-2 text-sm text-gray-900 font-medium">: {formatHari(jatahCuti[0].dipinjam_sebelumnya) || '0'} hari</td>
    </tr>
  )}
  
  <tr>
    <td className="py-2 text-sm text-gray-700">Dapat dipinjam cuti tahun ke {Number(jatahCuti[0].tahun_ke) + 1}
</td>
    <td className="py-2 text-sm text-gray-900 font-medium">
      : {formatHari(jatahCuti[1]?.batas_pinjam ?? jatahCuti[1]?.sisa_cuti ?? 0)} hari
    </td>
  </tr>
  
  <tr>
    <td className="py-2 text-sm text-gray-700">Cuti bersama</td>
    <td className="py-2 text-sm text-gray-900 font-medium">
      : {formatHari(jatahCuti[0].cuti_bersama) || '0'} hari
    </td>
  </tr>
  {/* ✅ TAMPILKAN: Cuti yang sudah disetujui saja (tidak termasuk reserved) */}
  <tr>
    <td className="py-2 text-sm text-gray-700">Telah terpakai</td>
    <td className="py-2 text-sm text-gray-900 font-medium">
      : {formatHari(jatahCuti[0].cuti_dipakai) || '0'} hari
    </td>
  </tr>
  
  {/* ✅ TAMPILKAN: Cuti yang sedang menunggu approval */}
  <tr>
    <td className="py-2 text-sm text-gray-700">Sedang diproses (menunggu approval)</td>
    <td className="py-2 text-sm text-orange-600 font-medium">
      : {formatHari(jatahCuti[0].cuti_reserved || 0)} hari
    </td>
  </tr>
  
  {/* ✅ SISA CUTI: Sudah dikurangi reserved dari backend */}
  <tr className="bg-blue-50">
    <td className="py-2 text-sm font-semibold text-gray-900">Sisa cuti (tersedia)</td>
    <td className="py-2 text-sm font-bold text-blue-600">
      : {formatHari(jatahCuti[0].sisa_cuti)} hari
    </td>
  </tr>
  
  <tr>
    <td className="py-2 text-sm text-gray-700">Detail pemakaian</td>
    <td className="py-2 text-sm text-gray-900 font-medium">
      :
      {pemakaianCuti?.data && pemakaianCuti.data.filter(c => 
        c.status_final === 'disetujui' && 
        c.jatah_cuti?.tahun_ke === jatahCuti[0].tahun_ke
      ).length > 0 ? (
        <span className="ml-2 text-[13px] text-gray-900">
          {pemakaianCuti.data
            .filter(c => 
              c.status_final === 'disetujui' && 
              c.jatah_cuti?.tahun_ke === jatahCuti[0].tahun_ke
            )
            .map((cuti, idx) => (
              <span key={idx} className="inline-flex items-center gap-1 mr-2">
                <span className="text-blue-600 text-sm">•</span>
                <span className="font-semibold">{formatHari(cuti.jumlah_hari)}</span>
                <span>hari</span>
                <span>
                  ({formatDate(cuti.tanggal_mulai)}
                  {cuti.tanggal_mulai !== cuti.tanggal_selesai && 
                    ` - ${formatDate(cuti.tanggal_selesai)}`})
                </span>
              </span>
            ))}
        </span>
      ) : (
        <span className="ml-2 text-gray-500 text-xs">Belum ada cuti terpakai</span>
      )}
    </td>
  </tr>
</tbody>


        </table>
       
      </div>
    </div>
  )}
</div>
        {/* Riwayat Pengajuan */}
        <div className="bg-white rounded-lg shadow-md overflow-hidden">
          <div className="px-6 py-4 bg-gray-50 border-b border-gray-200 flex items-center justify-between">
            <h2 className="text-xl font-semibold text-gray-800">Riwayat Pengajuan Cuti</h2>
            <button 
              onClick={openFormModal}
              disabled={jatahCuti.length === 0 || jatahCuti.every(j => j.sisa_cuti <= 0)}
              className="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
            >
              <Plus className="w-4 h-4" />
              Ajukan Cuti Baru
            </button>
          </div>
          
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead className="bg-gray-100 border-b border-gray-200">
                <tr>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Tanggal Pengajuan</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Periode Cuti</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Durasi</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Alasan</th>
                  <th className="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                  <th className="px-6 py-3 text-center text-xs font-semibold text-gray-600 uppercase">Aksi</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-gray-200">
                {pemakaianCuti?.data && pemakaianCuti.data.length > 0 ? (
                  pemakaianCuti.data.map((cuti) => (
                    <tr key={cuti.id} className="hover:bg-gray-50 transition-colors">
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        {formatDate(cuti.tanggal_pengajuan)}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                        <div className="flex items-center gap-1">
                          <Calendar className="w-4 h-4 text-gray-400" />
                          <span>
                            {formatDate(cuti.tanggal_mulai)}
                            {cuti.tanggal_mulai !== cuti.tanggal_selesai && 
                              ` - ${formatDate(cuti.tanggal_selesai)}`}
                          </span>
                        </div>
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-sm font-semibold text-blue-600">
                        {formatHari(cuti.jumlah_hari)} hari
                      </td>
                      <td className="px-6 py-4 text-sm text-gray-900 max-w-xs truncate">
                        {cuti.alasan}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap">
                        {getStatusBadge(cuti.status_final)}
                      </td>
                      <td className="px-6 py-4 whitespace-nowrap text-center">
                        <div className="flex items-center justify-center gap-2">
                          <button
                            onClick={() => {
                              setSelectedCuti(cuti);
                              setShowModal(true);
                            }}
                            className="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                            title="Lihat Detail"
                          >
                            <Eye className="w-4 h-4" />
                          </button>
                          <button
                            onClick={() => {
                              window.open(`/cuti/download-pdf/${cuti.id}`, '_blank');
                            }}
                            className="p-2 text-green-600 hover:bg-green-50 rounded-lg transition-colors"
                            title="Download PDF"
                          >
                            <Download className="w-4 h-4" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  ))
                ) : (
                  <tr>
                    <td colSpan="6" className="px-6 py-8 text-center text-gray-500">
                      Belum ada riwayat pengajuan cuti
                    </td>
                  </tr>
                )}
              </tbody>
              
            </table>
             {pemakaianCuti?.data && pemakaianCuti.data.length > 0 && (
  <div className="px-6 py-4 border-t border-gray-200 flex items-center justify-between bg-gray-50">
    <div className="text-sm text-gray-700">
      Menampilkan{' '}
      <span className="font-medium">{pemakaianCuti.from || 0}</span>
      {' '}-{' '}
      <span className="font-medium">{pemakaianCuti.to || 0}</span>
      {' '}dari{' '}
      <span className="font-medium">{pemakaianCuti.total || 0}</span>
      {' '}pengajuan
    </div>
    
    <div className="flex gap-2">
      {paginationLinks && paginationLinks.map((link, index) => {
        if (link.url === null) {
          return (
            <button
              key={index}
              disabled
              className="px-3 py-2 text-sm border border-gray-300 rounded bg-gray-100 text-gray-400 cursor-not-allowed"
            >
              {link.label === '&laquo; Previous' ? (
                <ChevronLeft className="w-4 h-4" />
              ) : link.label === 'Next &raquo;' ? (
                <ChevronRight className="w-4 h-4" />
              ) : (
                <span dangerouslySetInnerHTML={{ __html: link.label }} />
              )}
            </button>
          );
        }

        return (
          <button
            key={index}
            onClick={() => handlePageChange(link.url)}
            className={`px-3 py-2 text-sm border rounded transition-colors ${
              link.active
                ? 'bg-blue-600 text-white border-blue-600 font-semibold'
                : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'
            }`}
          >
            {link.label === '&laquo; Previous' ? (
              <ChevronLeft className="w-4 h-4" />
            ) : link.label === 'Next &raquo;' ? (
              <ChevronRight className="w-4 h-4" />
            ) : (
              <span dangerouslySetInnerHTML={{ __html: link.label }} />
            )}
          </button>
        );
      })}
    </div>
  </div>
)}

          </div>
        </div>

        {/* Modal Form Pengajuan */}
        {showFormModal && (
          <div style={{padding:"0px",margin:'0px'}} className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
              <div className="flex items-center justify-between p-6 border-b border-gray-200 bg-blue-50">
                <div className="flex items-center gap-3">
                  <div className="p-2 bg-blue-600 rounded-lg">
                    <FileText className="w-6 h-6 text-white" />
                  </div>
                  <div>
                    <h3 className="text-xl font-semibold text-gray-800">Ajukan Cuti Baru</h3>
                    <p className="text-sm text-gray-600">Isi form untuk mengajukan cuti</p>
                  </div>
                </div>
                <button
                  onClick={closeFormModal}
                  className="text-gray-400 hover:text-gray-600 transition-colors"
                >
                  <X className="w-6 h-6" />
                </button>
              </div>

              <form onSubmit={handleSubmit} className="p-6 space-y-4">
                {/* Pilih Jatah Cuti */}
<div>
  <label className="block text-sm font-medium text-gray-700 mb-2">
    Pilih Jatah Cuti <span className="text-red-500">*</span>
  </label>
    <select
      name="jatah_cuti_id"
      value={formData.jatah_cuti_id}
      onChange={handleInputChange}
      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
      required
    >
      <option value="">Pilih Periode Cuti</option>
      {jatahCuti
        .filter(j => j.sisa_cuti > 0 && j.is_current) 
        .map((jatah) => (
          <option key={jatah.id} value={jatah.id}>
            Tahun ke-{jatah.tahun_ke} - Jatah Cuti : {formatHari(jatah.sisa_cuti)} hari
          </option>
        ))}
      {jatahCuti
        .filter(j => j.sisa_cuti > 0 && !j.is_current && j.is_borrowable && batasPinjam(j) > 0)
        .map((jatah) => (
          <option key={jatah.id} value={jatah.id}>
            {jatah.batas_pinjam != null
              ? `${jatah.label} - bisa dipinjam ${formatHari(jatah.batas_pinjam)} hari`
              : `${jatah.label} - Sisa: ${formatHari(jatah.sisa_cuti)} hari (Pinjam dari periode depan)`}
          </option>
        ))}
    </select>

  {errors.jatah_cuti_id && (
    <p className="text-red-500 text-sm mt-1">{errors.jatah_cuti_id}</p>
  )}
</div>
                {/* Cuti Setengah Hari */}
                <div className="flex items-center gap-2">
                  <input
                    type="checkbox"
                    name="cuti_setengah_hari"
                    checked={formData.cuti_setengah_hari}
                    onChange={handleInputChange}
                    className="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500"
                  />
                  <label className="text-sm font-medium text-gray-700">
                    Cuti Setengah Hari
                  </label>
                </div>

                {/* Tanggal Mulai & Selesai */}
                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">
                      Tanggal Mulai <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="date"
                      name="tanggal_mulai"
                      value={formData.tanggal_mulai}
                      onChange={(e) => {
                        handleInputChange(e);
                        if (formData.cuti_setengah_hari) {
                          setFormData({
                            ...formData,
                            tanggal_mulai: e.target.value,
                            tanggal_selesai: e.target.value
                          });
                        }
                      }}
                      min={new Date().toISOString().split('T')[0]}
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                      required
                    />
                    {errors.tanggal_mulai && (
                      <p className="text-red-500 text-sm mt-1">{errors.tanggal_mulai}</p>
                    )}
                  </div>
                  <div>
                    <label className="block text-sm font-medium text-gray-700 mb-2">
                      Tanggal Selesai <span className="text-red-500">*</span>
                    </label>
                    <input
                      type="date"
                      name="tanggal_selesai"
                      value={formData.tanggal_selesai}
                      onChange={handleInputChange}
                      min={formData.tanggal_mulai || new Date().toISOString().split('T')[0]}
                      disabled={formData.cuti_setengah_hari}
                      className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent disabled:bg-gray-100"
                      required
                    />
                    {errors.tanggal_selesai && (
                      <p className="text-red-500 text-sm mt-1">{errors.tanggal_selesai}</p>
                    )}
                  </div>
                </div>

                {/* Info Durasi */}
                {workDays > 0 && (
                  <div className="bg-blue-50 border border-blue-200 rounded-lg p-4">
                    <div className="flex items-center justify-between">
                      <div className="flex items-center gap-2">
                        <Clock className="w-5 h-5 text-blue-600" />
                        <span className="text-sm font-medium text-blue-900">Durasi Cuti:</span>
                      </div>
                      <span className="text-lg font-bold text-blue-600">{workDays} hari</span>
                    </div>
                    {selectedJatah && (
                      <div className="mt-2 text-sm text-blue-700">
                        {selectedJatah.batas_pinjam != null ? 'Sisa batas pinjam' : 'Sisa cuti'} setelah pengajuan: {((selectedJatah.batas_pinjam ?? selectedJatah.sisa_cuti) - workDays).toFixed(1)} hari
                      </div>
                    )}
                    {selectedJatah && !selectedJatah.is_current && selectedJatah.is_borrowable && (
                      <div className="mt-2 text-sm text-amber-700 font-medium">
                        ⚠️ Meminjam dari periode depan (Max: {batasPinjam(selectedJatah)} hari)
                      </div>
                    )}
                  </div>
                )}

                {/* Warning jika melebihi sisa */}
                {selectedJatah && workDays > selectedJatah.sisa_cuti && (
                  <div className="bg-red-50 border border-red-200 rounded-lg p-4 flex items-start gap-2">
                    <AlertCircle className="w-5 h-5 text-red-600 mt-0.5" />
                    <div>
                      <p className="text-sm font-medium text-red-900">Durasi melebihi sisa cuti!</p>
                      <p className="text-sm text-red-700">Sisa cuti Anda hanya {selectedJatah.sisa_cuti} hari</p>
                    </div>
                  </div>
                )}

                {/* Alasan */}
                <div>
                  <label className="block text-sm font-medium text-gray-700 mb-2">
                    Alasan Cuti <span className="text-red-500">*</span>
                  </label>
                  <textarea
                    name="alasan"
                    value={formData.alasan}
                    onChange={handleInputChange}
                    rows="3"
                    maxLength="500"
                    placeholder="Jelaskan alasan pengajuan cuti..."
                    className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                    required
                  />
                  <div className="text-xs text-gray-500 mt-1 text-right">
                    {formData.alasan.length}/500 karakter
                  </div>
                  {errors.alasan && (
                    <p className="text-red-500 text-sm mt-1">{errors.alasan}</p>
                  )}
                </div>
                {/* diketahui oleh */}
                <div className="border-t pt-4">
                  <h4 className="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                    <CheckCircle className="w-4 h-4 text-blue-600" />
                    Alur Persetujuan <span className="text-red-500 text-xs">(Minimal pilih 1)</span>
                  </h4>
                  <div className="space-y-3">
                    {/* Diketahui Atasan */}
                    <div className={pilihan.loaded && !pilihan.atasan.length ? 'hidden' : ''}>
                      <label className="block text-sm font-medium text-gray-700 mb-2">
                        Diketahui Atasan (Supervisor/Manager)
                      </label>
                      <SearchableSelect
                        name="diketahui_atasan"
                        value={formData.diketahui_atasan}
                        onChange={handleInputChange}
                        options={pilihan.atasan}
                        placeholder="Pilih Atasan"
                        error={errors.diketahui_atasan}
                      />
                    </div>
                    
                    {/* Diketahui HRD */}
                    <div className={pilihan.loaded && !pilihan.hrd.length ? 'hidden' : ''}>
                      <label className="block text-sm font-medium text-gray-700 mb-2">
                        Diketahui HRD
                      </label>
                      <SearchableSelect
                        name="diketahui_hrd"
                        value={formData.diketahui_hrd}
                        onChange={handleInputChange}
                        options={pilihan.hrd}
                        placeholder="Pilih HRD"
                        error={errors.diketahui_hrd}
                      />
                    </div>
                    {/* Disetujui */}
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-2">
                        Disetujui (Manager/Head/Direksi)
                      </label>
                      <SearchableSelect
                        name="disetujui"
                        value={formData.disetujui}
                        onChange={handleInputChange}
                        options={pilihan.pimpinan}
                        placeholder="Pilih Manager/Head/Direksi"
                        error={errors.disetujui}
                      />
                    </div>
                  </div>
                </div>
                {/* Delegasi Tugas */}
                <div className="border-t pt-4">
                  <h4 className="text-sm font-semibold text-gray-700 mb-3">Delegasi Tugas (Opsional)</h4>
                  
                  <div className="mb-3">
                    <label className="block text-sm font-medium text-gray-700 mb-2">
                      Penerima Tugas
                    </label>
                    <SearchableSelect
                      name="id_penerima_tugas"
                      value={formData.id_penerima_tugas}
                      onChange={handleInputChange}
                      options={pilihan.rekan}
                      placeholder="Pilih Rekan Kerja"
                      error={errors.id_penerima_tugas}
                    />
                  </div>

                  {formData.id_penerima_tugas && (
                    <div>
                      <label className="block text-sm font-medium text-gray-700 mb-2">
                        Deskripsi Tugas
                      </label>
                      <textarea
                        name="tugas"
                        value={formData.tugas}
                        onChange={handleInputChange}
                        rows="3"
                        maxLength="1000"
                        placeholder="Jelaskan tugas yang akan didelegasikan..."
                        className="w-full px-4 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                      />
                      <div className="text-xs text-gray-500 mt-1 text-right">
                        {formData.tugas.length}/1000 karakter
                      </div>
                    </div>
                  )}
                </div>
                
             
                {/* Error Global */}
                {errors.error && (
                  <div className="bg-red-50 border border-red-200 rounded-lg p-4 flex items-start gap-2">
                    <AlertCircle className="w-5 h-5 text-red-600 mt-0.5" />
                    <p className="text-sm text-red-700">{errors.error}</p>
                  </div>
                )}

                {/* Buttons */}
                <div className="flex gap-3 pt-4 border-t">
                  <button
                    type="button"
                    onClick={closeFormModal}
                    className="flex-1 px-4 py-2 text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors"
                  >
                    Batal
                  </button>
                 <button
                    type="submit"
                    disabled={
                      processing || 
                      (selectedJatah && workDays > selectedJatah.sisa_cuti) ||
                      (selectedJatah && !selectedJatah.is_current && selectedJatah.is_borrowable && workDays > batasPinjam(selectedJatah))
                    }
                    className="flex-1 px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
                  >
                    <Save className="w-4 h-4" />
                    {processing ? 'Memproses...' : 'Ajukan Cuti'}
                  </button>

                </div>
              </form>
            </div>
            </div>
        )}

{jatahCuti[0].is_periode_0 && (
  <div className="mt-4 bg-yellow-50 border border-yellow-200 rounded-lg p-4">
    <div className="flex items-start gap-3">
      <AlertCircle className="w-5 h-5 text-yellow-600 mt-0.5" />
      <div>
        <p className="text-sm font-semibold text-yellow-900">
          Belum 1 Tahun - Belum Mendapat Jatah Cuti
        </p>
        <p className="text-sm text-yellow-700 mt-1">
          Jatah 12 hari aktif setelah 1 tahun kerja. Sebelum itu Anda bisa meminjam dari jatah tahun ke-1,
          maksimal 4 hari termasuk cuti bersama (sisa pinjaman: {formatHari(jatahCuti[1]?.batas_pinjam ?? 0)} hari).
        </p>
      </div>
    </div>
  </div>
)}

        {/* Modal Detail */}
        {showModal && selectedCuti && (
          <div style={{padding:"0px",margin:'0px'}} className="fixed inset-0 bg-black bg-opacity-50 flex items-center justify-center z-50 p-4">
            <div className="bg-white rounded-lg shadow-xl max-w-2xl w-full max-h-[90vh] overflow-y-auto">
              <div className="flex items-center justify-between p-6 border-b border-gray-200">
                <h3 className="text-xl font-semibold text-gray-800">Detail Pengajuan Cuti</h3>
                <button
                  onClick={() => setShowModal(false)}
                  className="text-gray-400 hover:text-gray-600 transition-colors"
                >
                  <X className="w-6 h-6" />
                </button>
              </div>

              <div className="p-6 space-y-4">
                <div className="bg-gray-50 rounded-lg p-4">
                  <div className="flex items-center justify-between">
                    <div>
                      <label className="text-sm font-medium text-gray-600">Status</label>
                      <div className="mt-1">{getStatusBadge(selectedCuti.status_final)}</div>
                    </div>
                    <div className="text-right">
                      <label className="text-sm font-medium text-gray-600">Durasi</label>
                      <p className="text-2xl font-bold text-blue-600">{formatHari(selectedCuti.jumlah_hari)} hari</p>
                    </div>
                  </div>
                </div>

                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="text-sm font-medium text-gray-600">Tanggal Pengajuan</label>
                    <p className="text-gray-900">{formatDate(selectedCuti.tanggal_pengajuan)}</p>
                  </div>
                  <div>
                    <label className="text-sm font-medium text-gray-600">Tahun Jatah</label>
                    <p className="text-gray-900">Tahun {selectedCuti.jatah_cuti?.tahun || '-'}</p>
                  </div>
                </div>

                <div className="grid grid-cols-2 gap-4">
                  <div>
                    <label className="text-sm font-medium text-gray-600">Tanggal Mulai</label>
                    <p className="text-gray-900">{formatDate(selectedCuti.tanggal_mulai)}</p>
                  </div>
                  <div>
                    <label className="text-sm font-medium text-gray-600">Tanggal Selesai</label>
                    <p className="text-gray-900">{formatDate(selectedCuti.tanggal_selesai)}</p>
                  </div>
                </div>

                {selectedCuti.cuti_setengah_hari && (
                  <div className="bg-blue-50 border border-blue-200 rounded-lg p-3">
                    <div className="flex items-center gap-2">
                      <Clock className="w-4 h-4 text-blue-600" />
                      <span className="text-sm font-medium text-blue-900">Cuti Setengah Hari</span>
                    </div>
                  </div>
                )}

                <div>
                  <label className="text-sm font-medium text-gray-600">Alasan Cuti</label>
                  <p className="text-gray-900 mt-1 bg-gray-50 p-3 rounded">{selectedCuti.alasan}</p>
                </div>

                {selectedCuti.id_penerima_tugas && (
                  <div className="border-t pt-4">
                    <h4 className="text-sm font-semibold text-gray-700 mb-3">Delegasi Tugas</h4>
                    <div className="bg-amber-50 border border-amber-200 rounded-lg p-3 mb-2">
                      <div className="flex items-center gap-2 mb-1">
                        <User className="w-4 h-4 text-amber-600" />
                        <span className="text-sm font-medium text-amber-900">Penerima Tugas</span>
                      </div>
                      <p className="text-sm text-gray-900 ml-6">
                        {selectedCuti.penerima_tugas?.name || 'N/A'}
                      </p>
                    </div>
                    {selectedCuti.tugas && (
                      <div>
                        <label className="text-sm font-medium text-gray-600">Deskripsi Tugas</label>
                        <p className="text-gray-900 mt-1 bg-gray-50 p-3 rounded text-sm">
                          {selectedCuti.tugas}
                        </p>
                      </div>
                    )}
                  </div>
                )}

                {/* Status Approval */}
                <div className="border-t pt-4">
                  <h4 className="text-sm font-semibold text-gray-700 mb-3">Status Persetujuan</h4>
                  <div className="space-y-3">
                    {/* Atasan - Selalu tampil */}
                    <div className="flex items-center justify-between bg-gray-50 p-3 rounded-lg">
                      <div>
                        <p className="text-sm font-medium text-gray-700">Diketahui Atasan</p>
                        <p className="text-xs text-gray-600">
                          {selectedCuti.diketahui_atasan_user?.name || 'Belum Ditentukan'}
                        </p>
                      </div>
                      {getStatusBadge(getApprovalStatus(
                        selectedCuti.diketahui_atasan_user, 
                        selectedCuti.status_diketahui_atasan
                      ))}
                    </div>
                    
                    {/* HRD - Selalu tampil */}
                    <div className="flex items-center justify-between bg-gray-50 p-3 rounded-lg">
                      <div>
                        <p className="text-sm font-medium text-gray-700">Diketahui HRD</p>
                        <p className="text-xs text-gray-600">
                          {selectedCuti.diketahui_hrd_user?.name || 'Belum Ditentukan'}
                        </p>
                      </div>
                      {getStatusBadge(getApprovalStatus(
                        selectedCuti.diketahui_hrd_user, 
                        selectedCuti.status_diketahui_hrd
                      ))}
                    </div>
                    
                    {/* Pimpinan - Selalu tampil */}
                    <div className="flex items-center justify-between bg-gray-50 p-3 rounded-lg">
                      <div>
                        <p className="text-sm font-medium text-gray-700">Disetujui Pimpinan</p>
                        <p className="text-xs text-gray-600">
                          {selectedCuti.disetujui_user?.name || 'Belum Ditentukan'}
                        </p>
                      </div>
                      {getStatusBadge(getApprovalStatus(
                        selectedCuti.disetujui_user, 
                        selectedCuti.status_disetujui
                      ))}
                    </div>
                  </div>
                </div>
                {selectedCuti.catatan && (
                  <div className="border-t pt-4">
                    <label className="text-sm font-medium text-gray-600">Catatan dari Atasan</label>
                    <p className="text-gray-900 mt-1 bg-yellow-50 p-3 rounded border border-yellow-200">
                      {selectedCuti.catatan}
                    </p>
                  </div>
                )}

              {(selectedCuti.status_diketahui_atasan === 'diproses' || 
  selectedCuti.status_diketahui_hrd === 'diproses' || 
  selectedCuti.status_disetujui === 'diproses') && (
  <div className="bg-yellow-50 border border-yellow-200 rounded-lg p-4 flex items-start gap-2">
    <Clock className="w-5 h-5 text-yellow-600 mt-0.5" />
    <div>
      <p className="text-sm font-medium text-yellow-900">Menunggu Persetujuan</p>
      <p className="text-sm text-yellow-700">
        Pengajuan cuti Anda sedang dalam proses review. 
        Silakan cek status approval di atas untuk melihat progress.
      </p>
    </div>
  </div>
)}

                {selectedCuti.status_final === 'diproses' && (
                  <div className="bg-yellow-50 border border-yellow-200 rounded-lg p-4 flex items-start gap-2">
                    <Clock className="w-5 h-5 text-yellow-600 mt-0.5" />
                    <div>
                      <p className="text-sm font-medium text-yellow-900">Menunggu Persetujuan</p>
                      <p className="text-sm text-yellow-700">Pengajuan cuti Anda sedang dalam proses review oleh HRD</p>
                    </div>
                  </div>
                )}
              </div>
                            <div className="p-6 border-t border-gray-200">
                <button
                  onClick={() => setShowModal(false)}
                  className="w-full px-4 py-2 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-colors font-medium"
                >
                  Tutup
                </button>
              </div>

            </div>
            
          </div>
        )}
      </div>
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

export default UserCuti;