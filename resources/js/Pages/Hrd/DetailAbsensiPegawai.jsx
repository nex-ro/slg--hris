import { useState, useEffect, useMemo } from "react";
import { Head, Link } from '@inertiajs/react';
import { 
  Calendar, 
  Clock, 
  CheckCircle, 
  XCircle, 
  Coffee, 
  Home, 
  Briefcase, 
  ArrowLeft,
  ChevronLeft,
  ChevronRight,
  Building,
  Briefcase as JobIcon,
  Radio,
  FileText
} from "lucide-react";
import LayoutTemplate from "@/Layouts/LayoutTemplate";

function DetailAbsensiPegawai({ targetUser }) {
  const [currentDate, setCurrentDate] = useState(new Date());
  const [absensiData, setAbsensiData] = useState([]);
  const [loading, setLoading] = useState(false);

  const selectedYear = currentDate.getFullYear();
  const selectedMonth = currentDate.getMonth() + 1; // 1-12

  // Ambil data bulanan dari backend
  useEffect(() => {
    if (targetUser?.id && selectedMonth && selectedYear) {
      fetchMonthlyData();
    }
  }, [selectedMonth, selectedYear, targetUser?.id]);

  const fetchMonthlyData = async () => {
    setLoading(true);
    try {
      const queryDate = `${selectedYear}-${String(selectedMonth).padStart(2, '0')}-01`;
      
      const response = await fetch(`/api/kehadiran/by-user?uid=${targetUser.id}&tanggal=${queryDate}`, {
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'include'
      });

      if (response.ok) {
        const data = await response.json();
        
        // Filter data jika ada TMK
        let filtered = data;
        if (targetUser.tmk) {
          const tmkDate = new Date(targetUser.tmk);
          filtered = data.filter(item => {
            const itemDate = new Date(item.tanggal);
            return itemDate >= tmkDate;
          });
        }
        
        setAbsensiData(filtered);
      } else {
        setAbsensiData([]);
      }
    } catch (error) {
      console.error('Error fetching absensi:', error);
      setAbsensiData([]);
    } finally {
      setLoading(false);
    }
  };

  // Navigasi Tahun
  const handlePrevYear = () => {
    setCurrentDate(new Date(selectedYear - 1, currentDate.getMonth(), 1));
  };

  const handleNextYear = () => {
    setCurrentDate(new Date(selectedYear + 1, currentDate.getMonth(), 1));
  };

  const handleSelectMonth = (monthIndex) => {
    setCurrentDate(new Date(selectedYear, monthIndex, 1));
  };

  const handleToday = () => {
    setCurrentDate(new Date());
  };

  // Daftar 12 Bulan (Short labels)
  const monthList = [
    { num: 0, label: 'Jan' },
    { num: 1, label: 'Feb' },
    { num: 2, label: 'Mar' },
    { num: 3, label: 'Apr' },
    { num: 4, label: 'Mei' },
    { num: 5, label: 'Jun' },
    { num: 6, label: 'Jul' },
    { num: 7, label: 'Agu' },
    { num: 8, label: 'Sep' },
    { num: 9, label: 'Okt' },
    { num: 10, label: 'Nov' },
    { num: 11, label: 'Des' }
  ];

  // Statistik Kehadiran
  const stats = useMemo(() => {
    const res = {
      ontime: 0,
      terlambat: 0,
      izin: 0,
      sakit: 0,
      alpha: 0,
      libur: 0,
      cuti: 0,
      dinasLuar: 0,
      wfh: 0
    };

    absensiData.forEach(item => {
      const status = item.status?.toUpperCase();
      if (status === 'HADIR' || status === 'ON TIME') res.ontime++;
      else if (status === 'TERLAMBAT') res.terlambat++;
      else if (status === 'P1' || status === 'P2' || status === 'P3') res.izin++;
      else if (status === 'C1' || status === 'C2') res.cuti++;
      else if (status === 'SAKIT') res.sakit++;
      else if (status === 'ALPHA') res.alpha++;
      else if (status === 'LK' || status === 'LIBUR KERJA') res.libur++;
      else if (status === 'DL') res.dinasLuar++;
      else if (status === 'WFH') res.wfh++;
    });

    return res;
  }, [absensiData]);

  const getStatusBadge = (status) => {
    const statusUpper = status?.toUpperCase();
    
    const statusConfig = {
      'HADIR': { color: "bg-green-100 text-green-800", icon: CheckCircle, text: "On Time" },
      'ON TIME': { color: "bg-green-100 text-green-800", icon: CheckCircle, text: "On Time" },
      'TERLAMBAT': { color: "bg-yellow-100 text-yellow-800", icon: Clock, text: "Terlambat" },
      'SAKIT': { color: "bg-red-400 text-white", icon: Home, text: "Sakit" },
      'P1': { color: "bg-blue-500 text-white", icon: Coffee, text: "Ijin Full Day" },
      'P2': { color: "bg-blue-400 text-white", icon: Coffee, text: "Ijin Setengah Hari" },
      'P3': { color: "bg-blue-300 text-blue-900", icon: Coffee, text: "Ijin Keluar Kantor" },
      'C1': { color: "bg-green-500 text-white", icon: Calendar, text: "Cuti Full Day" },
      'C2': { color: "bg-green-400 text-white", icon: Calendar, text: "Cuti Setengah Hari" },
      'DL': { color: "bg-purple-500 text-white", icon: Briefcase, text: "Dinas Luar" },
      'WFH': { color: "bg-orange-500 text-white", icon: Home, text: "Work From Home" },
      'FP-TR': { color: "bg-red-500 text-white", icon: XCircle, text: "FP Tidak Ter-Record" },
      'LK': { color: "bg-gray-500 text-white", icon: Calendar, text: "Libur Kerja" },
      'LIBUR KERJA': { color: "bg-gray-500 text-white", icon: Calendar, text: "Libur Kerja" },
      'MAREIN': { color: "bg-teal-500 text-white", icon: CheckCircle, text: "Marein" },
      'ALPHA': { color: "bg-red-100 text-red-800", icon: XCircle, text: "Alpha" }
    };
    
    const config = statusConfig[statusUpper] || { color: "bg-gray-100 text-gray-500", icon: XCircle, text: status || "N/A" };
    const Icon = config.icon;
    
    return (
      <span className={`inline-flex items-center gap-1 px-2.5 py-0.5 sm:px-3 sm:py-1 rounded-full text-xs font-medium ${config.color}`}>
        <Icon className="w-3 h-3 flex-shrink-0" />
        <span className="truncate">{config.text}</span>
      </span>
    );
  };

  const formatDate = (dateString) => {
    const options = { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' };
    return new Date(dateString).toLocaleDateString('id-ID', options);
  };

  const formatTMK = (tmkDate) => {
    if (!tmkDate) return '-';
    const options = { day: 'numeric', month: 'short', year: 'numeric' };
    return new Date(tmkDate).toLocaleDateString('id-ID', options);
  };

  return (
    <LayoutTemplate>
      <Head title={`Absensi ${targetUser?.name || 'Pegawai'}`} />
    
      <div className="min-h-screen bg-gray-50 p-2 sm:p-6">
        <div className="max-w-7xl mx-auto space-y-2.5 sm:space-y-6">
          
          {/* Header Card: User Info & Back Button */}
          <div className="bg-white rounded-xl sm:rounded-2xl shadow-sm border border-gray-100 p-2.5 sm:p-6">
            <div className="flex flex-col gap-2.5 sm:gap-4 border-b border-gray-100 pb-2.5 sm:pb-4">
              <div className="flex items-start sm:items-center justify-between gap-2 sm:gap-3">
                <div className="flex items-center gap-2 sm:gap-3">
                  <Link
                    href="/pegawai/list"
                    className="p-1.5 sm:p-2 text-gray-500 hover:text-gray-900 hover:bg-gray-100 rounded-lg sm:rounded-xl transition flex-shrink-0"
                    title="Kembali ke Daftar Pegawai"
                  >
                    <ArrowLeft size={18} className="sm:w-5 sm:h-5" />
                  </Link>
                  <div>
                    <div className="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                      <h1 className="text-base sm:text-2xl font-bold text-gray-900 leading-tight">
                        {targetUser?.name}
                      </h1>
                      <span className={`px-1.5 py-0.5 rounded-full text-[10px] sm:text-[11px] font-semibold ${
                        targetUser?.active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'
                      }`}>
                        {targetUser?.active ? 'Aktif' : 'Non-Aktif'}
                      </span>
                    </div>
                    <p className="text-[11px] sm:text-sm text-gray-500 mt-0.5 truncate max-w-[200px] sm:max-w-none">
                      {targetUser?.email}
                    </p>
                  </div>
                </div>
              </div>

              {/* Meta Info: Grid 2 kolom di mobile, 4 kolom di desktop */}
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-1.5 sm:gap-4 text-[11px] sm:text-xs text-gray-600 bg-gray-50/80 p-2 sm:p-3 rounded-lg sm:rounded-xl border border-gray-100">
                <div className="flex items-center gap-1 min-w-0">
                  <Building className="w-3 h-3 text-gray-400 flex-shrink-0" />
                  <span className="truncate">Divisi: <strong className="text-gray-800">{targetUser?.divisi || '-'}</strong></span>
                </div>
                <div className="flex items-center gap-1 min-w-0">
                  <JobIcon className="w-3 h-3 text-gray-400 flex-shrink-0" />
                  <span className="truncate">Jabatan: <strong className="text-gray-800">{targetUser?.jabatan || '-'}</strong></span>
                </div>
                <div className="flex items-center gap-1 min-w-0">
                  <Radio className="w-3 h-3 text-gray-400 flex-shrink-0" />
                  <span className="truncate">Tower: <strong className="text-gray-800">{targetUser?.tower || '-'}</strong></span>
                </div>
                <div className="flex items-center gap-1 min-w-0">
                  <Calendar className="w-3 h-3 text-gray-400 flex-shrink-0" />
                  <span className="truncate">TMK: <strong className="text-gray-800">{formatTMK(targetUser?.tmk)}</strong></span>
                </div>
              </div>
            </div>

            {/* 🔥 FILTER KHUSUS PERBULAN (Mobile Responsive Ultra-Compact) */}
            <div className="mt-2.5 sm:mt-4 bg-gradient-to-r from-blue-50/70 via-indigo-50/50 to-slate-50 border border-blue-100 rounded-xl sm:rounded-2xl p-2 sm:p-5 shadow-sm">
              {/* Baris Atas: Tahun & Tombol Today */}
              <div className="flex items-center justify-between gap-1.5 mb-2 sm:mb-3">
                <div className="flex items-center gap-1.5 sm:gap-2">
                  <button
                    onClick={handlePrevYear}
                    className="p-1 text-gray-600 hover:text-blue-600 bg-white hover:bg-blue-50 rounded-lg border border-blue-200 transition shadow-sm"
                    title="Tahun Sebelumnya"
                  >
                    <ChevronLeft size={16} className="sm:w-[18px] sm:h-[18px]" />
                  </button>
                  <span className="text-base sm:text-2xl font-bold tracking-tight text-gray-900 font-mono">
                    {selectedYear}
                  </span>
                  <button
                    onClick={handleNextYear}
                    className="p-1 text-gray-600 hover:text-blue-600 bg-white hover:bg-blue-50 rounded-lg border border-blue-200 transition shadow-sm"
                    title="Tahun Berikutnya"
                  >
                    <ChevronRight size={16} className="sm:w-[18px] sm:h-[18px]" />
                  </button>
                </div>

                <div className="flex items-center gap-1.5">
                  <span className="text-[11px] sm:text-xs text-gray-500 font-medium hidden sm:inline">
                    {currentDate.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' })}
                  </span>
                  <button
                    onClick={handleToday}
                    className="text-[11px] sm:text-xs font-semibold text-blue-600 hover:text-blue-700 bg-white hover:bg-blue-50 border border-blue-200 px-2.5 py-1 sm:px-3 sm:py-1.5 rounded-lg transition shadow-sm"
                  >
                    Hari Ini
                  </button>
                </div>
              </div>

              {/* Segmented Pill Selector: Grid 6 kolom x 2 baris di mobile (PAS TANPA SCROLL), 12 kolom di desktop */}
              <div className="bg-white/90 p-1.5 rounded-xl grid grid-cols-6 sm:flex sm:items-center gap-1 sm:gap-1.5 border border-blue-100/80 shadow-inner">
                {monthList.map((m) => {
                  const isSelected = currentDate.getMonth() === m.num;
                  return (
                    <button
                      key={m.num}
                      type="button"
                      onClick={() => handleSelectMonth(m.num)}
                      className={`w-full py-2 sm:py-2 text-xs sm:text-sm font-semibold rounded-lg transition-all duration-150 text-center ${
                        isSelected
                          ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/25 font-bold scale-[1.02]'
                          : 'text-gray-600 hover:text-blue-600 hover:bg-blue-50/60'
                      }`}
                    >
                      {m.label}
                    </button>
                  );
                })}
              </div>
            </div>
          </div>

          {/* Stats Cards: 2 kolom di mobile, 3 di tablet, 6 di desktop */}
          <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2 sm:gap-4">
            <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 border-l-4 border-green-500">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[10px] sm:text-xs font-medium text-gray-500 uppercase truncate">On Time</p>
                  <p className="text-lg sm:text-2xl font-bold text-gray-900 mt-0.5">{stats.ontime}</p>
                </div>
                <CheckCircle className="w-5 h-5 sm:w-7 sm:h-7 text-green-500" />
              </div>
            </div>

            <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 border-l-4 border-yellow-500">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[10px] sm:text-xs font-medium text-gray-500 uppercase truncate">Terlambat</p>
                  <p className="text-lg sm:text-2xl font-bold text-gray-900 mt-0.5">{stats.terlambat}</p>
                </div>
                <Clock className="w-5 h-5 sm:w-7 sm:h-7 text-yellow-500" />
              </div>
            </div>

            <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 border-l-4 border-blue-500">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[10px] sm:text-xs font-medium text-gray-500 uppercase truncate">Izin</p>
                  <p className="text-lg sm:text-2xl font-bold text-gray-900 mt-0.5">{stats.izin}</p>
                </div>
                <Coffee className="w-5 h-5 sm:w-7 sm:h-7 text-blue-500" />
              </div>
            </div>

            <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 border-l-4 border-purple-500">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[10px] sm:text-xs font-medium text-gray-500 uppercase truncate">Sakit</p>
                  <p className="text-lg sm:text-2xl font-bold text-gray-900 mt-0.5">{stats.sakit}</p>
                </div>
                <Home className="w-5 h-5 sm:w-7 sm:h-7 text-purple-500" />
              </div>
            </div>

            <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 border-l-4 border-red-500">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[10px] sm:text-xs font-medium text-gray-500 uppercase truncate">Alpha</p>
                  <p className="text-lg sm:text-2xl font-bold text-gray-900 mt-0.5">{stats.alpha}</p>
                </div>
                <XCircle className="w-5 h-5 sm:w-7 sm:h-7 text-red-500" />
              </div>
            </div>

            <div className="bg-white rounded-xl shadow-sm p-2.5 sm:p-4 border-l-4 border-gray-400">
              <div className="flex items-center justify-between">
                <div>
                  <p className="text-[10px] sm:text-xs font-medium text-gray-500 uppercase truncate">Libur</p>
                  <p className="text-lg sm:text-2xl font-bold text-gray-900 mt-0.5">{stats.libur}</p>
                </div>
                <Calendar className="w-5 h-5 sm:w-7 sm:h-7 text-gray-400" />
              </div>
            </div>
          </div>

          {/* Table (Desktop) & Cards List (Mobile) */}
          <div className="bg-white rounded-xl sm:rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
            {/* Tampilan Khusus Mobile: List Card Ultra-Compact */}
            <div className="block md:hidden">
              <div className="px-3 py-2 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
                <span className="text-[11px] font-bold text-gray-700 uppercase tracking-wider">Daftar Kehadiran</span>
                <span className="text-[10px] text-gray-500 font-medium">{absensiData.length} Hari</span>
              </div>

              {loading ? (
                <div className="p-6 text-center">
                  <div className="animate-spin rounded-full h-6 w-6 border-b-2 border-blue-600 mx-auto"></div>
                  <p className="mt-2 text-[11px] text-gray-600">Memuat data absensi...</p>
                </div>
              ) : absensiData.length === 0 ? (
                <div className="p-6 text-center text-xs text-gray-500">
                  Tidak ada data absensi untuk bulan ini
                </div>
              ) : (
                <div className="divide-y divide-gray-100">
                  {absensiData.map((item, index) => (
                    <div key={index} className="p-2.5 hover:bg-gray-50/80 transition-colors space-y-1.5">
                      <div className="flex items-center justify-between">
                        <div className="flex items-center gap-1.5 text-xs font-semibold text-gray-900">
                          <Calendar className="w-3.5 h-3.5 text-gray-400" />
                          <span>{formatDate(item.tanggal)}</span>
                        </div>
                        {getStatusBadge(item.status)}
                      </div>

                      <div className="flex items-center justify-between text-[11px] text-gray-600 bg-gray-50/90 px-2 py-1 rounded-md border border-gray-100">
                        <div className="flex items-center gap-1">
                          <Clock className="w-3 h-3 text-emerald-500" />
                          <span>Masuk: <strong className="font-mono text-gray-900">{item.jam_kedatangan || '-'}</strong></span>
                        </div>
                        <div className="flex items-center gap-1">
                          <Clock className="w-3 h-3 text-amber-500" />
                          <span>Pulang: <strong className="font-mono text-gray-900">{item.jam_pulang || '-'}</strong></span>
                        </div>
                      </div>

                      {item.keterangan && (
                        <div className="text-[10px] text-gray-500 flex items-start gap-1">
                          <FileText className="w-3 h-3 mt-0.5 text-gray-400 flex-shrink-0" />
                          <span className="truncate">{item.keterangan}</span>
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              )}
            </div>

            {/* Tampilan Desktop: Tabel Lengkap */}
            <div className="hidden md:block overflow-x-auto">
              <table className="w-full">
                <thead className="bg-gray-50 border-b border-gray-200">
                  <tr>
                    <th className="px-6 py-3.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                      Tanggal
                    </th>
                    <th className="px-6 py-3.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                      Status
                    </th>
                    <th className="px-6 py-3.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                      Jam Masuk
                    </th>
                    <th className="px-6 py-3.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                      Jam Pulang
                    </th>
                    <th className="px-6 py-3.5 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">
                      Keterangan
                    </th>
                  </tr>
                </thead>
                <tbody className="bg-white divide-y divide-gray-100">
                  {loading ? (
                    <tr>
                      <td colSpan="5" className="px-6 py-12 text-center">
                        <div className="flex justify-center items-center">
                          <div className="animate-spin rounded-full h-8 w-8 border-b-2 border-blue-600"></div>
                          <span className="ml-3 text-gray-600 font-medium">Memuat data absensi...</span>
                        </div>
                      </td>
                    </tr>
                  ) : absensiData.length === 0 ? (
                    <tr>
                      <td colSpan="5" className="px-6 py-12 text-center text-gray-500">
                        Tidak ada data absensi untuk bulan ini
                      </td>
                    </tr>
                  ) : (
                    absensiData.map((item, index) => (
                      <tr key={index} className="hover:bg-gray-50/80 transition-colors">
                        <td className="px-6 py-4 whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <Calendar className="w-4 h-4 text-gray-400" />
                            <span className="text-sm font-medium text-gray-900">
                              {formatDate(item.tanggal)}
                            </span>
                          </div>
                        </td>
                        <td className="px-6 py-4 whitespace-nowrap">
                          {getStatusBadge(item.status)}
                        </td>
                        <td className="px-6 py-4 whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <Clock className="w-4 h-4 text-gray-400" />
                            <span className="text-sm text-gray-900 font-mono">
                              {item.jam_kedatangan || '-'}
                            </span>
                          </div>
                        </td>
                        <td className="px-6 py-4 whitespace-nowrap">
                          <div className="flex items-center gap-2">
                            <Clock className="w-4 h-4 text-gray-400" />
                            <span className="text-sm text-gray-900 font-mono">
                              {item.jam_pulang || '-'}
                            </span>
                          </div>
                        </td>
                        <td className="px-6 py-4">
                          <span className="text-sm text-gray-600">
                            {item.keterangan || '-'}
                          </span>
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>

        </div>
      </div>
    </LayoutTemplate>
  );
}

export default DetailAbsensiPegawai;
